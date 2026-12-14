@extends('layouts.app')

@section('title', 'Upload & Analyze Contract')
@section('page_title', 'Analyze New Contract')
@section('page_subtitle', 'Ingest PDF or DOCX legal agreements for automated AI clause extraction & risk scoring')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="clause-card p-4 p-md-5">
            @if($errors->any())
                <div class="alert alert-danger small">
                    <div class="fw-bold mb-1">Please fix the following errors:</div>
                    <ul class="mb-0 ps-3">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form id="contractUploadForm" method="POST" action="{{ route('contracts.store') }}" enctype="multipart/form-data">
                @csrf

                <div class="mb-4">
                    <label class="form-label fw-semibold">Contract Document (PDF or DOCX, Max 20MB) <span class="text-danger">*</span></label>
                    <div id="contractDropzone" class="upload-dropzone">
                        <i class="bi bi-file-earmark-arrow-up text-primary" style="font-size: 2.5rem;"></i>
                        <div class="fw-semibold mt-2">Click to browse or drag & drop your contract here</div>
                        <div class="small text-muted mt-1">Supported formats: <code>.pdf</code> (via PdfParser) and <code>.docx</code> (via PhpWord)</div>
                        <div id="selectedFileName" class="mt-3 small text-primary"></div>
                        <input type="file" id="contract_file" name="contract_file" accept=".pdf,.docx" class="d-none" required>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Contract Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" value="{{ old('title') }}" class="form-control" placeholder="e.g., Enterprise Cloud MSA 2026" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Counterparty Name <span class="text-danger">*</span></label>
                        <input type="text" name="counterparty_name" value="{{ old('counterparty_name') }}" class="form-control" placeholder="e.g., Acme Software Corp." required>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Contract Type <span class="text-danger">*</span></label>
                        <select name="contract_type" class="form-select" required>
                            @foreach($contractTypes as $type)
                                <option value="{{ $type }}" {{ old('contract_type') === $type ? 'selected' : '' }}>{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Effective Date</label>
                        <input type="date" name="effective_date" value="{{ old('effective_date') }}" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Expiration Date</label>
                        <input type="date" name="expiration_date" value="{{ old('expiration_date') }}" class="form-control">
                    </div>
                </div>

                <div class="alert alert-info border-0 bg-primary-subtle text-primary-emphasis small d-flex align-items-start gap-2 mb-4">
                    <i class="bi bi-cpu-fill fs-5"></i>
                    <div>
                        <strong>Automated AI Pipeline ({{ strtoupper($aiProvider) }}):</strong> Upon submission, ClauseAI will securely store the document, extract full text, segment clauses by legal category, score commercial risk (0–100), detect missing protective clauses, generate plain-language translations, and populate renewal obligations.
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('contracts.index') }}" class="btn btn-outline-secondary">Cancel</a>
                    <button type="submit" id="uploadSubmitBtn" class="btn btn-primary px-4 fw-semibold">
                        <i class="bi bi-magic me-1"></i> Upload & Run AI Analysis
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
