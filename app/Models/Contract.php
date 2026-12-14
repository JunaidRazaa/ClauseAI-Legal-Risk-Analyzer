<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Contract extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'counterparty_name',
        'contract_type',
        'file_path',
        'file_type',
        'raw_text',
        'overall_risk_score',
        'overall_risk_level',
        'executive_summary',
        'missing_clauses',
        'status',
        'effective_date',
        'expiration_date',
    ];

    protected function casts(): array
    {
        return [
            'missing_clauses' => 'array',
            'effective_date' => 'date',
            'expiration_date' => 'date',
            'overall_risk_score' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function clauses(): HasMany
    {
        return $this->hasMany(ContractClause::class)->orderBy('id');
    }

    public function obligations(): HasMany
    {
        return $this->hasMany(ContractObligation::class)->orderBy('due_date');
    }

    public function signatureRequests(): HasMany
    {
        return $this->hasMany(SignatureRequest::class)->latest();
    }

    public function latestSignatureRequest(): HasOne
    {
        return $this->hasOne(SignatureRequest::class)->latestOfMany();
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class)->latest('created_at');
    }

    public function riskBadgeClass(): string
    {
        return match ($this->overall_risk_level) {
            'High' => 'bg-danger-subtle text-danger border border-danger-subtle',
            'Medium' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'Low' => 'bg-success-subtle text-success border border-success-subtle',
            default => 'bg-secondary-subtle text-secondary',
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'signed' => 'bg-success text-white',
            'sent_for_signature' => 'bg-info text-dark',
            'analyzed' => 'bg-primary text-white',
            'analyzing' => 'bg-warning text-dark',
            'expired' => 'bg-dark text-white',
            default => 'bg-secondary text-white',
        };
    }

    public function statusLabel(): string
    {
        return ucwords(str_replace('_', ' ', $this->status));
    }
}
