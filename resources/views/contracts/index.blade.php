@extends('layouts.app')

@section('title', 'Contract Repository')
@section('page_title', 'Contract Repository')
@section('page_subtitle', 'Search, filter, and audit all ingested legal agreements')

@section('content')
<div class="clause-card p-3 mb-4">
    <form method="GET" action="{{ route('contracts.index') }}" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Search Title or Counterparty</label>
            <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="e.g. CloudScale, NDA, Lease...">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Risk Level</label>
            <select name="risk" class="form-select form-select-sm">
                <option value="">All Risks</option>
                @foreach(['High', 'Medium', 'Low'] as $r)
                    <option value="{{ $r }}" {{ request('risk') === $r ? 'selected' : '' }}>{{ $r }} Risk</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Contract Type</label>
            <select name="type" class="form-select form-select-sm">
                <option value="">All Types</option>
                @foreach($contractTypes as $t)
                    <option value="{{ $t }}" {{ request('type') === $t ? 'selected' : '' }}>{{ $t }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Workflow Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All Statuses</option>
                @foreach(['uploaded', 'analyzing', 'analyzed', 'sent_for_signature', 'signed', 'expired'] as $s)
                    <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucwords(str_replace('_', ' ', $s)) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-funnel me-1"></i>Filter</button>
            <a href="{{ route('contracts.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>
</div>

<div class="clause-card overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small text-uppercase text-muted">
                <tr>
                    <th class="ps-4">Contract & Counterparty</th>
                    <th>Type</th>
                    <th>Clauses</th>
                    <th>Overall Risk</th>
                    <th>Expiration</th>
                    <th>Status</th>
                    <th class="text-end pe-4">Actions</th>
                </tr>
            </thead>
            <tbody class="small">
                @forelse($contracts as $contract)
                    <tr>
                        <td class="ps-4">
                            <a href="{{ route('contracts.show', $contract) }}" class="fw-bold text-dark text-decoration-none d-block">
                                {{ $contract->title }}
                            </a>
                            <span class="text-muted">
                                <i class="bi bi-building me-1"></i>{{ $contract->counterparty_name }}
                                &bull; <span class="text-uppercase">{{ $contract->file_type }}</span>
                            </span>
                        </td>
                        <td><span class="badge bg-light text-dark border">{{ $contract->contract_type }}</span></td>
                        <td>
                            <span class="fw-semibold">{{ $contract->clauses_count }}</span> total
                            @if($contract->high_risk_clauses_count > 0)
                                <span class="badge bg-danger-subtle text-danger ms-1">{{ $contract->high_risk_clauses_count }} High</span>
                            @endif
                        </td>
                        <td>
                            @if($contract->overall_risk_level)
                                <span class="badge {{ $contract->riskBadgeClass() }} px-2 py-1">
                                    {{ $contract->overall_risk_level }} &bull; {{ $contract->overall_risk_score }}/100
                                </span>
                            @else
                                <span class="badge bg-secondary-subtle text-secondary">Not Analyzed</span>
                            @endif
                        </td>
                        <td>
                            {{ $contract->expiration_date ? $contract->expiration_date->format('M d, Y') : '—' }}
                        </td>
                        <td>
                            <span class="badge {{ $contract->statusBadgeClass() }}">{{ $contract->statusLabel() }}</span>
                        </td>
                        <td class="text-end pe-4">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('contracts.show', $contract) }}" class="btn btn-outline-primary" title="Open Workspace">
                                    <i class="bi bi-eye"></i> Workspace
                                </a>
                                <a href="{{ route('contracts.report', $contract) }}" class="btn btn-outline-secondary" title="Risk Report">
                                    <i class="bi bi-printer"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-folder2-open fs-2 d-block mb-2"></i>
                            No contracts matched your filter criteria.
                            <div class="mt-2">
                                <a href="{{ route('contracts.create') }}" class="btn btn-primary btn-sm">Upload First Contract</a>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($contracts->hasPages())
        <div class="p-3 border-top bg-light">
            {{ $contracts->links() }}
        </div>
    @endif
</div>
@endsection
