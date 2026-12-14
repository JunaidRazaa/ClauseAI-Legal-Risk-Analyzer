<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\SignatureRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DocuSignService
{
    public function isSandboxSimulation(): bool
    {
        return (bool) config('clauseai.docusign.sandbox_simulation', true)
            || empty(config('clauseai.docusign.account_id'))
            || empty(config('clauseai.docusign.access_token'));
    }

    /**
     * Dispatch a contract for digital signature via DocuSign REST API or Built-in Sandbox Simulation Mode.
     */
    public function sendForSignature(Contract $contract, string $signerName, string $signerEmail): SignatureRequest
    {
        if ($this->isSandboxSimulation()) {
            return $this->createSandboxEnvelope($contract, $signerName, $signerEmail);
        }

        return $this->createDocuSignEnvelope($contract, $signerName, $signerEmail);
    }

    protected function createSandboxEnvelope(Contract $contract, string $signerName, string $signerEmail): SignatureRequest
    {
        $envelopeId = 'SIM-' . strtoupper(Str::uuid()->toString());

        $signatureRequest = SignatureRequest::create([
            'contract_id' => $contract->id,
            'provider' => 'sandbox',
            'envelope_id' => $envelopeId,
            'signer_name' => $signerName,
            'signer_email' => $signerEmail,
            'status' => 'sent',
            'signing_url' => route('signatures.sandbox.show', ['envelopeId' => $envelopeId]),
            'sent_at' => now(),
        ]);

        $contract->update(['status' => 'sent_for_signature']);

        return $signatureRequest;
    }

    protected function createDocuSignEnvelope(Contract $contract, string $signerName, string $signerEmail): SignatureRequest
    {
        $baseUrl = rtrim((string) config('clauseai.docusign.base_url'), '/');
        $accountId = (string) config('clauseai.docusign.account_id');
        $accessToken = (string) config('clauseai.docusign.access_token');

        if (!Storage::disk('local')->exists($contract->file_path)) {
            throw new RuntimeException('Contract file could not be found in storage for DocuSign dispatch.');
        }

        $fileBytes = Storage::disk('local')->get($contract->file_path);
        $base64Doc = base64_encode($fileBytes);
        $fileExt = $contract->file_type;

        $payload = [
            'emailSubject' => "Please review and sign: {$contract->title}",
            'documents' => [
                [
                    'documentBase64' => $base64Doc,
                    'name' => "{$contract->title}.{$fileExt}",
                    'fileExtension' => $fileExt,
                    'documentId' => '1',
                ],
            ],
            'recipients' => [
                'signers' => [
                    [
                        'email' => $signerEmail,
                        'name' => $signerName,
                        'recipientId' => '1',
                        'routingOrder' => '1',
                        'tabs' => [
                            'signHereTabs' => [
                                [
                                    'anchorString' => '/sn1/',
                                    'anchorUnits' => 'pixels',
                                    'anchorYOffset' => '10',
                                    'anchorXOffset' => '20',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'eventNotification' => [
                'url' => url('/api/webhooks/docusign'),
                'loggingEnabled' => 'true',
                'requireAcknowledgment' => 'true',
                'envelopeEvents' => [
                    ['envelopeEventStatusCode' => 'sent'],
                    ['envelopeEventStatusCode' => 'delivered'],
                    ['envelopeEventStatusCode' => 'completed'],
                    ['envelopeEventStatusCode' => 'declined'],
                    ['envelopeEventStatusCode' => 'voided'],
                ],
            ],
            'status' => 'sent',
        ];

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->post("{$baseUrl}/v2.1/accounts/{$accountId}/envelopes", $payload);

        if ($response->failed()) {
            throw new RuntimeException('DocuSign API error: ' . $response->status() . ' - ' . $response->body());
        }

        $envelopeId = (string) $response->json('envelopeId');

        $signatureRequest = SignatureRequest::create([
            'contract_id' => $contract->id,
            'provider' => 'docusign',
            'envelope_id' => $envelopeId,
            'signer_name' => $signerName,
            'signer_email' => $signerEmail,
            'status' => 'sent',
            'signing_url' => null,
            'sent_at' => now(),
        ]);

        $contract->update(['status' => 'sent_for_signature']);

        return $signatureRequest;
    }

    /**
     * Map DocuSign Connect webhook event statuses to ClauseAI internal statuses.
     */
    public function mapWebhookStatus(string $externalStatus): string
    {
        return match (strtolower($externalStatus)) {
            'sent' => 'sent',
            'delivered' => 'delivered',
            'viewed', 'recipient-viewed' => 'viewed',
            'completed', 'signed', 'envelope-completed' => 'signed',
            'declined', 'envelope-declined' => 'declined',
            'voided', 'envelope-voided' => 'voided',
            default => 'sent',
        };
    }
}
