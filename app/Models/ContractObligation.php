<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractObligation extends Model
{
    use HasFactory;

    protected $fillable = [
        'contract_id',
        'title',
        'description',
        'obligation_type',
        'due_date',
        'notice_days_before',
        'status',
        'last_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'notice_days_before' => 'integer',
            'last_notified_at' => 'datetime',
        ];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function daysRemaining(): int
    {
        return (int) Carbon::today()->diffInDays($this->due_date, false);
    }

    public function isWithinNoticeWindow(): bool
    {
        if ($this->status === 'completed') {
            return false;
        }
        $days = $this->daysRemaining();
        return $days >= 0 && $days <= $this->notice_days_before;
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'completed' && $this->daysRemaining() < 0;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'completed' => 'bg-success-subtle text-success border border-success-subtle',
            'overdue' => 'bg-danger-subtle text-danger border border-danger-subtle',
            'notified' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            default => 'bg-primary-subtle text-primary border border-primary-subtle',
        };
    }
}
