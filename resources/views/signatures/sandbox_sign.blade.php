<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sandbox E-Signature — {{ $signatureRequest->contract->title }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/clauseai.css') }}" rel="stylesheet">
</head>
<body class="bg-light py-4">
<div class="container" style="max-width: 820px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary px-3 py-2"><i class="bi bi-shield-check me-1"></i> ClauseAI E-Sign Sandbox</span>
            <code class="small">{{ $signatureRequest->envelope_id }}</code>
        </div>
        @auth
            <a href="{{ route('contracts.show', $signatureRequest->contract) }}" class="btn btn-sm btn-outline-secondary">
                &larr; Return to Contract
            </a>
        @endauth
    </div>

    <div class="clause-card p-4 p-md-5">
        <div class="border-bottom pb-3 mb-4">
            <h1 class="h4 fw-bold mb-1">{{ $signatureRequest->contract->title }}</h1>
            <div class="small text-muted">
                Counterparty: <strong>{{ $signatureRequest->contract->counterparty_name }}</strong> &bull;
                Designated Signer: <strong>{{ $signatureRequest->signer_name }}</strong> ({{ $signatureRequest->signer_email }})
            </div>
        </div>

        @if(in_array($signatureRequest->status, ['signed', 'declined', 'voided'], true))
            <div class="alert alert-{{ $signatureRequest->status === 'signed' ? 'success' : 'danger' }} text-center py-4">
                <i class="bi bi-{{ $signatureRequest->status === 'signed' ? 'patch-check-fill' : 'x-octagon-fill' }} fs-1 d-block mb-2"></i>
                <h2 class="h5 fw-bold text-uppercase">Envelope {{ $signatureRequest->status }}</h2>
                <p class="small mb-0">Completed on {{ $signatureRequest->completed_at?->format('M d, Y h:i A') ?? now()->format('M d, Y h:i A') }}.</p>
            </div>
        @else
            <div class="mb-4">
                <h2 class="h6 fw-bold text-uppercase text-muted mb-2">Document Summary Preview</h2>
                <div class="p-3 bg-light border rounded small" style="max-height: 220px; overflow-y: auto;">
                    <p class="mb-2"><strong>Executive Summary:</strong> {{ $signatureRequest->contract->executive_summary }}</p>
                    <hr class="my-2">
                    @foreach($signatureRequest->contract->clauses->take(4) as $clause)
                        <div class="mb-2">
                            <strong>{{ $clause->clause_number }} {{ $clause->clause_title }}:</strong>
                            {{ \Illuminate\Support\Str::limit($clause->original_text, 220) }}
                        </div>
                    @endforeach
                </div>
            </div>

            <form id="sandboxSignForm" method="POST" action="{{ route('signatures.sandbox.complete', $signatureRequest->envelope_id) }}">
                @csrf
                <input type="hidden" name="decision" id="signDecision" value="sign">
                <input type="hidden" name="drawn_signature" id="drawnSignatureInput">

                <div class="mb-3">
                    <label class="form-label small fw-bold">1. Draw Your Signature Below</label>
                    <canvas id="signatureCanvas" class="signature-pad-canvas"></canvas>
                    <div class="text-end mt-1">
                        <button type="button" id="clearSignatureBtn" class="btn btn-sm btn-link text-decoration-none">Clear Drawing</button>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">2. Or Type Full Legal Name to Adopt Electronic Signature</label>
                    <input type="text" name="typed_signature" class="form-control" value="{{ $signatureRequest->signer_name }}" required>
                </div>

                <div class="form-check mb-4 small">
                    <input class="form-check-input" type="checkbox" name="consent_agreed" id="consentAgreed" required>
                    <label class="form-check-label" for="consentAgreed">
                        I agree to be legally bound by this electronic signature in ClauseAI Sandbox Simulation Mode, and understand this event will be permanently logged in the immutable audit trail.
                    </label>
                </div>

                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <button type="button" id="declineBtn" class="btn btn-outline-danger">
                        <i class="bi bi-x-circle me-1"></i> Decline to Sign
                    </button>
                    <button type="submit" class="btn btn-success px-4 fw-semibold">
                        <i class="bi bi-check-circle-fill me-1"></i> Adopt & Complete Signature
                    </button>
                </div>
            </form>
        @endif
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('signatureCanvas');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    const ratio = window.devicePixelRatio || 1;
    canvas.width = canvas.offsetWidth * ratio;
    canvas.height = canvas.offsetHeight * ratio;
    ctx.scale(ratio, ratio);
    ctx.strokeStyle = '#0f172a';
    ctx.lineWidth = 2.2;
    ctx.lineCap = 'round';

    let drawing = false;

    const getPos = (e) => {
        const rect = canvas.getBoundingClientRect();
        const clientX = e.touches ? e.touches[0].clientX : e.clientX;
        const clientY = e.touches ? e.touches[0].clientY : e.clientY;
        return { x: clientX - rect.left, y: clientY - rect.top };
    };

    const startDraw = (e) => {
        drawing = true;
        const pos = getPos(e);
        ctx.beginPath();
        ctx.moveTo(pos.x, pos.y);
    };

    const draw = (e) => {
        if (!drawing) return;
        e.preventDefault();
        const pos = getPos(e);
        ctx.lineTo(pos.x, pos.y);
        ctx.stroke();
    };

    const endDraw = () => {
        drawing = false;
        document.getElementById('drawnSignatureInput').value = canvas.toDataURL('image/png');
    };

    canvas.addEventListener('mousedown', startDraw);
    canvas.addEventListener('mousemove', draw);
    window.addEventListener('mouseup', endDraw);
    canvas.addEventListener('touchstart', startDraw, { passive: false });
    canvas.addEventListener('touchmove', draw, { passive: false });
    canvas.addEventListener('touchend', endDraw);

    document.getElementById('clearSignatureBtn')?.addEventListener('click', () => {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        document.getElementById('drawnSignatureInput').value = '';
    });

    document.getElementById('declineBtn')?.addEventListener('click', () => {
        if (confirm('Decline signing this contract?')) {
            document.getElementById('signDecision').value = 'decline';
            document.getElementById('consentAgreed').removeAttribute('required');
            document.getElementById('sandboxSignForm').submit();
        }
    });
});
</script>
</body>
</html>
