<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'contract_id',
        'user_id',
        'action',
        'description',
        'ip_address',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Audit logs are immutable and cannot be modified.');
        });

        static::deleting(function () {
            throw new LogicException('Audit logs are immutable and cannot be deleted.');
        });
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionBadgeClass(): string
    {
        return match (true) {
            str_contains($this->action, 'SIGNED') => 'bg-success-subtle text-success',
            str_contains($this->action, 'RISK') || str_contains($this->action, 'DECLINED') => 'bg-danger-subtle text-danger',
            str_contains($this->action, 'RENEWAL') || str_contains($this->action, 'OBLIGATION') => 'bg-warning-subtle text-warning-emphasis',
            str_contains($this->action, 'SIGNATURE') => 'bg-info-subtle text-info-emphasis',
            default => 'bg-primary-subtle text-primary',
        };
    }
}
