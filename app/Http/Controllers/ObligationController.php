<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ContractObligation;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ObligationController extends Controller
{
    public function __construct(
        protected AuditLogService $auditLog
    ) {}

    public function index(Request $request): View
    {
        $filter = (string) $request->input('filter', 'all');
        $today = Carbon::today();

        $query = ContractObligation::with('contract')->orderBy('due_date');

        switch ($filter) {
            case 'upcoming':
                $query->where('status', '!=', 'completed')
                    ->where('due_date', '>', $today->copy()->addDays(30));
                break;
            case 'due_soon':
                $query->where('status', '!=', 'completed')
                    ->whereBetween('due_date', [$today, $today->copy()->addDays(30)]);
                break;
            case 'overdue':
                $query->where('status', '!=', 'completed')
                    ->where('due_date', '<', $today);
                break;
            case 'completed':
                $query->where('status', 'completed');
                break;
        }

        $obligations = $query->paginate(12)->withQueryString();

        $counts = [
            'all' => ContractObligation::count(),
            'upcoming' => ContractObligation::where('status', '!=', 'completed')->where('due_date', '>', $today->copy()->addDays(30))->count(),
            'due_soon' => ContractObligation::where('status', '!=', 'completed')->whereBetween('due_date', [$today, $today->copy()->addDays(30)])->count(),
            'overdue' => ContractObligation::where('status', '!=', 'completed')->where('due_date', '<', $today)->count(),
            'completed' => ContractObligation::where('status', 'completed')->count(),
        ];

        $contracts = Contract::orderBy('title')->get(['id', 'title', 'counterparty_name']);

        return view('obligations.index', compact('obligations', 'filter', 'counts', 'contracts'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'contract_id' => ['required', 'exists:contracts,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'obligation_type' => ['required', 'in:Renewal,Notice Window,Payment Milestone,Expiration,Compliance Deliverable'],
            'due_date' => ['required', 'date'],
            'notice_days_before' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $obligation = ContractObligation::create($validated);
        $contract = Contract::find($validated['contract_id']);

        $this->auditLog->log(
            'OBLIGATION_CREATED',
            "Added {$obligation->obligation_type} obligation '{$obligation->title}' due {$obligation->due_date->format('Y-m-d')}.",
            $contract
        );

        return back()->with('success', 'Contract obligation added to renewal tracker.');
    }

    public function complete(ContractObligation $obligation): RedirectResponse
    {
        $obligation->update(['status' => 'completed']);

        $this->auditLog->log(
            'OBLIGATION_COMPLETED',
            "Marked obligation '{$obligation->title}' as completed.",
            $obligation->contract
        );

        return back()->with('success', "Obligation '{$obligation->title}' marked as completed.");
    }

    public function destroy(ContractObligation $obligation): RedirectResponse
    {
        $title = $obligation->title;
        $contract = $obligation->contract;
        $obligation->delete();

        $this->auditLog->log(
            'OBLIGATION_DELETED',
            "Removed obligation '{$title}' from tracker.",
            $contract
        );

        return back()->with('success', "Obligation '{$title}' removed.");
    }
}
