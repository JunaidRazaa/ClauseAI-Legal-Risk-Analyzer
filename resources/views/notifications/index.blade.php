@extends('layouts.app')

@section('title', 'Notifications')
@section('page_title', 'Notifications & Renewal Alerts')
@section('page_subtitle', 'Proactive database & email notifications dispatched by the ClauseAI scheduler')

@section('content')
<div class="clause-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 fw-bold mb-0">All Alerts</h2>
        @if(auth()->user()->unreadNotifications->count() > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-primary">Mark All as Read</button>
            </form>
        @endif
    </div>

    <div class="list-group list-group-flush">
        @forelse($notifications as $notification)
            <div class="list-group-item px-0 py-3 d-flex justify-content-between align-items-start gap-3 {{ $notification->read_at ? 'opacity-75' : '' }}">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        @if(!$notification->read_at)
                            <span class="badge bg-primary rounded-pill">New</span>
                        @endif
                        <span class="badge {{ ($notification->data['severity'] ?? '') === 'overdue' ? 'bg-danger' : 'bg-warning text-dark' }}">
                            {{ strtoupper($notification->data['severity'] ?? 'ALERT') }}
                        </span>
                        <strong class="small">{{ $notification->data['title'] ?? 'Contract Notification' }}</strong>
                    </div>
                    <div class="small text-dark">{{ $notification->data['message'] ?? '' }}</div>
                    <div class="text-muted mt-1" style="font-size: 0.76rem;">
                        {{ $notification->created_at->format('M d, Y h:i A') }} ({{ $notification->created_at->diffForHumans() }})
                    </div>
                </div>
                <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-dark text-nowrap">Open Contract</button>
                </form>
            </div>
        @empty
            <div class="text-center py-5 text-muted small">
                <i class="bi bi-bell-slash fs-2 d-block mb-2"></i>
                No notifications received yet.
            </div>
        @endforelse
    </div>

    @if($notifications->hasPages())
        <div class="mt-3">{{ $notifications->links() }}</div>
    @endif
</div>
@endsection
