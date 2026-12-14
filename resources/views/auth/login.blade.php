@extends('layouts.guest')
@section('title', 'Sign In')

@section('content')
<div class="card border-0 shadow-lg rounded-4 overflow-hidden" style="max-width: 440px; width: 100%;">
    <div class="card-body p-4 p-md-5">
        <div class="text-center mb-4">
            <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary text-white mb-3" style="width:54px;height:54px;font-size:1.6rem;">
                <i class="bi bi-shield-check"></i>
            </div>
            <h2 class="h4 fw-bold mb-1">Welcome to ClauseAI</h2>
            <p class="text-muted small mb-0">Intelligent Legal Contract Analysis & Risk Assessment</p>
        </div>

        @if(session('success'))
            <div class="alert alert-success small py-2">{{ session('success') }}</div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger small py-2">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.post') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label small fw-semibold">Email Address</label>
                <input type="email" id="loginEmail" name="email" value="{{ old('email', 'admin@clauseai.test') }}" class="form-control" required autofocus>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Password</label>
                <input type="password" id="loginPassword" name="password" value="password" class="form-control" required>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember">
                    <label class="form-check-label small" for="remember">Remember me</label>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                <i class="bi bi-box-arrow-in-right me-1"></i> Sign In to Workspace
            </button>
        </form>

        <hr class="my-4">

       

        <div class="text-center mt-3 small">
            Need a workspace account? <a href="{{ route('register') }}" class="fw-semibold text-decoration-none">Create Account</a>
        </div>
    </div>
</div>

<script>
function fillDemo(email) {
    document.getElementById('loginEmail').value = email;
    document.getElementById('loginPassword').value = 'password';
}
</script>
@endsection
