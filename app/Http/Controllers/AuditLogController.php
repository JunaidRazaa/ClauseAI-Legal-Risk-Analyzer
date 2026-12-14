<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Contract;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = AuditLog::with(['user', 'contract'])->latest('created_at');

        if ($action = $request->input('action')) {
            $query->where('action', $action);
        }

        if ($contractId = $request->input('contract_id')) {
            $query->where('contract_id', $contractId);
        }

        $logs = $query->paginate(20)->withQueryString();
        $actions = AuditLog::select('action')->distinct()->orderBy('action')->pluck('action');
        $contracts = Contract::orderBy('title')->get(['id', 'title']);

        return view('audit.index', compact('logs', 'actions', 'contracts'));
    }
}
