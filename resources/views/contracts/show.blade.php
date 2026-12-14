@extends('layouts.app')

@section('title', $contract->title)
@section('page_title', $contract->title)
@section('page_subtitle', $contract->counterparty_name . ' • ' . $contract->contract_type)

@section('content')
{{-- Top Summary Bar --}}
<div class="clause-card p-4 mb-4">
    <div class="row g-4 align-items-center">
        <div class="col-md-auto text-center">
            @php
                $gaugeClass = match($contract->overall_risk_level) {
                    'High' => 'risk-high',
                    'Medium' => 'risk-medium',
                    default => 'risk-low',
                };
            @endphp
            <div class="risk-gauge {{ $gaugeClass }} mx-auto">
                <span class="fs-2 lh-1">{{ $contract->overall_risk_score }}</span>
                <span style="font-size: 0.7rem;" class="text-uppercase mt-1">{{ $contract->overall_risk_level ?? 'N/A' }} Risk</span>
            </div>
        </div>

        <div class="col-md">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <span class="badge {{ $contract->statusBadgeClass() }}">{{ $contract->statusLabel() }}</span>
                <span class="badge bg-light text-dark border">{{ $contract->contract_type }}</span>
                <span class="badge bg-light text-dark border text-uppercase">{{ $contract->file_type }}</span>
                @if($contract->effective_date)
                    <span class="small text-muted"><i class="bi bi-calendar-event me-1"></i>Effective: {{ $contract->effective_date->format('M d, Y') }}</span>
                @endif
                @if($contract->expiration_date)
                    <span class="small text-muted"><i class="bi bi-calendar-x me-1"></i>Expires: {{ $contract->expiration_date->format('M d, Y') }}</span>
                @endif
            </div>

            <h2 class="h6 fw-bold text-dark mb-1">Executive Summary</h2>
            <p class="small text-secondary mb-3">{{ $contract->executive_summary ?: 'No AI summary generated yet. Click Re-Analyze to run ClauseAI.' }}</p>

            {{-- Missing Clauses Alert Box --}}
            @if(!empty($contract->missing_clauses))
                <div class="alert alert-warning border-warning-subtle bg-warning-subtle text-warning-emphasis py-2 px-3 mb-0 small">
                    <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Missing Standard Protective Clauses Detected ({{ count($contract->missing_clauses) }}):</div>
                    <div class="d-flex flex-wrap gap-1">
                        @foreach($contract->missing_clauses as $missing)
                            <span class="badge bg-white text-dark border border-warning">{{ $missing }}</span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-auto d-flex flex-lg-column gap-2">
            <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#sendSignatureModal">
                <i class="bi bi-pen-fill me-1"></i> Send for Signature
            </button>
            <a href="{{ route('contracts.report', $contract) }}" class="btn btn-outline-dark btn-sm fw-semibold" target="_blank">
                <i class="bi bi-file-earmark-pdf me-1"></i> Download Report
            </a>
            <form method="POST" action="{{ route('contracts.reanalyze', $contract) }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary btn-sm w-100 fw-semibold">
                    <i class="bi bi-arrow-clockwise me-1"></i> Re-Analyze
                </button>
            </form>
            <form method="POST" action="{{ route('contracts.destroy', $contract) }}" onsubmit="return confirm('Permanently delete this contract and its clauses?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger btn-sm w-100">
                    <i class="bi bi-trash me-1"></i> Delete
                </button>
            </form>
        </div>
    </div>
</div>

{{-- Workspace Navigation Tabs --}}
<ul class="nav nav-tabs mb-3 fw-semibold" id="contractWorkspaceTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="clauses-tab-btn" data-bs-toggle="tab" data-bs-target="#clauses-tab" type="button" role="tab">
            <i class="bi bi-list-check me-1"></i> Clauses & Risk Analysis
            <span class="badge bg-secondary-subtle text-dark ms-1">{{ $clauseStats['total'] }}</span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="obligations-tab-btn" data-bs-toggle="tab" data-bs-target="#obligations-tab" type="button" role="tab">
            <i class="bi bi-calendar2-week me-1"></i> Obligations & Milestones
            <span class="badge bg-secondary-subtle text-dark ms-1">{{ $contract->obligations->count() }}</span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="signature-tab-btn" data-bs-toggle="tab" data-bs-target="#signature-tab" type="button" role="tab">
            <i class="bi bi-vector-pen me-1"></i> E-Signature Status
            <span class="badge bg-secondary-subtle text-dark ms-1">{{ $contract->signatureRequests->count() }}</span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="audit-tab-btn" data-bs-toggle="tab" data-bs-target="#audit-tab" type="button" role="tab">
            <i class="bi bi-shield-lock me-1"></i> Immutable Audit Trail
            <span class="badge bg-secondary-subtle text-dark ms-1">{{ $contract->auditLogs->count() }}</span>
        </button>
    </li>
</ul>

<div class="tab-content">
    {{-- TAB 1: CLAUSES & RISK ANALYSIS --}}
    <div class="tab-pane fade show active" id="clauses-tab" role="tabpanel">
        <div class="clause-card p-3 mb-3">
            <div class="row g-2 align-items-center">
                <div class="col-md-3">
                    <select id="clauseRiskFilter" class="form-select form-select-sm">
                        <option value="ALL">All Risk Levels ({{ $clauseStats['total'] }})</option>
                        <option value="High">High Risk ({{ $clauseStats['high'] }})</option>
                        <option value="Medium">Medium Risk ({{ $clauseStats['medium'] }})</option>
                        <option value="Low">Low Risk ({{ $clauseStats['low'] }})</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select id="clauseCategoryFilter" class="form-select form-select-sm">
                        <option value="ALL">All Legal Categories</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <div class="form-check form-switch mb-0 small">
                        <input class="form-check-input" type="checkbox" id="clauseAmbiguousOnly">
                        <label class="form-check-label fw-semibold" for="clauseAmbiguousOnly">Ambiguous Only ({{ $clauseStats['ambiguous'] }})</label>
                    </div>
                </div>
                <div class="col-md-3 text-md-end">
                    <div class="form-check form-switch d-inline-block mb-0 small">
                        <input class="form-check-input" type="checkbox" id="sideBySideToggle" checked>
                        <label class="form-check-label fw-semibold text-primary" for="sideBySideToggle">Side-by-Side Comparison</label>
                    </div>
                </div>
            </div>
            <div class="small text-muted mt-2">
                Showing <strong id="visibleClauseCount">{{ $clauseStats['total'] }}</strong> of {{ $clauseStats['total'] }} segmented clauses.
            </div>
        </div>

        @forelse($contract->clauses as $clause)
            <div class="clause-card clause-item-card risk-{{ $clause->risk_level }} p-4 mb-3"
                 data-risk="{{ $clause->risk_level }}"
                 data-category="{{ $clause->category }}"
                 data-ambiguous="{{ $clause->is_ambiguous ? '1' : '0' }}">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <span class="badge bg-dark me-1">{{ $clause->clause_number }}</span>
                        <span class="badge bg-light text-dark border me-1">{{ $clause->category }}</span>
                        @if($clause->is_ambiguous)
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                <i class="bi bi-question-circle-fill me-1"></i>Ambiguous Wording
                            </span>
                        @endif
                        <h3 class="h6 fw-bold mt-2 mb-0">{{ $clause->clause_title }}</h3>
                    </div>
                    <div class="text-end">
                        <span class="badge {{ $clause->riskBadgeClass() }} px-3 py-2">
                            {{ $clause->risk_level }} Risk &bull; {{ $clause->risk_score }}/100
                        </span>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-lg-6 clause-split-col">
                        <div class="small fw-bold text-uppercase text-muted mb-1">
                            <i class="bi bi-file-text me-1"></i> Original Legal Text
                        </div>
                        <div class="clause-legal-box h-100">
                            {{ $clause->original_text }}
                        </div>
                    </div>

                    <div class="col-lg-6 clause-split-col">
                        <div class="small fw-bold text-uppercase text-primary mb-1">
                            <i class="bi bi-translate me-1"></i> Plain-Language Translation ("What This Means For You")
                        </div>
                        <div class="clause-plain-box mb-3">
                            {{ $clause->plain_language_summary }}
                        </div>

                        @if($clause->vulnerability_explanation)
                            <div class="alert alert-danger py-2 px-3 mb-2 small border-0">
                                <div class="fw-bold"><i class="bi bi-shield-exclamation me-1"></i> Vulnerability Flagged:</div>
                                <div>{{ $clause->vulnerability_explanation }}</div>
                            </div>
                        @endif

                        @if($clause->suggested_revision)
                            <div class="clause-redline-box">
                                <div class="fw-bold mb-1"><i class="bi bi-check2-circle me-1"></i> Suggested Redline / Safer Alternative:</div>
                                <div>{{ $clause->suggested_revision }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="clause-card p-5 text-center text-muted">
                <i class="bi bi-search fs-2 d-block mb-2"></i>
                No clauses extracted yet. Click <strong>Re-Analyze</strong> above to trigger AI segmentation.
            </div>
        @endforelse
    </div>

    {{-- TAB 2: OBLIGATIONS & MILESTONES --}}
    <div class="tab-pane fade" id="obligations-tab" role="tabpanel">
        <div class="clause-card p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h3 class="h6 fw-bold mb-0">Tracked Renewal Dates, Notice Windows & Deliverables</h3>
                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addObligationModal">
                    <i class="bi bi-plus-lg me-1"></i> Add Obligation
                </button>
            </div>

            <div class="table-responsive">
                <table class="table align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Obligation</th>
                            <th>Type</th>
                            <th>Due Date</th>
                            <th>Notice Window</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($contract->obligations as $ob)
                            @php $days = $ob->daysRemaining(); @endphp
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $ob->title }}</div>
                                    <div class="text-muted">{{ $ob->description }}</div>
                                </td>
                                <td><span class="badge bg-light text-dark border">{{ $ob->obligation_type }}</span></td>
                                <td>
                                    <div class="fw-semibold">{{ $ob->due_date->format('M d, Y') }}</div>
                                    <div class="text-muted">{{ $days < 0 ? abs($days) . ' days overdue' : "In {$days} days" }}</div>
                                </td>
                                <td>{{ $ob->notice_days_before }} days prior</td>
                                <td><span class="badge {{ $ob->statusBadgeClass() }} text-uppercase">{{ $ob->status }}</span></td>
                                <td class="text-end">
                                    @if($ob->status !== 'completed')
                                        <form method="POST" action="{{ route('obligations.complete', $ob) }}" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-outline-success">Mark Complete</button>
                                        </form>
                                    @else
                                        <span class="text-success small"><i class="bi bi-check-all"></i> Done</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-4 text-muted">No obligations extracted for this contract.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- TAB 3: E-SIGNATURE STATUS --}}
    <div class="tab-pane fade" id="signature-tab" role="tabpanel">
        <div class="clause-card p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h3 class="h6 fw-bold mb-0">Digital Signature Envelopes</h3>
                    <div class="small text-muted">
                        Mode:
                        @if($isSandboxMode)
                            <span class="badge bg-info-subtle text-info-emphasis">Sandbox Simulation Mode Active (Demo Ready)</span>
                        @else
                            <span class="badge bg-success-subtle text-success">DocuSign REST API Live</span>
                        @endif
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#sendSignatureModal">
                    <i class="bi bi-send me-1"></i> Dispatch New Signature Request
                </button>
            </div>

            @forelse($contract->signatureRequests as $sig)
                <div class="border rounded-3 p-3 mb-3 bg-light">
                    <div class="row g-3 align-items-center">
                        <div class="col-md-5">
                            <div class="fw-bold">{{ $sig->signer_name }}</div>
                            <div class="small text-muted">{{ $sig->signer_email }}</div>
                            <div class="small text-secondary mt-1">
                                Envelope: <code>{{ $sig->envelope_id }}</code> &bull; Provider: <strong class="text-uppercase">{{ $sig->provider }}</strong>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <span class="badge {{ $sig->statusBadgeClass() }} text-uppercase px-3 py-2">{{ $sig->status }}</span>
                            <div class="small text-muted mt-1">
                                Sent: {{ $sig->sent_at ? $sig->sent_at->format('M d, Y H:i') : '—' }}
                                @if($sig->completed_at)
                                    <br>Completed: {{ $sig->completed_at->format('M d, Y H:i') }}
                                @endif
                            </div>
                        </div>
                        <div class="col-md-4 text-md-end">
                            @if($sig->provider === 'sandbox' && !in_array($sig->status, ['signed', 'declined', 'voided'], true))
                                <a href="{{ route('signatures.sandbox.show', $sig->envelope_id) }}" class="btn btn-success btn-sm fw-semibold">
                                    <i class="bi bi-pen me-1"></i> Simulate Signer Action (Demo Mode)
                                </a>
                            @endif
                            @if(!in_array($sig->status, ['signed', 'voided', 'declined'], true))
                                <form method="POST" action="{{ route('signatures.void', $sig) }}" class="d-inline ms-1">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-danger btn-sm">Void</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center py-4 text-muted small">
                    <i class="bi bi-envelope-paper fs-2 d-block mb-2"></i>
                    This contract has not been dispatched for digital signature yet.
                </div>
            @endforelse
        </div>
    </div>

    {{-- TAB 4: IMMUTABLE AUDIT TRAIL --}}
    <div class="tab-pane fade" id="audit-tab" role="tabpanel">
        <div class="clause-card p-4">
            <h3 class="h6 fw-bold mb-3">Immutable Contract Audit Trail</h3>
            <div class="audit-timeline">
                @forelse($contract->auditLogs as $log)
                    <div class="audit-timeline-item">
                        <span class="audit-timeline-dot"></span>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                            <span class="badge {{ $log->actionBadgeClass() }}">{{ $log->action }}</span>
                            <span class="small text-muted">{{ $log->created_at->format('M d, Y h:i:s A') }}</span>
                        </div>
                        <div class="small text-dark">{{ $log->description }}</div>
                        <div class="small text-muted mt-1">
                            Actor: <strong>{{ $log->user?->name ?? 'System / External Webhook' }}</strong>
                            @if($log->ip_address)
                                &bull; IP: <code>{{ $log->ip_address }}</code>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="text-muted small">No audit events recorded for this contract.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

{{-- Send for Signature Modal --}}
<div class="modal fade" id="sendSignatureModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('signatures.dispatch', $contract) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pen me-2 text-primary"></i>Dispatch for Digital Signature</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small py-2">
                        @if($isSandboxMode)
                            <strong>Sandbox Simulation Mode:</strong> Generates an interactive signing link so evaluators can draw/type a signature live without paid DocuSign credentials.
                        @else
                            <strong>DocuSign API Mode:</strong> Creates and dispatches a live DocuSign envelope via REST API v2.1.
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Signer Full Name</label>
                        <input type="text" name="signer_name" class="form-control" placeholder="e.g., Jane Doe (VP Procurement)" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Signer Email Address</label>
                        <input type="email" name="signer_email" class="form-control" placeholder="jane.doe@counterparty.com" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold">Send Signature Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Add Obligation Modal --}}
<div class="modal fade" id="addObligationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('obligations.store') }}">
                @csrf
                <input type="hidden" name="contract_id" value="{{ $contract->id }}">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Add Contract Obligation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Obligation Title</label>
                        <input type="text" name="title" class="form-control" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Type</label>
                            <select name="obligation_type" class="form-select" required>
                                @foreach(['Renewal', 'Notice Window', 'Payment Milestone', 'Expiration', 'Compliance Deliverable'] as $obType)
                                    <option value="{{ $obType }}">{{ $obType }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Due Date</label>
                            <input type="date" name="due_date" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Notice Days Before Due Date</label>
                        <input type="number" name="notice_days_before" value="30" min="1" max="365" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Description</label>
                        <textarea name="description" rows="3" class="form-control" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Save Obligation</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
