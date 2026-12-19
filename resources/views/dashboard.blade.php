<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#090d14">
    <title>StatusDeck — Service health</title>
    <style>
        :root {
            color-scheme: dark;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #090d14;
            color: #e6edf3;
            font-synthesis: none;
            text-rendering: optimizeLegibility;
            --surface: #111720;
            --surface-raised: #151d28;
            --border: #25303d;
            --muted: #8b98a8;
            --green: #39d98a;
            --red: #ff6577;
            --amber: #f4bd50;
            --accent: #82aaff;
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-width: 320px; background: radial-gradient(ellipse at 50% -30%, #172334 0, transparent 55%), #090d14; }
        button, input { font: inherit; }
        button { cursor: pointer; }
        .shell { max-width: 1280px; margin: 0 auto; padding: 34px 28px 60px; }
        .topbar { display: flex; align-items: center; justify-content: space-between; gap: 20px; margin-bottom: 30px; }
        .brand { display: flex; align-items: center; gap: 13px; }
        .brand-mark { display: grid; width: 40px; height: 40px; place-items: center; border: 1px solid #2c5e50; border-radius: 12px; background: linear-gradient(145deg, #17382f, #12251f); color: var(--green); }
        .brand-mark svg { width: 23px; height: 23px; }
        .brand-name { margin: 0; font-size: 19px; font-weight: 720; letter-spacing: -.03em; }
        .brand-subtitle { margin: 3px 0 0; color: var(--muted); font-size: 12px; }
        .top-actions { display: flex; gap: 10px; align-items: center; }
        .button { display: inline-flex; min-height: 40px; align-items: center; justify-content: center; gap: 8px; padding: 0 14px; border: 1px solid var(--border); border-radius: 9px; background: var(--surface-raised); color: #e6edf3; font-size: 13px; font-weight: 650; transition: background .16s, border-color .16s, transform .16s; }
        .button:hover { border-color: #405166; background: #1b2633; }
        .button:active { transform: translateY(1px); }
        .button.primary { border-color: #35775c; background: #143b2b; color: #8bf0bb; }
        .button.primary:hover { background: #1b4c37; }
        .button svg { width: 15px; height: 15px; }
        .overview { display: grid; grid-template-columns: minmax(0, 1fr) repeat(4, minmax(115px, 160px)); align-items: center; gap: 18px; padding: 21px 23px; border: 1px solid var(--border); border-radius: 15px; background: linear-gradient(110deg, #141d28, #101720); box-shadow: 0 18px 60px #0002; }
        .overall { display: flex; align-items: center; gap: 14px; }
        .overall-icon { display: grid; flex: 0 0 43px; width: 43px; height: 43px; place-items: center; border-radius: 13px; background: #163327; color: var(--green); }
        .overall-icon.pending { background: #202a38; color: #aab8c8; }
        .overall-icon.degraded { background: #382e19; color: var(--amber); }
        .overall-icon.outage { background: #3b2027; color: var(--red); }
        .overall-icon svg { width: 21px; height: 21px; }
        .overall-label { margin: 0; font-size: 16px; font-weight: 700; letter-spacing: -.015em; }
        .overall-note { margin: 4px 0 0; color: var(--muted); font-size: 12px; }
        .metric { padding-left: 17px; border-left: 1px solid var(--border); }
        .metric-label { margin: 0 0 7px; color: var(--muted); font-size: 11px; font-weight: 650; letter-spacing: .06em; text-transform: uppercase; }
        .metric-value { margin: 0; font-size: 20px; font-weight: 720; letter-spacing: -.04em; font-variant-numeric: tabular-nums; }
        .metric-unit { margin-left: 3px; color: var(--muted); font-size: 12px; font-weight: 500; letter-spacing: 0; }
        .section-heading { display: flex; align-items: end; justify-content: space-between; gap: 12px; margin: 34px 0 15px; }
        .section-heading h2 { margin: 0; font-size: 17px; letter-spacing: -.02em; }
        .section-heading p { margin: 5px 0 0; color: var(--muted); font-size: 12px; }
        .text-link { color: #9ab8e8; text-decoration: none; font-size: 12px; }
        .text-link:hover { color: #c6d9fc; }
        .monitor-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 13px; }
        .monitor-card { min-width: 0; padding: 18px 19px 16px; border: 1px solid var(--border); border-radius: 13px; background: linear-gradient(140deg, #121a24, #10161f); transition: border-color .18s, transform .18s; }
        .monitor-card:hover { border-color: #354354; transform: translateY(-1px); }
        .card-top { display: flex; justify-content: space-between; gap: 14px; }
        .monitor-title-line { display: flex; min-width: 0; align-items: center; gap: 10px; }
        .status-dot { flex: 0 0 9px; width: 9px; height: 9px; border-radius: 50%; background: #7b8795; box-shadow: 0 0 0 4px #7b879522; }
        .status-dot.up { background: var(--green); box-shadow: 0 0 0 4px #39d98a22; }
        .status-dot.down { background: var(--red); box-shadow: 0 0 0 4px #ff657722; }
        .monitor-name { overflow: hidden; margin: 0; font-size: 15px; font-weight: 690; text-overflow: ellipsis; white-space: nowrap; }
        .monitor-url { overflow: hidden; margin: 6px 0 0 19px; color: #8c9aaa; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11px; text-overflow: ellipsis; white-space: nowrap; }
        .state-label { flex: 0 0 auto; padding: 4px 8px; border: 1px solid #303b48; border-radius: 999px; color: #afbbc9; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
        .state-label.up { border-color: #285d46; background: #153327; color: #73dfa6; }
        .state-label.down { border-color: #71323b; background: #351c23; color: #ff8995; }
        .monitor-stats { display: flex; align-items: center; gap: 22px; margin: 20px 0 13px; }
        .monitor-stat-label { display: block; margin-bottom: 4px; color: var(--muted); font-size: 10px; font-weight: 650; letter-spacing: .06em; text-transform: uppercase; }
        .monitor-stat-value { color: #dce5ef; font-size: 13px; font-weight: 650; font-variant-numeric: tabular-nums; }
        .monitor-stat-value.ok { color: #8ce2b1; }
        .sparkline { display: flex; height: 32px; align-items: end; gap: 3px; }
        .spark-bar { flex: 1; min-width: 2px; max-width: 9px; border-radius: 2px 2px 1px 1px; background: #737f8c; opacity: .8; }
        .spark-bar.up { background: #34bd7b; }
        .spark-bar.down { background: #ed5a6c; }
        .spark-empty { align-self: center; color: #667383; font-size: 11px; }
        .card-bottom { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 13px; padding-top: 12px; border-top: 1px solid #202a36; }
        .last-checked { color: #788697; font-size: 10px; }
        .card-actions { display: flex; gap: 5px; }
        .icon-button { display: inline-grid; width: 29px; height: 29px; place-items: center; border: 1px solid transparent; border-radius: 7px; background: transparent; color: #8391a1; }
        .icon-button:hover { border-color: var(--border); background: #1a2430; color: #d9e3ed; }
        .icon-button.danger:hover { color: #ff8290; }
        .icon-button svg { width: 14px; height: 14px; }
        .lower-grid { display: grid; grid-template-columns: 1fr 1.15fr; gap: 15px; margin-top: 30px; }
        .panel { min-width: 0; padding: 19px; border: 1px solid var(--border); border-radius: 13px; background: #111720; }
        .panel-heading { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; }
        .panel-heading h2 { margin: 0; font-size: 14px; font-weight: 700; }
        .panel-count { padding: 3px 7px; border: 1px solid #303b48; border-radius: 7px; color: #9aa8b7; font-size: 10px; }
        .timeline { display: grid; gap: 0; }
        .incident { position: relative; display: grid; grid-template-columns: 17px 1fr; gap: 11px; padding: 0 0 17px; }
        .incident:last-child { padding-bottom: 0; }
        .incident-rail { position: relative; display: flex; justify-content: center; }
        .incident-rail::after { position: absolute; top: 10px; bottom: -3px; width: 1px; background: #2a3542; content: ""; }
        .incident:last-child .incident-rail::after { display: none; }
        .incident-marker { z-index: 1; width: 9px; height: 9px; margin-top: 3px; border: 2px solid #121720; border-radius: 50%; background: var(--red); box-shadow: 0 0 0 1px #74353e; }
        .incident-marker.resolved { background: var(--green); box-shadow: 0 0 0 1px #2c684b; }
        .incident-title { margin: 0; font-size: 12px; font-weight: 650; }
        .incident-detail { margin: 4px 0 0; color: #8c99a8; font-size: 11px; line-height: 1.5; }
        .incident-time { margin-top: 5px; color: #657384; font-size: 10px; }
        .empty-state { padding: 27px 12px; color: #8391a1; text-align: center; font-size: 12px; }
        .check-table-wrap { overflow-x: auto; }
        .check-table { width: 100%; border-collapse: collapse; text-align: left; }
        .check-table th { padding: 0 8px 10px; color: #7f8c9b; font-size: 9px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; }
        .check-table td { padding: 10px 8px; border-top: 1px solid #222c38; color: #bdc8d4; font-size: 11px; white-space: nowrap; }
        .check-result { display: inline-flex; align-items: center; gap: 6px; }
        .tiny-dot { width: 6px; height: 6px; border-radius: 50%; background: var(--green); }
        .tiny-dot.down { background: var(--red); }
        .check-error { max-width: 180px; overflow: hidden; color: #ff929c; text-overflow: ellipsis; }
        .drawer[hidden] { display: none; }
        .drawer { position: fixed; z-index: 10; inset: 0; }
        .drawer-backdrop { position: absolute; inset: 0; background: #03060acc; backdrop-filter: blur(3px); }
        .drawer-panel { position: absolute; top: 0; right: 0; display: flex; width: min(440px, 100%); height: 100%; flex-direction: column; border-left: 1px solid #293543; background: #101720; box-shadow: -20px 0 70px #0007; animation: enter .2s ease-out; }
        @keyframes enter { from { transform: translateX(25px); opacity: .6; } to { transform: translateX(0); opacity: 1; } }
        .drawer-header { display: flex; align-items: start; justify-content: space-between; padding: 24px; border-bottom: 1px solid var(--border); }
        .drawer-header h2 { margin: 0; font-size: 17px; }
        .drawer-header p { margin: 5px 0 0; color: var(--muted); font-size: 11px; }
        .drawer-body { display: grid; gap: 16px; overflow-y: auto; padding: 22px 24px; }
        .field { display: grid; gap: 7px; }
        .field label { color: #c5d0dc; font-size: 11px; font-weight: 650; }
        .field input { width: 100%; height: 41px; padding: 0 11px; border: 1px solid #303d4b; border-radius: 8px; outline: none; background: #0c121a; color: #e7edf4; font-size: 13px; }
        .field input:focus { border-color: #7097d5; box-shadow: 0 0 0 3px #668fc326; }
        .field-hint { color: #768495; font-size: 10px; }
        .field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .form-error { display: none; padding: 10px; border: 1px solid #66333b; border-radius: 8px; background: #321b21; color: #ff9aa4; font-size: 11px; line-height: 1.45; }
        .drawer-footer { display: flex; justify-content: end; gap: 9px; margin-top: auto; padding: 17px 24px; border-top: 1px solid var(--border); }
        .notice { position: fixed; z-index: 20; right: 20px; bottom: 20px; max-width: min(380px, calc(100vw - 40px)); padding: 12px 16px; border: 1px solid #334455; border-radius: 10px; background: #17212c; box-shadow: 0 12px 35px #0007; color: #e8eef5; font-size: 12px; opacity: 0; pointer-events: none; transform: translateY(8px); transition: .2s; }
        .notice.visible { opacity: 1; transform: translateY(0); }
        .footer { margin-top: 32px; color: #697787; text-align: center; font-size: 10px; }
        .footer a { color: #8998a9; text-decoration: none; }
        @media (max-width: 950px) {
            .overview { grid-template-columns: 1fr repeat(2, minmax(110px, 1fr)); }
            .overall { grid-column: 1 / -1; }
            .metric:nth-child(2) { border-left: 0; padding-left: 0; }
            .lower-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 650px) {
            .shell { padding: 23px 15px 40px; }
            .topbar { align-items: flex-start; }
            .brand-subtitle { display: none; }
            .top-actions { gap: 7px; }
            .button { min-height: 37px; padding: 0 10px; font-size: 11px; }
            .button .button-label { display: none; }
            .overview { grid-template-columns: 1fr 1fr; gap: 17px 10px; padding: 17px; }
            .metric { padding-left: 12px; }
            .metric:nth-child(2), .metric:nth-child(4) { border-left: 0; padding-left: 0; }
            .metric-value { font-size: 18px; }
            .monitor-grid { grid-template-columns: 1fr; }
            .monitor-card { padding: 16px; }
            .section-heading { margin-top: 27px; }
            .check-table td, .check-table th { padding-left: 5px; padding-right: 5px; }
        }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { scroll-behavior: auto !important; animation-duration: .01ms !important; transition-duration: .01ms !important; } }
    </style>
</head>
<body>
    <main class="shell">
        <header class="topbar">
            <div class="brand">
                <div class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><path d="M3 12h4l2.2-6 4.1 12 2.2-6H21" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </div>
                <div>
                    <p class="brand-name">StatusDeck</p>
                    <p class="brand-subtitle">A clear view of your services</p>
                </div>
            </div>
            <div class="top-actions">
                <button class="button" id="run-check" type="button" title="Check all monitored endpoints now">
                    <svg viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M13.2 7.3A5.3 5.3 0 0 0 4.1 3.8L2.7 5.2M2.8 2.8v2.6h2.6m-2.6 3.3a5.3 5.3 0 0 0 9.1 3.5l1.4-1.4m-.1 2.4v-2.6h-2.6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <span class="button-label">Run checks now</span>
                </button>
                <button class="button primary" id="add-monitor" type="button">
                    <svg viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M8 3v10M3 8h10" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                    Add monitor
                </button>
            </div>
        </header>

        <section class="overview" aria-label="System summary">
            <div class="overall">
                <div class="overall-icon {{ $summary['state'] }}" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><path d="m5 12.5 4.2 4.2L19 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </div>
                <div>
                    <h1 class="overall-label">{{ $summary['label'] }}</h1>
                    <p class="overall-note">
                        @if($summary['total_monitors'] === 0)
                            Add a monitor to start checking.
                        @elseif($summary['state'] === 'pending')
                            First checks are still in progress.
                        @else
                            {{ $summary['up_monitors'] }} of {{ $summary['total_monitors'] }} monitors currently up
                        @endif
                    </p>
                </div>
            </div>
            <div class="metric">
                <p class="metric-label">Monitors</p>
                <p class="metric-value">{{ $summary['total_monitors'] }}</p>
            </div>
            <div class="metric">
                <p class="metric-label">Avg response</p>
                <p class="metric-value">{{ $summary['average_response_time_ms'] ?? '—' }}<span class="metric-unit">{{ $summary['average_response_time_ms'] === null ? '' : 'ms' }}</span></p>
            </div>
            <div class="metric">
                <p class="metric-label">Uptime · 24h</p>
                <p class="metric-value">{{ number_format($summary['uptime_24h'], 2) }}<span class="metric-unit">%</span></p>
            </div>
            <div class="metric">
                <p class="metric-label">Last refreshed</p>
                <p class="metric-value" style="font-size:14px">{{ now()->format('H:i') }}<span class="metric-unit">UTC</span></p>
            </div>
        </section>

        <div class="section-heading">
            <div>
                <h2>Monitors</h2>
                <p>Current health and recent check history</p>
            </div>
            <a class="text-link" href="{{ route('status') }}">View status API ↗</a>
        </div>

        <section class="monitor-grid" aria-label="Monitors">
            @forelse($summary['monitors'] as $monitor)
                <article class="monitor-card">
                    <div class="card-top">
                        <div style="min-width:0">
                            <div class="monitor-title-line">
                                <span class="status-dot {{ $monitor->current_status }}" aria-hidden="true"></span>
                                <h3 class="monitor-name">{{ $monitor->name }}</h3>
                            </div>
                            <p class="monitor-url" title="{{ $monitor->url }}">{{ $monitor->url }}</p>
                        </div>
                        <span class="state-label {{ $monitor->current_status }}">
                            {{ $monitor->current_status === 'up' ? 'Operational' : ($monitor->current_status === 'down' ? 'Down' : 'Pending') }}
                        </span>
                    </div>
                    <div class="monitor-stats">
                        <div>
                            <span class="monitor-stat-label">HTTP status</span>
                            <span class="monitor-stat-value {{ $monitor->current_status === 'up' ? 'ok' : '' }}">{{ $monitor->last_status_code ?? '—' }}</span>
                        </div>
                        <div>
                            <span class="monitor-stat-label">Latency</span>
                            <span class="monitor-stat-value">{{ $monitor->last_latency_ms === null ? '—' : $monitor->last_latency_ms.' ms' }}</span>
                        </div>
                        <div>
                            <span class="monitor-stat-label">Uptime · 24h</span>
                            <span class="monitor-stat-value">{{ number_format($monitor->uptime_24h, 2) }}%</span>
                        </div>
                        <div>
                            <span class="monitor-stat-label">Interval</span>
                            <span class="monitor-stat-value">{{ $monitor->check_interval }}s</span>
                        </div>
                    </div>
                    <div class="sparkline" role="img" aria-label="Recent check history for {{ $monitor->name }}">
                        @forelse($monitor->checks->reverse() as $check)
                            @php($height = $check->is_up ? max(9, min(32, (int) round(($check->latency_ms ?? 100) / 12))) : 9)
                            <span class="spark-bar {{ $check->is_up ? 'up' : 'down' }}" style="height: {{ $height }}px" title="{{ $check->checked_at->format('M j, H:i:s') }} · {{ $check->status_code ?? $check->error }}"></span>
                        @empty
                            <span class="spark-empty">No checks yet — run your first check</span>
                        @endforelse
                    </div>
                    <div class="card-bottom">
                        <span class="last-checked">
                            {{ $monitor->last_checked_at ? 'Checked '.$monitor->last_checked_at->diffForHumans() : 'Awaiting first check' }}
                        </span>
                        <div class="card-actions">
                            <a class="icon-button" href="{{ route('badge', $monitor) }}" target="_blank" rel="noopener" title="Open SVG status badge" aria-label="Open SVG status badge">
                                <svg viewBox="0 0 16 16" fill="none"><path d="M6.5 3.5h-2A2.5 2.5 0 0 0 2 6v5.5A2.5 2.5 0 0 0 4.5 14h5a2.5 2.5 0 0 0 2.5-2.5v-2M9.5 2H14v4.5M14 2 7 9" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </a>
                            <button class="icon-button edit-monitor" type="button" data-id="{{ $monitor->id }}" data-name="{{ $monitor->name }}" data-url="{{ $monitor->url }}" data-interval="{{ $monitor->check_interval }}" data-timeout="{{ $monitor->timeout }}" data-expected="{{ $monitor->expected_status }}" title="Edit monitor" aria-label="Edit {{ $monitor->name }}">
                                <svg viewBox="0 0 16 16" fill="none"><path d="m10.9 2.3 2.8 2.8M2.5 13.5l2.9-.6 7.8-7.8a1.4 1.4 0 0 0-2-2l-7.8 7.8-.9 2.6Z" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                            <button class="icon-button danger delete-monitor" type="button" data-id="{{ $monitor->id }}" data-name="{{ $monitor->name }}" title="Delete monitor" aria-label="Delete {{ $monitor->name }}">
                                <svg viewBox="0 0 16 16" fill="none"><path d="M3 4.5h10m-8.8 0 .6 9h6.4l.6-9M6 4.5V3h4v1.5m-3 2.2v4.5m2-4.5v4.5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                        </div>
                    </div>
                </article>
            @empty
                <div class="panel empty-state" style="grid-column:1/-1">
                    No monitors yet. Add an endpoint to start building your status page.
                </div>
            @endforelse
        </section>

        <section class="lower-grid">
            <div class="panel">
                <div class="panel-heading">
                    <h2>Incident timeline</h2>
                    <span class="panel-count">{{ $incidents->count() }} recent</span>
                </div>
                @forelse($incidents as $incident)
                    @if($loop->first)<div class="timeline">@endif
                    <article class="incident">
                        <div class="incident-rail">
                            <span class="incident-marker {{ $incident->resolved_at ? 'resolved' : '' }}"></span>
                        </div>
                        <div>
                            <h3 class="incident-title">{{ $incident->monitor?->name ?? 'Removed monitor' }} · {{ $incident->resolved_at ? 'Resolved' : 'Investigating' }}</h3>
                            <p class="incident-detail">
                                {{ $incident->error ?: 'HTTP '.($incident->status_code ?? 'request failed') }}
                                @if($incident->resolved_at)
                                    · Duration {{ intdiv($incident->durationSeconds(), 3600) }}h {{ intdiv($incident->durationSeconds() % 3600, 60) }}m
                                @endif
                            </p>
                            <p class="incident-time">{{ $incident->started_at->format('M j, Y · H:i') }} UTC</p>
                        </div>
                    </article>
                    @if($loop->last)</div>@endif
                @empty
                    <div class="empty-state">No incidents recorded. All monitored services are looking good.</div>
                @endforelse
            </div>

            <div class="panel">
                <div class="panel-heading">
                    <h2>Recent checks</h2>
                    <span class="panel-count">Last {{ $recentChecks->count() }}</span>
                </div>
                @if($recentChecks->isNotEmpty())
                    <div class="check-table-wrap">
                        <table class="check-table">
                            <thead><tr><th>Service</th><th>Result</th><th>Latency</th><th>Time</th></tr></thead>
                            <tbody>
                                @foreach($recentChecks as $check)
                                    <tr>
                                        <td>{{ $check->monitor?->name ?? 'Removed monitor' }}</td>
                                        <td><span class="check-result"><span class="tiny-dot {{ $check->is_up ? '' : 'down' }}"></span>{{ $check->status_code ? 'HTTP '.$check->status_code : 'Error' }}</span></td>
                                        <td>{{ $check->latency_ms === null ? '—' : $check->latency_ms.' ms' }}</td>
                                        <td title="{{ $check->checked_at->format('M j, Y H:i:s') }} UTC">{{ $check->checked_at->diffForHumans() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="empty-state">Your check history will appear here after the first run.</div>
                @endif
            </div>
        </section>

        <footer class="footer">StatusDeck · Open source service health monitoring · <a href="{{ route('status') }}">JSON status API</a></footer>
    </main>

    <div class="drawer" id="monitor-drawer" hidden>
        <div class="drawer-backdrop" data-close-drawer></div>
        <aside class="drawer-panel" role="dialog" aria-modal="true" aria-labelledby="drawer-title">
            <form id="monitor-form">
                <header class="drawer-header">
                    <div>
                        <h2 id="drawer-title">Add monitor</h2>
                        <p>Track an HTTP or HTTPS endpoint.</p>
                    </div>
                    <button class="icon-button" type="button" data-close-drawer aria-label="Close drawer">
                        <svg viewBox="0 0 16 16" fill="none"><path d="m4 4 8 8m0-8-8 8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
                    </button>
                </header>
                <div class="drawer-body">
                    <div class="form-error" id="form-error" role="alert"></div>
                    <div class="field">
                        <label for="monitor-name">Monitor name</label>
                        <input id="monitor-name" name="name" maxlength="120" placeholder="Marketing website" required>
                    </div>
                    <div class="field">
                        <label for="monitor-url">Endpoint URL</label>
                        <input id="monitor-url" name="url" type="url" placeholder="https://example.com/health" required>
                        <span class="field-hint">Only HTTP and HTTPS endpoints on the public internet are checked.</span>
                    </div>
                    <div class="field-row">
                        <div class="field">
                            <label for="monitor-interval">Check interval · seconds</label>
                            <input id="monitor-interval" name="check_interval" type="number" min="10" max="3600" value="60" required>
                        </div>
                        <div class="field">
                            <label for="monitor-timeout">Timeout · seconds</label>
                            <input id="monitor-timeout" name="timeout" type="number" min="1" max="30" value="5" required>
                        </div>
                    </div>
                    <div class="field">
                        <label for="monitor-expected">Expected HTTP status code</label>
                        <input id="monitor-expected" name="expected_status" type="number" min="100" max="599" value="200" required>
                    </div>
                </div>
                <footer class="drawer-footer">
                    <button class="button" type="button" data-close-drawer>Cancel</button>
                    <button class="button primary" id="save-monitor" type="submit">Save monitor</button>
                </footer>
            </form>
        </aside>
    </div>
    <div class="notice" id="notice" role="status" aria-live="polite"></div>

    <script>
        (() => {
            const drawer = document.getElementById('monitor-drawer');
            const form = document.getElementById('monitor-form');
            const errorBox = document.getElementById('form-error');
            const notice = document.getElementById('notice');
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            let editingId = null;
            let noticeTimer;

            const showNotice = (message) => {
                notice.textContent = message;
                notice.classList.add('visible');
                clearTimeout(noticeTimer);
                noticeTimer = setTimeout(() => notice.classList.remove('visible'), 3200);
            };
            const closeDrawer = () => { drawer.hidden = true; };
            const openDrawer = (monitor = null) => {
                editingId = monitor?.id ?? null;
                form.reset();
                errorBox.style.display = 'none';
                document.getElementById('drawer-title').textContent = editingId ? 'Edit monitor' : 'Add monitor';
                document.getElementById('monitor-name').value = monitor?.name ?? '';
                document.getElementById('monitor-url').value = monitor?.url ?? '';
                document.getElementById('monitor-interval').value = monitor?.interval ?? 60;
                document.getElementById('monitor-timeout').value = monitor?.timeout ?? 5;
                document.getElementById('monitor-expected').value = monitor?.expected ?? 200;
                drawer.hidden = false;
                document.getElementById('monitor-name').focus();
            };

            document.getElementById('add-monitor').addEventListener('click', () => openDrawer());
            document.querySelectorAll('[data-close-drawer]').forEach((element) => element.addEventListener('click', closeDrawer));
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !drawer.hidden) closeDrawer();
            });

            document.querySelectorAll('.edit-monitor').forEach((button) => {
                button.addEventListener('click', () => openDrawer({
                    id: button.dataset.id,
                    name: button.dataset.name,
                    url: button.dataset.url,
                    interval: button.dataset.interval,
                    timeout: button.dataset.timeout,
                    expected: button.dataset.expected,
                }));
            });

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const saveButton = document.getElementById('save-monitor');
                saveButton.disabled = true;
                saveButton.textContent = 'Saving…';
                errorBox.style.display = 'none';
                const payload = Object.fromEntries(new FormData(form).entries());
                try {
                    const response = await fetch(editingId ? `/monitors/${editingId}` : '/monitors', {
                        method: editingId ? 'PATCH' : 'POST',
                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify(payload),
                    });
                    const result = await response.json();
                    if (!response.ok) {
                        const errors = result.errors ? Object.values(result.errors).flat().join(' ') : (result.message || 'Unable to save monitor.');
                        throw new Error(errors);
                    }
                    closeDrawer();
                    showNotice(editingId ? 'Monitor updated.' : 'Monitor added.');
                    window.location.reload();
                } catch (error) {
                    errorBox.textContent = error.message;
                    errorBox.style.display = 'block';
                } finally {
                    saveButton.disabled = false;
                    saveButton.textContent = 'Save monitor';
                }
            });

            document.querySelectorAll('.delete-monitor').forEach((button) => {
                button.addEventListener('click', async () => {
                    if (!window.confirm(`Delete "${button.dataset.name}" and its history?`)) return;
                    button.disabled = true;
                    try {
                        const response = await fetch(`/monitors/${button.dataset.id}`, {
                            method: 'DELETE',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        });
                        if (!response.ok) throw new Error('Unable to delete monitor.');
                        window.location.reload();
                    } catch (error) {
                        button.disabled = false;
                        showNotice(error.message);
                    }
                });
            });

            document.getElementById('run-check').addEventListener('click', async (event) => {
                const button = event.currentTarget;
                button.disabled = true;
                const label = button.querySelector('.button-label');
                if (label) label.textContent = 'Checking…';
                try {
                    const response = await fetch('/monitors/check', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    });
                    if (!response.ok) throw new Error('Could not complete the monitor checks.');
                    window.location.reload();
                } catch (error) {
                    button.disabled = false;
                    if (label) label.textContent = 'Run checks now';
                    showNotice(error.message);
                }
            });

            setInterval(() => {
                if (drawer.hidden) window.location.reload();
            }, 30000);
        })();
    </script>
</body>
</html>
