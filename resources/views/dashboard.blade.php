@extends('layouts.app')

@section('title', 'Executive Dashboard')
@section('page_title', 'Executive Legal Risk Dashboard')
@section('page_subtitle', 'Real-time portfolio risk telemetry, clause breakdown, and renewal governance')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div class="text-muted small">
        <i class="bi bi-shield-lock text-primary me-1"></i>
        Logged in as <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->organization ?? 'ClauseAI Workspace' }})
    </div>
    <div class="d-flex gap-2">
        <form method="POST" action="{{ route('dashboard.check-renewals') }}">
            @csrf
            <button type="submit" class="btn btn-outline-warning btn-sm fw-semibold text-dark">
                <i class="bi bi-arrow-repeat me-1"></i> Run Renewal Check Now
            </button>
        </form>
        <a href="{{ route('contracts.create') }}" class="btn btn-primary btn-sm fw-semibold">
            <i class="bi bi-cloud-arrow-up me-1"></i> Upload & Analyze Contract
        </a>
    </div>
</div>

{{-- KPI Cards --}}
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="clause-card kpi-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Total Contracts</div>
                    <div class="fs-2 fw-bold mt-1">{{ $totalContracts }}</div>
                </div>
                <div class="kpi-icon bg-primary-subtle text-primary">
                    <i class="bi bi-file-earmark-text"></i>
                </div>
            </div>
            <div class="small text-muted mt-2"><a href="{{ route('contracts.index') }}" class="text-decoration-none">View repository &rarr;</a></div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="clause-card kpi-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">High-Risk Contracts</div>
                    <div class="fs-2 fw-bold text-danger mt-1">{{ $highRiskContracts }}</div>
                </div>
                <div class="kpi-icon bg-danger-subtle text-danger">
                    <i class="bi bi-exclamation-octagon"></i>
                </div>
            </div>
            <div class="small text-muted mt-2"><a href="{{ route('contracts.index', ['risk' => 'High']) }}" class="text-danger text-decoration-none">Review flagged contracts &rarr;</a></div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="clause-card kpi-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Pending Signatures</div>
                    <div class="fs-2 fw-bold text-info mt-1">{{ $pendingSignatures }}</div>
                </div>
                <div class="kpi-icon bg-info-subtle text-info-emphasis">
                    <i class="bi bi-pen"></i>
                </div>
            </div>
            <div class="small text-muted mt-2"><a href="{{ route('contracts.index', ['status' => 'sent_for_signature']) }}" class="text-decoration-none">Track envelopes &rarr;</a></div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="clause-card kpi-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Upcoming Renewals (60d)</div>
                    <div class="fs-2 fw-bold text-warning mt-1">{{ $upcomingRenewals }}</div>
                </div>
                <div class="kpi-icon bg-warning-subtle text-warning-emphasis">
                    <i class="bi bi-alarm"></i>
                </div>
            </div>
            <div class="small text-muted mt-2"><a href="{{ route('obligations.index') }}" class="text-decoration-none">Manage deadlines &rarr;</a></div>
        </div>
    </div>
</div>

{{-- Charts Row --}}
<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="clause-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Portfolio Risk Distribution</h2>
                <span class="badge bg-light text-muted border">By Contract</span>
            </div>
            <div style="height: 250px; position: relative;">
                <canvas id="riskDistributionChart"></canvas>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="clause-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Extracted Clauses by Legal Category</h2>
                <span class="badge bg-light text-muted border">AI Segmentation</span>
            </div>
            <div style="height: 250px; position: relative;">
                <canvas id="clausesCategoryChart"></canvas>
            </div>
        </div>
    </div>
</div>

{{-- Bottom Row: Recent Contracts + Obligations + Activity Feed --}}
<div class="row g-4">
    <div class="col-xl-7">
        <div class="clause-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Recently Analyzed Contracts</h2>
                <a href="{{ route('contracts.index') }}" class="small text-decoration-none fw-semibold">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Contract / Counterparty</th>
                            <th>Type</th>
                            <th>Risk Score</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentContracts as $contract)
                            <tr>
                                <td>
                                    <a href="{{ route('contracts.show', $contract) }}" class="fw-semibold text-dark text-decoration-none d-block">
                                        {{ $contract->title }}
                                    </a>
                                    <span class="text-muted">{{ $contract->counterparty_name }}</span>
                                </td>
                                <td><span class="badge bg-light text-dark border">{{ $contract->contract_type }}</span></td>
                                <td>
                                    @if($contract->overall_risk_level)
                                        <span class="badge {{ $contract->riskBadgeClass() }}">
                                            {{ $contract->overall_risk_level }} ({{ $contract->overall_risk_score }})
                                        </span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary">Pending</span>
                                    @endif
                                </td>
                                <td><span class="badge {{ $contract->statusBadgeClass() }}">{{ $contract->statusLabel() }}</span></td>
                                <td class="text-end">
                                    <a href="{{ route('contracts.show', $contract) }}" class="btn btn-sm btn-outline-primary">Open</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">No contracts uploaded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="clause-card p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Upcoming Obligations & Notice Windows</h2>
                <a href="{{ route('obligations.index') }}" class="small text-decoration-none fw-semibold">Full Tracker</a>
            </div>
            @forelse($urgentObligations as $ob)
                @php $days = $ob->daysRemaining(); @endphp
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <div>
                        <div class="fw-semibold small">{{ $ob->title }}</div>
                        <div class="text-muted" style="font-size:0.78rem;">
                            {{ $ob->contract->title }} &bull; <span class="text-primary">{{ $ob->obligation_type }}</span>
                        </div>
                    </div>
                    <div class="text-end">
                        <div class="small fw-semibold {{ $days < 0 ? 'text-danger' : ($days <= 30 ? 'text-warning-emphasis' : 'text-dark') }}">
                            {{ $ob->due_date->format('M d, Y') }}
                        </div>
                        <span class="badge {{ $days < 0 ? 'bg-danger' : ($days <= 30 ? 'bg-warning text-dark' : 'bg-light text-dark border') }}">
                            {{ $days < 0 ? abs($days) . 'd overdue' : "In {$days}d" }}
                        </span>
                    </div>
                </div>
            @empty
                <div class="text-muted small py-3 text-center">No active obligations scheduled.</div>
            @endforelse
        </div>
    </div>

    <div class="col-xl-5">
        <div class="clause-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Recent Activity & Audit Feed</h2>
                <a href="{{ route('audit.index') }}" class="small text-decoration-none fw-semibold">Full Audit Log</a>
            </div>
            <div class="audit-timeline">
                @forelse($recentActivities as $log)
                    <div class="audit-timeline-item">
                        <span class="audit-timeline-dot"></span>
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="badge {{ $log->actionBadgeClass() }}" style="font-size: 0.68rem;">{{ $log->action }}</span>
                            <small class="text-muted" style="font-size: 0.72rem;">{{ $log->created_at->diffForHumans() }}</small>
                        </div>
                        <div class="small text-dark">{{ $log->description }}</div>
                        <div class="text-muted mt-1" style="font-size: 0.72rem;">
                            <i class="bi bi-person me-1"></i>{{ $log->user?->name ?? 'System Scheduler' }}
                            @if($log->ip_address)
                                &bull; IP: {{ $log->ip_address }}
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="text-muted small">No audit activity recorded yet.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    // 1. Risk Distribution Doughnut Chart
    const riskCtx = document.getElementById('riskDistributionChart');
    if (riskCtx) {
        new Chart(riskCtx, {
            type: 'doughnut',
            data: {
                labels: ['High Risk', 'Medium Risk', 'Low Risk'],
                datasets: [{
                    data: [{{ $riskCounts['High'] }}, {{ $riskCounts['Medium'] }}, {{ $riskCounts['Low'] }}],
                    backgroundColor: ['#dc2626', '#f59e0b', '#16a34a'],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '64%',
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    }

    // 2. Clauses by Category Bar Chart
    const catCtx = document.getElementById('clausesCategoryChart');
    if (catCtx) {
        const labels = @json(array_keys($clausesByCategory));
        const values = @json(array_values($clausesByCategory));
        new Chart(catCtx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Clauses Extracted',
                    data: values,
                    backgroundColor: '#2563eb',
                    borderRadius: 6,
                    maxBarThickness: 38
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                    x: { grid: { display: false } }
                }
            }
        });
    }
});
</script>
@endpush
