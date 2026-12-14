<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignatureRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'contract_id',
        'provider',
        'envelope_id',
        'signer_name',
        'signer_email',
        'status',
        'signing_url',
        'signed_document_path',
        'sent_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'signed' => 'bg-success text-white',
            'viewed', 'delivered' => 'bg-info text-dark',
            'sent' => 'bg-primary text-white',
            'declined', 'voided' => 'bg-danger text-white',
            default => 'bg-secondary text-white',
        };
    }
}
