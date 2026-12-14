<?php

namespace App\Console\Commands;

use App\Models\Contract;
use App\Models\ContractObligation;
use App\Models\User;
use App\Notifications\ObligationRenewalNotification;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CheckContractObligations extends Command
{
    protected $signature = 'contracts:check-renewals {--force : Re-notify even if already notified today}';

    protected $description = 'Scan contract obligations, notice windows, and expiration dates to dispatch proactive renewal alerts.';

    public function handle(AuditLogService $auditLog): int
    {
        $today = Carbon::today();
        $force = (bool) $this->option('force');
        $alertsSent = 0;
        $markedOverdue = 0;

        // 1. Mark expired contracts
        Contract::whereNotNull('expiration_date')
            ->where('expiration_date', '<', $today)
            ->whereNotIn('status', ['expired'])
            ->each(function (Contract $contract) use ($auditLog) {
                $contract->update(['status' => 'expired']);
                $auditLog->log(
                    'CONTRACT_EXPIRED',
                    "Contract '{$contract->title}' passed its expiration date ({$contract->expiration_date->format('Y-m-d')}) and was marked expired.",
                    $contract
                );
            });

        // 2. Scan active obligations
        $obligations = ContractObligation::with(['contract.user'])
            ->where('status', '!=', 'completed')
            ->get();

        $admins = User::whereIn('role', ['admin', 'legal_reviewer'])->get();

        foreach ($obligations as $obligation) {
            $daysRemaining = $obligation->daysRemaining();
            $alreadyNotifiedToday = $obligation->last_notified_at && $obligation->last_notified_at->isToday();

            $shouldNotify = false;
            $severity = 'upcoming';

            if ($daysRemaining < 0) {
                $severity = 'overdue';
                if ($obligation->status !== 'overdue') {
                    $obligation->status = 'overdue';
                    $markedOverdue++;
                }
                $shouldNotify = $force || !$alreadyNotifiedToday;
            } elseif ($daysRemaining <= $obligation->notice_days_before) {
                $severity = 'due_soon';
                if ($obligation->status === 'pending') {
                    $obligation->status = 'notified';
                }
                $shouldNotify = $force || !$alreadyNotifiedToday;
            }

            if ($shouldNotify) {
                $recipients = $admins->push($obligation->contract->user)->filter()->unique('id');
                foreach ($recipients as $recipient) {
                    $recipient->notify(new ObligationRenewalNotification($obligation, $severity));
                }

                $obligation->last_notified_at = now();
                $obligation->save();
                $alertsSent++;

                $auditLog->log(
                    'RENEWAL_ALERT_SENT',
                    "Dispatched proactive {$severity} alert for '{$obligation->title}' (Due: {$obligation->due_date->format('Y-m-d')}) to {$recipients->count()} stakeholder(s).",
                    $obligation->contract,
                    null,
                    [
                        'obligation_id' => $obligation->id,
                        'obligation_type' => $obligation->obligation_type,
                        'days_remaining' => $daysRemaining,
                        'severity' => $severity,
                    ]
                );
            } elseif ($obligation->isDirty()) {
                $obligation->save();
            }
        }

        $this->info("ClauseAI Renewal Check Complete: {$alertsSent} alert(s) dispatched, {$markedOverdue} obligation(s) marked overdue.");

        return self::SUCCESS;
    }
}
