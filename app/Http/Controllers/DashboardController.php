<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\ContractClause;
use App\Models\ContractObligation;
use App\Models\SignatureRequest;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $totalContracts = Contract::count();
        $highRiskContracts = Contract::where('overall_risk_level', 'High')->count();
        $pendingSignatures = SignatureRequest::whereIn('status', ['created', 'sent', 'delivered', 'viewed'])->count();
        $upcomingRenewals = ContractObligation::where('status', '!=', 'completed')
            ->where('due_date', '<=', Carbon::today()->addDays(60))
            ->count();

        // Risk Distribution for Doughnut Chart
        $riskCounts = [
            'High' => Contract::where('overall_risk_level', 'High')->count(),
            'Medium' => Contract::where('overall_risk_level', 'Medium')->count(),
            'Low' => Contract::where('overall_risk_level', 'Low')->count(),
        ];

        // Clauses by Category for Bar Chart
        $clausesByCategory = ContractClause::select('category', DB::raw('COUNT(*) as total'))
            ->groupBy('category')
            ->orderByDesc('total')
            ->pluck('total', 'category')
            ->toArray();

        $recentContracts = Contract::with('user')
            ->latest()
            ->take(5)
            ->get();

        $recentActivities = AuditLog::with(['user', 'contract'])
            ->latest('created_at')
            ->take(8)
            ->get();

        $urgentObligations = ContractObligation::with('contract')
            ->where('status', '!=', 'completed')
            ->orderBy('due_date')
            ->take(5)
            ->get();

        return view('dashboard', compact(
            'totalContracts',
            'highRiskContracts',
            'pendingSignatures',
            'upcomingRenewals',
            'riskCounts',
            'clausesByCategory',
            'recentContracts',
            'recentActivities',
            'urgentObligations'
        ));
    }

    public function runRenewalCheck(): RedirectResponse
    {
        Artisan::call('contracts:check-renewals', ['--force' => true]);
        $output = trim(Artisan::output());

        return back()->with('success', $output ?: 'Proactive renewal & obligation scan completed.');
    }
}
