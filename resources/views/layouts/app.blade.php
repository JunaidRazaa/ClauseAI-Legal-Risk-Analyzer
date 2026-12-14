<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — ClauseAI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/clauseai.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body>
    {{-- Deep Navy Sidebar --}}
    <aside id="clauseSidebar" class="clause-sidebar no-print">
        <a href="{{ route('dashboard') }}" class="brand">
            <div class="brand-icon"><i class="bi bi-shield-check"></i></div>
            <div>
                <div class="fw-bold fs-5 lh-1">ClauseAI</div>
                <small class="text-secondary" style="font-size: 0.72rem;">Legal Risk Intelligence</small>
            </div>
        </a>

        <div class="flex-grow-1 overflow-auto py-2">
            <div class="nav-section-label">Workspace</div>
            <nav class="nav flex-column">
                <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                    <i class="bi bi-grid-1x2-fill"></i> Executive Dashboard
                </a>
                <a href="{{ route('contracts.index') }}" class="nav-link {{ request()->routeIs('contracts.index', 'contracts.show', 'contracts.report') ? 'active' : '' }}">
                    <i class="bi bi-file-earmark-text-fill"></i> Contract Repository
                </a>
                <a href="{{ route('contracts.create') }}" class="nav-link {{ request()->routeIs('contracts.create') ? 'active' : '' }}">
                    <i class="bi bi-cloud-arrow-up-fill"></i> Analyze New Contract
                </a>
            </nav>

            <div class="nav-section-label">Governance & Alerts</div>
            <nav class="nav flex-column">
                <a href="{{ route('obligations.index') }}" class="nav-link {{ request()->routeIs('obligations.*') ? 'active' : '' }}">
                    <i class="bi bi-calendar2-check-fill"></i> Obligations & Renewals
                </a>
                <a href="{{ route('audit.index') }}" class="nav-link {{ request()->routeIs('audit.*') ? 'active' : '' }}">
                    <i class="bi bi-journal-check"></i> Immutable Audit Trail
                </a>
                <a href="{{ route('notifications.index') }}" class="nav-link {{ request()->routeIs('notifications.*') ? 'active' : '' }}">
                    <i class="bi bi-bell-fill"></i> Notifications
                    @php $unreadCount = auth()->user()->unreadNotifications->count(); @endphp
                    @if($unreadCount > 0)
                        <span class="badge bg-danger rounded-pill ms-auto">{{ $unreadCount }}</span>
                    @endif
                </a>
            </nav>
        </div>

        <div class="p-3 border-top border-secondary border-opacity-25">
            <div class="d-flex align-items-center gap-2 mb-2">
                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width:36px;height:36px;">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div class="overflow-hidden">
                    <div class="text-white small fw-semibold text-truncate">{{ auth()->user()->name }}</div>
                    <div class="text-secondary text-truncate" style="font-size: 0.72rem;">{{ auth()->user()->roleBadgeLabel() }}</div>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-light w-100 opacity-75">
                    <i class="bi bi-box-arrow-right me-1"></i> Sign Out
                </button>
            </form>
        </div>
    </aside>

    {{-- Main Content Shell --}}
    <div class="clause-main">
        <header class="clause-topbar d-flex align-items-center justify-content-between no-print">
            <div class="d-flex align-items-center gap-3">
                <button id="sidebarToggle" class="btn btn-sm btn-outline-secondary d-lg-none" type="button">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h1 class="h5 mb-0 fw-bold text-dark">@yield('page_title', 'Dashboard')</h1>
                    @hasSection('page_subtitle')
                        <div class="small text-muted">@yield('page_subtitle')</div>
                    @endif
                </div>
            </div>

            <div class="d-flex align-items-center gap-3">
                <span class="badge bg-light text-dark border d-none d-md-inline-flex align-items-center gap-1 py-2 px-3">
                    <i class="bi bi-cpu text-primary"></i>
                    AI Engine: <strong>{{ strtoupper(config('clauseai.ai_provider')) }}</strong>
                </span>

                {{-- Notification Bell Dropdown --}}
                <div class="dropdown">
                    <button class="btn btn-light position-relative border rounded-circle" style="width:40px;height:40px;" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-bell"></i>
                        @if($unreadCount > 0)
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:0.65rem;">
                                {{ $unreadCount }}
                            </span>
                        @endif
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-lg border-0 p-0" style="width: 340px;">
                        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom bg-light">
                            <span class="fw-semibold small">Proactive Renewal Alerts</span>
                            @if($unreadCount > 0)
                                <form method="POST" action="{{ route('notifications.read-all') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none">Mark all read</button>
                                </form>
                            @endif
                        </div>
                        <div style="max-height: 300px; overflow-y: auto;">
                            @forelse(auth()->user()->unreadNotifications->take(6) as $notification)
                                <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item text-wrap py-2 px-3 border-bottom">
                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                            <span class="small fw-semibold text-dark">{{ $notification->data['title'] ?? 'Contract Alert' }}</span>
                                            <span class="badge {{ ($notification->data['severity'] ?? '') === 'overdue' ? 'bg-danger' : 'bg-warning text-dark' }}" style="font-size:0.65rem;">
                                                {{ strtoupper($notification->data['severity'] ?? 'ALERT') }}
                                            </span>
                                        </div>
                                        <div class="small text-muted mt-1">{{ $notification->data['message'] ?? '' }}</div>
                                        <div class="text-secondary mt-1" style="font-size:0.7rem;">{{ $notification->created_at->diffForHumans() }}</div>
                                    </button>
                                </form>
                            @empty
                                <div class="p-4 text-center text-muted small">
                                    <i class="bi bi-check-circle text-success fs-4 d-block mb-1"></i>
                                    All caught up! No unread alerts.
                                </div>
                            @endforelse
                        </div>
                        <div class="p-2 text-center border-top bg-light">
                            <a href="{{ route('notifications.index') }}" class="small text-decoration-none fw-semibold">View All Notifications</a>
                        </div>
                    </div>
                </div>

                <a href="{{ route('contracts.create') }}" class="btn btn-primary btn-sm px-3 d-none d-sm-inline-flex align-items-center gap-1">
                    <i class="bi bi-plus-lg"></i> Upload Contract
                </a>
            </div>
        </header>

        <main class="p-3 p-md-4 flex-grow-1">
            @foreach(['success' => 'success', 'error' => 'danger', 'warning' => 'warning'] as $key => $alertType)
                @if(session($key))
                    <div class="alert alert-{{ $alertType }} alert-dismissible fade show shadow-sm border-0 no-print" role="alert">
                        <i class="bi bi-{{ $key === 'success' ? 'check-circle-fill' : ($key === 'warning' ? 'exclamation-triangle-fill' : 'x-circle-fill') }} me-2"></i>
                        {{ session($key) }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif
            @endforeach

            @yield('content')
        </main>

        <footer class="px-4 py-3 text-muted small border-top bg-white d-flex justify-content-between no-print">
            <span><strong>ClauseAI</strong> — Intelligent Legal Contract Analysis & Risk Assessment System</span>
            <span>Laravel 11 &bull; AI Legal-Tech FYP</span>
        </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <script src="{{ asset('js/clauseai.js') }}"></script>
    @stack('scripts')
</body>
</html>
