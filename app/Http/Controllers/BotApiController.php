<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ContractClause;
use App\Models\ContractObligation;
use App\Models\SignatureRequest;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class BotApiController extends Controller
{
    public function health(): JsonResponse
    {
        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        return response()->json([
            'status' => $dbOk ? 'ok' : 'degraded',
            'service' => 'clauseai-laravel-backend',
            'database_connected' => $dbOk,
            'ai_provider' => config('clauseai.ai_provider'),
            'telegram_configured' => !empty(env('TELEGRAM_BOT_TOKEN')),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function summary(): JsonResponse
    {
        $today = Carbon::today();

        return response()->json([
            'total_contracts' => Contract::count(),
            'high_risk_contracts' => Contract::where('overall_risk_level', 'High')->count(),
            'medium_risk_contracts' => Contract::where('overall_risk_level', 'Medium')->count(),
            'low_risk_contracts' => Contract::where('overall_risk_level', 'Low')->count(),
            'pending_signatures' => SignatureRequest::whereIn('status', ['created', 'sent', 'delivered', 'viewed'])->count(),
            'upcoming_renewals_60d' => ContractObligation::where('status', '!=', 'completed')
                ->where('due_date', '<=', $today->copy()->addDays(60))
                ->count(),
            'overdue_obligations' => ContractObligation::where('status', '!=', 'completed')
                ->where('due_date', '<', $today)
                ->count(),
            'total_clauses' => ContractClause::count(),
        ]);
    }
}
