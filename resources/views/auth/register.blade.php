@extends('layouts.guest')
@section('title', 'Create Account')

@section('content')
<div class="card border-0 shadow-lg rounded-4 overflow-hidden" style="max-width: 480px; width: 100%;">
    <div class="card-body p-4 p-md-5">
        <div class="text-center mb-4">
            <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white mb-2" style="width:48px;height:48px;font-size:1.4rem;">
                <i class="bi bi-shield-check"></i>
            </div>
            <h2 class="h4 fw-bold mb-1">Create ClauseAI Account</h2>
            <p class="text-muted small mb-0">Start analyzing contracts with AI risk intelligence</p>
        </div>

        @if($errors->any())
            <div class="alert alert-danger small py-2">
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('register.post') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label small fw-semibold">Full Name</label>
                <input type="text" name="name" value="{{ old('name') }}" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Work Email</label>
                <input type="email" name="email" value="{{ old('email') }}" class="form-control" required>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Organization</label>
                    <input type="text" name="organization" value="{{ old('organization') }}" class="form-control" placeholder="e.g. Acme Legal">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Workspace Role</label>
                    <select name="role" class="form-select" required>
                        <option value="legal_reviewer" {{ old('role') === 'legal_reviewer' ? 'selected' : '' }}>Legal Reviewer</option>
                        <option value="stakeholder" {{ old('role') === 'stakeholder' ? 'selected' : '' }}>Business Stakeholder</option>
                    </select>
                </div>
            </div>
            <div class="row g-2 mb-4">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Confirm Password</label>
                    <input type="password" name="password_confirmation" class="form-control" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Create Account</button>
        </form>

        <div class="text-center mt-3 small">
            Already registered? <a href="{{ route('login') }}" class="fw-semibold text-decoration-none">Sign In</a>
        </div>
    </div>
</div>
@endsection
