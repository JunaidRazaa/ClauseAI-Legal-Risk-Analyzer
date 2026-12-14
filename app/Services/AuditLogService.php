<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Contract;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLogService
{
    public function log(
        string $action,
        string $description,
        ?Contract $contract = null,
        ?int $userId = null,
        ?array $metadata = null,
        ?string $ipAddress = null
    ): AuditLog {
        return AuditLog::create([
            'contract_id' => $contract?->id,
            'user_id' => $userId ?? Auth::id(),
            'action' => strtoupper($action),
            'description' => $description,
            'ip_address' => $ipAddress ?? (app()->runningInConsole() ? '127.0.0.1' : Request::ip()),
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
