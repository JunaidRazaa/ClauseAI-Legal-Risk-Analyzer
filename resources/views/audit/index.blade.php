@extends('layouts.app')

@section('title', 'Immutable Audit Trail')
@section('page_title', 'Immutable Audit Trail')
@section('page_subtitle', 'Append-only compliance ledger of every document, AI analysis, e-signature, and renewal event')

@section('content')
<div class="clause-card p-3 mb-4">
    <form method="GET" action="{{ route('audit.index') }}" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Filter by Event Action</label>
            <select name="action" class="form-select form-select-sm">
                <option value="">All Actions</option>
                @foreach($actions as $act)
                    <option value="{{ $act }}" {{ request('action') === $act ? 'selected' : '' }}>{{ $act }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-5">
            <label class="form-label small fw-semibold mb-1">Filter by Contract</label>
            <select name="contract_id" class="form-select form-select-sm">
                <option value="">All Contracts</option>
                @foreach($contracts as $c)
                    <option value="{{ $c->id }}" {{ (string) request('contract_id') === (string) $c->id ? 'selected' : '' }}>{{ $c->title }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Apply Filters</button>
            <a href="{{ route('audit.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>
</div>

<div class="clause-card overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light text-uppercase text-muted">
                <tr>
                    <th class="ps-4">Timestamp</th>
                    <th>Action</th>
                    <th>Contract</th>
                    <th>Description</th>
                    <th>Actor & IP</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    <tr>
                        <td class="ps-4 text-nowrap text-muted">{{ $log->created_at->format('M d, Y H:i:s') }}</td>
                        <td><span class="badge {{ $log->actionBadgeClass() }}">{{ $log->action }}</span></td>
                        <td>
                            @if($log->contract)
                                <a href="{{ route('contracts.show', $log->contract) }}" class="fw-semibold text-decoration-none">{{ $log->contract->title }}</a>
                            @else
                                <span class="text-muted">System / Global</span>
                            @endif
                        </td>
                        <td>{{ $log->description }}</td>
                        <td class="text-nowrap">
                            <div class="fw-semibold">{{ $log->user?->name ?? 'System' }}</div>
                            <code class="text-muted">{{ $log->ip_address ?? '127.0.0.1' }}</code>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center py-5 text-muted">No audit logs found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($logs->hasPages())
        <div class="p-3 border-top bg-light">{{ $logs->links() }}</div>
    @endif
</div>
@endsection
