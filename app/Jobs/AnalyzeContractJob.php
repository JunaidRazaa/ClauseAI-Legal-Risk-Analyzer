<?php

namespace App\Jobs;

use App\Models\Contract;
use App\Services\AIContractAnalyzerService;
use App\Services\AuditLogService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AnalyzeContractJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 180;

    public function __construct(
        public Contract $contract,
        public ?int $triggeredByUserId = null
    ) {}

    public function handle(AIContractAnalyzerService $analyzer, AuditLogService $auditLog): void
    {
        $this->contract->update(['status' => 'analyzing']);

        try {
            $result = $analyzer->analyze($this->contract);

            DB::transaction(function () use ($result) {
                $this->contract->clauses()->delete();

                foreach ($result['clauses'] as $clauseData) {
                    $this->contract->clauses()->create($clauseData);
                }

                // Replace auto-extracted pending obligations on re-analysis while keeping completed ones
                $this->contract->obligations()->where('status', 'pending')->delete();
                foreach ($result['obligations'] as $obligationData) {
                    $this->contract->obligations()->create($obligationData);
                }

                $this->contract->update([
                    'overall_risk_score' => $result['overall_risk_score'],
                    'overall_risk_level' => $result['overall_risk_level'],
                    'executive_summary' => $result['executive_summary'],
                    'missing_clauses' => $result['missing_clauses'],
                    'status' => 'analyzed',
                ]);
            });

            $highRiskCount = collect($result['clauses'])->where('risk_level', 'High')->count();

            $auditLog->log(
                'AI_ANALYSIS_COMPLETED',
                "AI analysis completed via {$result['provider_used']}. Extracted " . count($result['clauses']) . " clauses; overall risk score: {$result['overall_risk_score']}/100 ({$result['overall_risk_level']}).",
                $this->contract,
                $this->triggeredByUserId ?? $this->contract->user_id,
                [
                    'provider' => $result['provider_used'],
                    'overall_risk_score' => $result['overall_risk_score'],
                    'overall_risk_level' => $result['overall_risk_level'],
                    'clauses_count' => count($result['clauses']),
                    'high_risk_clauses' => $highRiskCount,
                ]
            );

            if ($highRiskCount > 0 || $result['overall_risk_level'] === 'High') {
                $auditLog->log(
                    'RISK_FLAGGED',
                    "Flagged {$highRiskCount} high-risk clause(s) and " . count($result['missing_clauses']) . " missing standard clause(s) requiring legal review.",
                    $this->contract,
                    $this->triggeredByUserId ?? $this->contract->user_id,
                    [
                        'high_risk_count' => $highRiskCount,
                        'missing_clauses' => $result['missing_clauses'],
                    ]
                );
            }
        } catch (\Throwable $e) {
            Log::error('AnalyzeContractJob failed', [
                'contract_id' => $this->contract->id,
                'error' => $e->getMessage(),
            ]);

            $this->contract->update(['status' => 'uploaded']);

            $auditLog->log(
                'AI_ANALYSIS_FAILED',
                'Automated AI analysis encountered an error: ' . $e->getMessage(),
                $this->contract,
                $this->triggeredByUserId ?? $this->contract->user_id
            );

            throw $e;
        }
    }
}
