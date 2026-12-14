<?php

namespace App\Http\Controllers;

use App\Jobs\AnalyzeContractJob;
use App\Models\Contract;
use App\Services\AuditLogService;
use App\Services\DocuSignService;
use App\Services\DocumentParserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
{
    public function __construct(
        protected DocumentParserService $parser,
        protected AuditLogService $auditLog,
        protected DocuSignService $docuSign
    ) {}

    public function index(Request $request): View
    {
        $query = Contract::with(['user', 'latestSignatureRequest'])
            ->withCount([
                'clauses',
                'clauses as high_risk_clauses_count' => fn ($q) => $q->where('risk_level', 'High'),
            ]);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('counterparty_name', 'like', "%{$search}%");
            });
        }

        if ($risk = $request->input('risk')) {
            $query->where('overall_risk_level', $risk);
        }

        if ($type = $request->input('type')) {
            $query->where('contract_type', $type);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $contracts = $query->latest()->paginate(10)->withQueryString();
        $contractTypes = config('clauseai.contract_types');

        return view('contracts.index', compact('contracts', 'contractTypes'));
    }

    public function create(): View
    {
        $contractTypes = config('clauseai.contract_types');
        $aiProvider = config('clauseai.ai_provider');
        return view('contracts.create', compact('contractTypes', 'aiProvider'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'counterparty_name' => ['required', 'string', 'max:255'],
            'contract_type' => ['required', 'in:NDA,Service Agreement,Employment,Lease,Vendor,Other'],
            'effective_date' => ['nullable', 'date'],
            'expiration_date' => ['nullable', 'date', 'after_or_equal:effective_date'],
            'contract_file' => ['required', 'file', 'mimes:pdf,docx', 'max:20480'],
        ]);

        $file = $request->file('contract_file');
        $extension = strtolower($file->getClientOriginalExtension());
        $storedName = Str::uuid()->toString() . '.' . $extension;
        $storedPath = $file->storeAs('contracts', $storedName, 'local');
        $absolutePath = Storage::disk('local')->path($storedPath);

        try {
            $rawText = $this->parser->extractText($absolutePath, $extension);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPath);
            return back()
                ->withInput()
                ->withErrors(['contract_file' => 'Document extraction failed: ' . $e->getMessage()]);
        }

        $contract = Contract::create([
            'user_id' => Auth::id(),
            'title' => $validated['title'],
            'counterparty_name' => $validated['counterparty_name'],
            'contract_type' => $validated['contract_type'],
            'file_path' => $storedPath,
            'file_type' => $extension,
            'raw_text' => $rawText,
            'status' => 'uploaded',
            'effective_date' => $validated['effective_date'] ?? null,
            'expiration_date' => $validated['expiration_date'] ?? null,
        ]);

        $this->auditLog->log(
            'CONTRACT_UPLOADED',
            "Uploaded {$extension} contract '{$contract->title}' with counterparty {$contract->counterparty_name} (" . str_word_count($rawText) . " words extracted).",
            $contract,
            Auth::id(),
            [
                'original_filename' => $file->getClientOriginalName(),
                'file_size_bytes' => $file->getSize(),
                'file_type' => $extension,
            ]
        );

        // Execute AI Analysis (runs synchronously when QUEUE_CONNECTION=sync, or queued on database/redis)
        try {
            AnalyzeContractJob::dispatchSync($contract, Auth::id());
            return redirect()
                ->route('contracts.show', $contract)
                ->with('success', 'Contract uploaded, parsed, and analyzed by ClauseAI successfully.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('contracts.show', $contract)
                ->with('warning', 'Contract uploaded and text extracted, but AI analysis failed: ' . $e->getMessage());
        }
    }

    public function show(Contract $contract): View
    {
        $contract->load([
            'user',
            'clauses',
            'obligations',
            'signatureRequests',
            'auditLogs.user',
        ]);

        $categories = config('clauseai.clause_categories');
        $isSandboxMode = $this->docuSign->isSandboxSimulation();

        $clauseStats = [
            'total' => $contract->clauses->count(),
            'high' => $contract->clauses->where('risk_level', 'High')->count(),
            'medium' => $contract->clauses->where('risk_level', 'Medium')->count(),
            'low' => $contract->clauses->where('risk_level', 'Low')->count(),
            'ambiguous' => $contract->clauses->where('is_ambiguous', true)->count(),
        ];

        return view('contracts.show', compact('contract', 'categories', 'isSandboxMode', 'clauseStats'));
    }

    public function reanalyze(Contract $contract): RedirectResponse
    {
        try {
            AnalyzeContractJob::dispatchSync($contract, Auth::id());
            return redirect()
                ->route('contracts.show', $contract)
                ->with('success', 'Contract re-analysis completed successfully.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('contracts.show', $contract)
                ->with('error', 'Re-analysis failed: ' . $e->getMessage());
        }
    }

    public function report(Contract $contract): View
    {
        $contract->load(['user', 'clauses', 'obligations', 'signatureRequests']);

        $this->auditLog->log(
            'REPORT_EXPORTED',
            "Generated printable Executive Risk Assessment Report for '{$contract->title}'.",
            $contract
        );

        return view('contracts.report', compact('contract'));
    }

    public function download(Contract $contract): StreamedResponse|RedirectResponse
    {
        if (!Storage::disk('local')->exists($contract->file_path)) {
            return back()->with('error', 'Original uploaded document is not present on disk (demo seeded contracts use extracted text).');
        }

        $safeTitle = Str::slug($contract->title) . '.' . $contract->file_type;

        $this->auditLog->log(
            'CONTRACT_DOWNLOADED',
            "Downloaded original source document '{$safeTitle}'.",
            $contract
        );

        return Storage::disk('local')->download($contract->file_path, $safeTitle);
    }

    public function destroy(Contract $contract): RedirectResponse
    {
        $title = $contract->title;
        if ($contract->file_path && Storage::disk('local')->exists($contract->file_path)) {
            Storage::disk('local')->delete($contract->file_path);
        }

        $this->auditLog->log(
            'CONTRACT_DELETED',
            "Deleted contract '{$title}' (ID #{$contract->id}) from workspace.",
            null,
            Auth::id(),
            ['deleted_contract_title' => $title]
        );

        $contract->delete();

        return redirect()->route('contracts.index')->with('success', "Contract '{$title}' has been deleted.");
    }
}
