<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\SignatureRequest;
use App\Services\AuditLogService;
use App\Services\DocuSignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SignatureController extends Controller
{
    public function __construct(
        protected DocuSignService $docuSign,
        protected AuditLogService $auditLog
    ) {}

    public function dispatch(Request $request, Contract $contract): RedirectResponse
    {
        $validated = $request->validate([
            'signer_name' => ['required', 'string', 'max:150'],
            'signer_email' => ['required', 'email', 'max:150'],
        ]);

        try {
            $sigRequest = $this->docuSign->sendForSignature(
                $contract,
                $validated['signer_name'],
                $validated['signer_email']
            );

            $this->auditLog->log(
                'SIGNATURE_DISPATCHED',
                "Dispatched contract '{$contract->title}' for e-signature to {$sigRequest->signer_name} ({$sigRequest->signer_email}) via {$sigRequest->provider} [Envelope: {$sigRequest->envelope_id}].",
                $contract,
                Auth::id(),
                [
                    'provider' => $sigRequest->provider,
                    'envelope_id' => $sigRequest->envelope_id,
                    'signer_email' => $sigRequest->signer_email,
                ]
            );

            return redirect()
                ->to(route('contracts.show', $contract) . '#signature-tab')
                ->with('success', "Signature envelope {$sigRequest->envelope_id} dispatched to {$sigRequest->signer_name}.");
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed to dispatch e-signature envelope: ' . $e->getMessage());
        }
    }

    public function showSandbox(string $envelopeId): View
    {
        $signatureRequest = SignatureRequest::with('contract.clauses')
            ->where('envelope_id', $envelopeId)
            ->firstOrFail();

        if (in_array($signatureRequest->status, ['created', 'sent', 'delivered'], true)) {
            $signatureRequest->update(['status' => 'viewed']);

            $this->auditLog->log(
                'SIGNATURE_VIEWED',
                "Signer {$signatureRequest->signer_name} opened sandbox signing link for envelope {$signatureRequest->envelope_id}.",
                $signatureRequest->contract,
                null,
                ['envelope_id' => $signatureRequest->envelope_id]
            );
        }

        return view('signatures.sandbox_sign', compact('signatureRequest'));
    }

    public function completeSandbox(Request $request, string $envelopeId): RedirectResponse
    {
        $signatureRequest = SignatureRequest::with('contract')
            ->where('envelope_id', $envelopeId)
            ->firstOrFail();

        $validated = $request->validate([
            'decision' => ['required', 'in:sign,decline'],
            'typed_signature' => ['nullable', 'string', 'max:150'],
            'drawn_signature' => ['nullable', 'string'],
            'consent_agreed' => ['nullable', 'accepted'],
        ]);

        if ($validated['decision'] === 'decline') {
            $signatureRequest->update([
                'status' => 'declined',
                'completed_at' => now(),
            ]);

            $this->auditLog->log(
                'SIGNATURE_DECLINED',
                "Signer {$signatureRequest->signer_name} declined to sign envelope {$signatureRequest->envelope_id}.",
                $signatureRequest->contract,
                Auth::id(),
                ['envelope_id' => $signatureRequest->envelope_id]
            );

            return redirect()
                ->route('contracts.show', $signatureRequest->contract)
                ->with('warning', 'Signer declined the signature request.');
        }

        $signatureText = $validated['typed_signature'] ?: $signatureRequest->signer_name;
        $certificateContent = implode("\n", [
            'CLAUSEAI ELECTRONIC SIGNATURE CERTIFICATE (SANDBOX)',
            '====================================================',
            "Envelope ID: {$signatureRequest->envelope_id}",
            "Contract: {$signatureRequest->contract->title}",
            "Counterparty: {$signatureRequest->contract->counterparty_name}",
            "Signer Name: {$signatureRequest->signer_name}",
            "Signer Email: {$signatureRequest->signer_email}",
            "Signature Adopted: {$signatureText}",
            'Signed At (UTC): ' . now()->toIso8601String(),
            'Signer IP: ' . $request->ip(),
            'Verification Hash: ' . hash('sha256', $signatureRequest->envelope_id . '|' . now()->timestamp),
        ]);

        $certPath = "signed_contracts/{$signatureRequest->envelope_id}_certificate.txt";
        Storage::disk('local')->put($certPath, $certificateContent);

        $signatureRequest->update([
            'status' => 'signed',
            'signed_document_path' => $certPath,
            'completed_at' => now(),
        ]);

        $signatureRequest->contract->update(['status' => 'signed']);

        $this->auditLog->log(
            'CONTRACT_SIGNED',
            "Contract '{$signatureRequest->contract->title}' electronically signed by {$signatureRequest->signer_name} ({$signatureRequest->signer_email}) via Sandbox Simulator.",
            $signatureRequest->contract,
            Auth::id(),
            [
                'envelope_id' => $signatureRequest->envelope_id,
                'signed_certificate' => $certPath,
                'signature_adopted' => $signatureText,
            ]
        );

        return redirect()
            ->route('contracts.show', $signatureRequest->contract)
            ->with('success', "Contract successfully signed by {$signatureRequest->signer_name}! Status updated to Signed.");
    }

    public function void(SignatureRequest $signatureRequest): RedirectResponse
    {
        $signatureRequest->update(['status' => 'voided']);

        if ($signatureRequest->contract->status === 'sent_for_signature') {
            $signatureRequest->contract->update(['status' => 'analyzed']);
        }

        $this->auditLog->log(
            'SIGNATURE_VOIDED',
            "Voided signature envelope {$signatureRequest->envelope_id} for {$signatureRequest->signer_name}.",
            $signatureRequest->contract
        );

        return back()->with('success', "Envelope {$signatureRequest->envelope_id} has been voided.");
    }

    /**
     * DocuSign Connect Webhook Receiver (POST /api/webhooks/docusign)
     */
    public function webhook(Request $request): JsonResponse
    {
        $configuredSecret = (string) config('clauseai.docusign.webhook_secret');
        $incomingSecret = (string) $request->header('X-ClauseAI-Webhook-Secret', '');

        if ($configuredSecret !== '' && $incomingSecret !== '' && !hash_equals($configuredSecret, $incomingSecret)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $envelopeId = (string) (
            $request->input('envelopeId')
            ?? $request->input('data.envelopeId')
            ?? $request->input('data.envelopeSummary.envelopeId')
            ?? ''
        );

        $rawStatus = (string) (
            $request->input('status')
            ?? $request->input('event')
            ?? $request->input('data.envelopeSummary.status')
            ?? ''
        );

        if ($envelopeId === '' || $rawStatus === '') {
            return response()->json(['message' => 'Missing envelopeId or status in webhook payload.'], 422);
        }

        $signatureRequest = SignatureRequest::with('contract')
            ->where('envelope_id', $envelopeId)
            ->first();

        if (!$signatureRequest) {
            return response()->json(['message' => 'Envelope not found.'], 404);
        }

        $mappedStatus = $this->docuSign->mapWebhookStatus($rawStatus);

        $updateData = ['status' => $mappedStatus];
        if (in_array($mappedStatus, ['signed', 'declined', 'voided'], true)) {
            $updateData['completed_at'] = now();
        }
        $signatureRequest->update($updateData);

        if ($mappedStatus === 'signed') {
            $signatureRequest->contract->update(['status' => 'signed']);
            $this->auditLog->log(
                'CONTRACT_SIGNED',
                "DocuSign webhook confirmed signature completion for envelope {$envelopeId} ({$signatureRequest->signer_name}).",
                $signatureRequest->contract,
                null,
                ['webhook_status' => $rawStatus, 'envelope_id' => $envelopeId],
                $request->ip()
            );
        } else {
            $this->auditLog->log(
                'SIGNATURE_STATUS_UPDATED',
                "DocuSign webhook updated envelope {$envelopeId} status to '{$mappedStatus}'.",
                $signatureRequest->contract,
                null,
                ['webhook_status' => $rawStatus, 'envelope_id' => $envelopeId],
                $request->ip()
            );
        }

        return response()->json([
            'status' => 'ok',
            'envelope_id' => $envelopeId,
            'mapped_status' => $mappedStatus,
        ]);
    }
}
