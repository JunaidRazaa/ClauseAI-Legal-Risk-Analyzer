@extends('layouts.app')

@section('title', 'Obligations & Renewals Tracker')
@section('page_title', 'Obligations & Renewals Tracker')
@section('page_subtitle', 'Proactive monitoring of auto-renewal traps, notice windows, and compliance milestones')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <ul class="nav nav-pills gap-1 small fw-semibold">
        <li class="nav-item">
            <a class="nav-link {{ $filter === 'all' ? 'active' : 'bg-white border text-dark' }}" href="{{ route('obligations.index', ['filter' => 'all']) }}">
                All <span class="badge bg-secondary ms-1">{{ $counts['all'] }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $filter === 'upcoming' ? 'active' : 'bg-white border text-dark' }}" href="{{ route('obligations.index', ['filter' => 'upcoming']) }}">
                Upcoming <span class="badge bg-primary ms-1">{{ $counts['upcoming'] }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $filter === 'due_soon' ? 'active' : 'bg-white border text-dark' }}" href="{{ route('obligations.index', ['filter' => 'due_soon']) }}">
                Due Soon (30d) <span class="badge bg-warning text-dark ms-1">{{ $counts['due_soon'] }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $filter === 'overdue' ? 'active' : 'bg-white border text-dark' }}" href="{{ route('obligations.index', ['filter' => 'overdue']) }}">
                Overdue <span class="badge bg-danger ms-1">{{ $counts['overdue'] }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $filter === 'completed' ? 'active' : 'bg-white border text-dark' }}" href="{{ route('obligations.index', ['filter' => 'completed']) }}">
                Completed <span class="badge bg-success ms-1">{{ $counts['completed'] }}</span>
            </a>
        </li>
    </ul>

    <div class="d-flex gap-2">
        <form method="POST" action="{{ route('dashboard.check-renewals') }}">
            @csrf
            <button type="submit" class="btn btn-outline-warning btn-sm text-dark fw-semibold">
                <i class="bi bi-bell-fill me-1"></i> Run Renewal Check Now
            </button>
        </form>
        <button class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#newObligationModal">
            <i class="bi bi-plus-lg me-1"></i> Add Obligation
        </button>
    </div>
</div>

<div class="clause-card overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light text-uppercase text-muted">
                <tr>
                    <th class="ps-4">Obligation & Contract</th>
                    <th>Type</th>
                    <th>Due Date</th>
                    <th>Notice Window</th>
                    <th>Status</th>
                    <th class="text-end pe-4">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($obligations as $ob)
                    @php $days = $ob->daysRemaining(); @endphp
                    <tr>
                        <td class="ps-4">
                            <div class="fw-bold text-dark">{{ $ob->title }}</div>
                            <div class="text-muted">{{ $ob->description }}</div>
                            <a href="{{ route('contracts.show', $ob->contract) }}" class="text-primary text-decoration-none fw-semibold">
                                <i class="bi bi-file-earmark-text me-1"></i>{{ $ob->contract->title }}
                            </a>
                        </td>
                        <td><span class="badge bg-light text-dark border">{{ $ob->obligation_type }}</span></td>
                        <td>
                            <div class="fw-semibold {{ $ob->status !== 'completed' && $days < 0 ? 'text-danger' : '' }}">
                                {{ $ob->due_date->format('M d, Y') }}
                            </div>
                            <span class="text-muted">
                                @if($ob->status === 'completed')
                                    Completed
                                @elseif($days < 0)
                                    Overdue by {{ abs($days) }} day(s)
                                @else
                                    In {{ $days }} day(s)
                                @endif
                            </span>
                        </td>
                        <td>{{ $ob->notice_days_before }} days prior</td>
                        <td><span class="badge {{ $ob->statusBadgeClass() }} text-uppercase">{{ $ob->status }}</span></td>
                        <td class="text-end pe-4">
                            @if($ob->status !== 'completed')
                                <form method="POST" action="{{ route('obligations.complete', $ob) }}" class="d-inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-sm btn-outline-success">Complete</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('obligations.destroy', $ob) }}" class="d-inline ms-1" onsubmit="return confirm('Delete this obligation?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">No obligations found for this filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($obligations->hasPages())
        <div class="p-3 border-top bg-light">{{ $obligations->links() }}</div>
    @endif
</div>

{{-- New Obligation Modal --}}
<div class="modal fade" id="newObligationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('obligations.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Schedule Contract Obligation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Contract</label>
                        <select name="contract_id" class="form-select" required>
                            @foreach($contracts as $c)
                                <option value="{{ $c->id }}">{{ $c->title }} ({{ $c->counterparty_name }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Obligation Title</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g., Annual Renewal Decision" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Obligation Type</label>
                            <select name="obligation_type" class="form-select" required>
                                @foreach(['Renewal', 'Notice Window', 'Payment Milestone', 'Expiration', 'Compliance Deliverable'] as $type)
                                    <option value="{{ $type }}">{{ $type }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Due Date</label>
                            <input type="date" name="due_date" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Alert Notice Window (Days Before)</label>
                        <input type="number" name="notice_days_before" value="30" min="1" max="365" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Description</label>
                        <textarea name="description" rows="3" class="form-control" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Add Obligation</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
