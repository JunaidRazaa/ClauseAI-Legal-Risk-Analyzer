<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractClause extends Model
{
    use HasFactory;

    protected $fillable = [
        'contract_id',
        'clause_number',
        'clause_title',
        'category',
        'original_text',
        'plain_language_summary',
        'risk_level',
        'risk_score',
        'vulnerability_explanation',
        'suggested_revision',
        'is_ambiguous',
    ];

    protected function casts(): array
    {
        return [
            'risk_score' => 'integer',
            'is_ambiguous' => 'boolean',
        ];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function riskBadgeClass(): string
    {
        return match ($this->risk_level) {
            'High' => 'badge-risk-high',
            'Medium' => 'badge-risk-medium',
            default => 'badge-risk-low',
        };
    }
}
