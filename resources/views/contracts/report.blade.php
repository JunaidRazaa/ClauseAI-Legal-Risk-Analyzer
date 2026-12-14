<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Risk Assessment Report — {{ $contract->title }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/clauseai.css') }}" rel="stylesheet">
</head>
<body class="bg-white py-4">
<div class="container" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom no-print">
        <a href="{{ route('contracts.show', $contract) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Workspace
        </a>
        <button onclick="window.print()" class="btn btn-primary btn-sm fw-semibold">
            <i class="bi bi-printer me-1"></i> Print / Save as PDF
        </button>
    </div>

    <div class="d-flex justify-content-between align-items-start mb-4 pb-3 border-bottom border-2 border-dark">
        <div>
            <div class="text-uppercase small fw-bold text-primary">ClauseAI Legal Risk Assessment Report</div>
            <h1 class="h3 fw-bold mt-1 mb-1">{{ $contract->title }}</h1>
            <div class="text-muted small">
                Counterparty: <strong>{{ $contract->counterparty_name }}</strong> &bull;
                Type: <strong>{{ $contract->contract_type }}</strong> &bull;
                Generated: {{ now()->format('M d, Y H:i') }} UTC
            </div>
        </div>
        <div class="text-end">
            <div class="fs-2 fw-bold {{ $contract->overall_risk_level === 'High' ? 'text-danger' : ($contract->overall_risk_level === 'Medium' ? 'text-warning-emphasis' : 'text-success') }}">
                {{ $contract->overall_risk_score }}/100
            </div>
            <span class="badge {{ $contract->riskBadgeClass() }}">{{ $contract->overall_risk_level }} Risk</span>
        </div>
    </div>

    <div class="mb-4">
        <h2 class="h6 text-uppercase fw-bold text-dark">1. Executive Summary</h2>
        <p class="small text-secondary">{{ $contract->executive_summary }}</p>
    </div>

    @if(!empty($contract->missing_clauses))
        <div class="mb-4 p-3 rounded border border-warning bg-warning-subtle">
            <h2 class="h6 text-uppercase fw-bold text-warning-emphasis mb-2">2. Missing Standard Clauses</h2>
            <ul class="small mb-0">
                @foreach($contract->missing_clauses as $missing)
                    <li>{{ $missing }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mb-4">
        <h2 class="h6 text-uppercase fw-bold text-dark mb-3">3. Clause-by-Clause Risk Matrix ({{ $contract->clauses->count() }})</h2>
        @foreach($contract->clauses as $clause)
            <div class="border rounded p-3 mb-3" style="page-break-inside: avoid;">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong>{{ $clause->clause_number }} — {{ $clause->clause_title }} ({{ $clause->category }})</strong>
                    <span class="badge {{ $clause->riskBadgeClass() }}">{{ $clause->risk_level }} ({{ $clause->risk_score }})</span>
                </div>
                <div class="small mb-2"><strong>Plain-Language Summary:</strong> {{ $clause->plain_language_summary }}</div>
                @if($clause->vulnerability_explanation)
                    <div class="small text-danger mb-2"><strong>Vulnerability:</strong> {{ $clause->vulnerability_explanation }}</div>
                @endif
                @if($clause->suggested_revision)
                    <div class="small text-success mb-2"><strong>Suggested Redline:</strong> {{ $clause->suggested_revision }}</div>
                @endif
                <div class="small text-muted fst-italic border-top pt-2 mt-2">Original Text: "{{ $clause->original_text }}"</div>
            </div>
        @endforeach
    </div>

    @if($contract->obligations->count() > 0)
        <div class="mb-4">
            <h2 class="h6 text-uppercase fw-bold text-dark mb-2">4. Key Obligations & Renewal Deadlines</h2>
            <table class="table table-bordered table-sm small">
                <thead class="table-light">
                    <tr>
                        <th>Obligation</th>
                        <th>Type</th>
                        <th>Due Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($contract->obligations as $ob)
                        <tr>
                            <td>{{ $ob->title }}</td>
                            <td>{{ $ob->obligation_type }}</td>
                            <td>{{ $ob->due_date->format('M d, Y') }}</td>
                            <td class="text-uppercase">{{ $ob->status }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
</body>
</html>
