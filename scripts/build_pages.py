#!/usr/bin/env python3
"""Build a static StatusDeck site and check its configured public endpoints."""

from __future__ import annotations

import argparse
from concurrent.futures import ThreadPoolExecutor, as_completed
from datetime import datetime, timedelta, timezone
from html import escape
import ipaddress
import json
from pathlib import Path
import re
import socket
import time
from urllib.error import HTTPError, URLError
from urllib.parse import urljoin, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener

IDENTIFIER = re.compile(r"^[a-z0-9][a-z0-9-]{0,39}$")
MAX_REDIRECTS = 5


class PublicRedirectHandler(HTTPRedirectHandler):
    max_redirections = MAX_REDIRECTS
    max_repeats = MAX_REDIRECTS

    def redirect_request(self, request, response, code, message, headers, new_url):
        destination = urljoin(request.full_url, new_url)
        validate_public_url(destination)
        return super().redirect_request(request, response, code, message, headers, destination)


def validate_public_url(url: str, resolve_host: bool = True) -> None:
    parts = urlsplit(url)
    if parts.scheme not in {"http", "https"} or not parts.hostname:
        raise ValueError("Only valid HTTP and HTTPS URLs can be checked.")
    if parts.username is not None or parts.password is not None:
        raise ValueError("URLs containing credentials cannot be checked.")
    if parts.port is not None and parts.port not in {80, 443}:
        raise ValueError("Custom ports are not supported.")

    host = parts.hostname.lower().rstrip(".")
    if host == "localhost" or host.endswith((".localhost", ".local")):
        raise ValueError("Private and local network hosts cannot be checked.")

    try:
        addresses = {ipaddress.ip_address(host)}
    except ValueError:
        if not resolve_host:
            return
        addresses = {
            ipaddress.ip_address(record[4][0])
            for record in socket.getaddrinfo(
                host,
                parts.port or (443 if parts.scheme == "https" else 80),
                type=socket.SOCK_STREAM,
            )
        }

    if not addresses or any(not address.is_global for address in addresses):
        raise ValueError("Private and reserved network addresses cannot be checked.")


def _request_status(url: str, method: str, timeout: int) -> tuple[int | None, str | None]:
    try:
        validate_public_url(url)
        request = Request(url, method=method, headers={"User-Agent": "StatusDeck/1.0"})
        with build_opener(PublicRedirectHandler()).open(request, timeout=timeout) as response:
            return response.status, None
    except HTTPError as error:
        try:
            return error.code, f"HTTP {error.code}"
        finally:
            error.close()
    except (OSError, URLError, ValueError) as error:
        reason = getattr(error, "reason", error)
        return None, str(reason)


def check_endpoint(monitor: dict) -> dict:
    started = time.monotonic()
    status_code, error = _request_status(monitor["url"], "HEAD", monitor["timeout"])
    if status_code in {403, 405}:
        status_code, error = _request_status(monitor["url"], "GET", monitor["timeout"])

    is_up = status_code == monitor["expected_status"] and error is None
    if status_code is not None and not is_up:
        error = f"Expected HTTP {monitor['expected_status']}; received HTTP {status_code}."

    return {
        "status": "up" if is_up else "down",
        "is_up": is_up,
        "status_code": status_code,
        "latency_ms": round((time.monotonic() - started) * 1000),
        "error": error,
    }


def load_monitors(path: Path) -> list[dict]:
    monitors = json.loads(path.read_text(encoding="utf-8"))
    if not isinstance(monitors, list):
        raise ValueError("Monitor configuration must be a JSON array.")

    seen_ids = set()
    for monitor in monitors:
        if not isinstance(monitor, dict):
            raise ValueError("Each monitor must be a JSON object.")
        if not IDENTIFIER.fullmatch(str(monitor.get("id", ""))):
            raise ValueError("Monitor ids must use lowercase letters, digits, and hyphens.")
        if monitor["id"] in seen_ids:
            raise ValueError(f"Duplicate monitor id: {monitor['id']}")
        seen_ids.add(monitor["id"])
        if not isinstance(monitor.get("name"), str) or not monitor["name"].strip():
            raise ValueError(f"Monitor {monitor['id']} needs a name.")
        validate_public_url(str(monitor.get("url", "")), resolve_host=False)
        if not isinstance(monitor.get("expected_status"), int) or not 100 <= monitor["expected_status"] <= 599:
            raise ValueError(f"Monitor {monitor['id']} has an invalid expected status.")
        if not isinstance(monitor.get("timeout"), int) or not 1 <= monitor["timeout"] <= 30:
            raise ValueError(f"Monitor {monitor['id']} has an invalid timeout.")

    return monitors


def update_history(monitors: list[dict], state: dict, checked_at: str, results: dict[str, dict]) -> dict:
    records = state.setdefault("monitors", {})
    cutoff = parse_timestamp(checked_at) - timedelta(hours=24)

    for monitor in monitors:
        monitor_id = monitor["id"]
        record = records.setdefault(monitor_id, {"status": None, "checks": [], "incidents": []})
        result = results[monitor_id]
        previous = record.get("status")

        record["checks"].append({"checked_at": checked_at, **result})
        record["checks"] = [
            check for check in record["checks"]
            if parse_timestamp(check["checked_at"]) >= cutoff
        ][-300:]

        open_incident = next(
            (incident for incident in reversed(record["incidents"]) if incident["resolved_at"] is None),
            None,
        )
        if result["status"] == "down" and open_incident is None:
            record["incidents"].append({
                "started_at": checked_at,
                "resolved_at": None,
                "duration_seconds": None,
                "status_code": result["status_code"],
                "error": result["error"],
            })
        elif result["status"] == "down":
            open_incident.update({"status_code": result["status_code"], "error": result["error"]})
        elif previous == "down" and open_incident is not None:
            open_incident["resolved_at"] = checked_at
            open_incident["duration_seconds"] = max(
                0,
                int((parse_timestamp(checked_at) - parse_timestamp(open_incident["started_at"])).total_seconds()),
            )

        record["status"] = result["status"]
        record["incidents"] = record["incidents"][-20:]

    state["monitors"] = {monitor["id"]: records[monitor["id"]] for monitor in monitors}
    return state


def parse_timestamp(value: str) -> datetime:
    return datetime.fromisoformat(value.replace("Z", "+00:00"))


def build_report(monitors: list[dict], state: dict, updated_at: str) -> dict:
    monitor_rows = []
    all_checks = []
    all_incidents = []
    recent_latencies = []
    for monitor in monitors:
        record = state["monitors"][monitor["id"]]
        checks = record["checks"]
        successful = sum(1 for check in checks if check["is_up"])
        uptime = round(successful * 100 / len(checks), 2) if checks else None
        latest = checks[-1] if checks else {}
        if latest.get("latency_ms") is not None:
            recent_latencies.append(latest["latency_ms"])
        row = {
            **monitor,
            "status": record["status"] or "pending",
            "status_code": latest.get("status_code"),
            "latency_ms": latest.get("latency_ms"),
            "last_checked_at": latest.get("checked_at"),
            "uptime_24h": uptime,
            "checks": checks[-30:],
        }
        monitor_rows.append(row)
        all_checks.extend({**check, "monitor_name": monitor["name"]} for check in checks[-10:])
        all_incidents.extend(
            {**incident, "monitor_name": monitor["name"]}
            for incident in record["incidents"]
        )

    up = sum(1 for monitor in monitor_rows if monitor["status"] == "up")
    down = sum(1 for monitor in monitor_rows if monitor["status"] == "down")
    total = len(monitor_rows)
    if total == 0:
        status, label = "pending", "No Monitors Configured"
    elif down == total:
        status, label = "outage", "Outage Detected"
    elif down:
        status, label = "degraded", "Degraded Performance"
    elif up < total:
        status, label = "pending", "Checks In Progress"
    else:
        status, label = "operational", "All Systems Operational"

    checks_24h = [
        check for monitor in monitor_rows for check in state["monitors"][monitor["id"]]["checks"]
    ]
    uptime_24h = (
        round(sum(1 for check in checks_24h if check["is_up"]) * 100 / len(checks_24h), 2)
        if checks_24h else None
    )
    return {
        "status": status,
        "label": label,
        "total_monitors": total,
        "up_monitors": up,
        "average_response_time_ms": round(sum(recent_latencies) / len(recent_latencies))
        if recent_latencies else None,
        "uptime_24h": uptime_24h,
        "updated_at": updated_at,
        "monitors": monitor_rows,
        "incidents": sorted(all_incidents, key=lambda item: item["started_at"], reverse=True)[:12],
        "recent_checks": sorted(all_checks, key=lambda item: item["checked_at"], reverse=True)[:20],
    }


def render_badge(monitor: dict) -> str:
    colors = {"up": "#238636", "down": "#da3633", "pending": "#6e7681"}
    labels = {"up": "Operational", "down": "Down", "pending": "Pending"}
    name = monitor["name"]
    label = labels[monitor["status"]]
    name_width = min(220, len(name) * 7 + 16)
    status_width = len(label) * 7 + 16
    width = name_width + status_width
    return f"""<svg xmlns="http://www.w3.org/2000/svg" width="{width}" height="20" role="img" aria-label="{escape(name, quote=True)}: {label}">
  <title>{escape(name)}: {label}</title>
  <rect width="{name_width}" height="20" rx="3" fill="#30363d"/>
  <path d="M3 0h{status_width - 3}v20H0V3a3 3 0 0 1 3-3" transform="translate({name_width} 0)" fill="{colors[monitor['status']]}"/>
  <g fill="#fff" text-anchor="middle" font-family="Verdana,sans-serif" font-size="11">
    <text x="{name_width / 2}" y="14">{escape(name)}</text>
    <text x="{name_width + status_width / 2}" y="14">{label}</text>
  </g>
</svg>
"""


def render_dashboard(report: dict) -> str:
    css = """
    :root{color-scheme:dark;font:15px/1.5 system-ui,sans-serif;background:#090d14;color:#e6edf3;--surface:#111720;--border:#25303d;--muted:#8b98a8;--green:#39d98a;--red:#ff6577;--amber:#f4bd50}
    *{box-sizing:border-box}body{margin:0;background:radial-gradient(ellipse at 50% -30%,#172334 0,transparent 55%),#090d14}
    main{max-width:1180px;margin:auto;padding:32px 24px 55px}.top{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:26px}
    .brand{display:flex;align-items:center;gap:12px}.logo{display:grid;place-items:center;width:40px;height:40px;border:1px solid #2c5e50;border-radius:12px;background:#153327;color:var(--green);font-size:23px}
    h1{margin:0;font-size:20px;letter-spacing:-.03em}.sub{margin:4px 0 0;color:var(--muted);font-size:12px}
    a{color:#9ab8e8;text-decoration:none}a:hover{color:#d5e4ff}.links{display:flex;gap:16px;font-size:12px}
    .summary{display:grid;grid-template-columns:minmax(0,1fr) repeat(4,minmax(110px,150px));align-items:center;gap:15px;padding:20px;border:1px solid var(--border);border-radius:14px;background:#111923}
    .system{display:flex;align-items:center;gap:13px}.system-icon{display:grid;place-items:center;width:42px;height:42px;border-radius:12px;background:#153327;color:var(--green);font-size:20px}
    .system-icon.pending{background:#202a38;color:#aab8c8}.system-icon.degraded{background:#382e19;color:var(--amber)}.system-icon.outage{background:#3b2027;color:var(--red)}
    .system h2{margin:0;font-size:15px}.system p{margin:4px 0 0;color:var(--muted);font-size:11px}
    .metric{padding-left:15px;border-left:1px solid var(--border)}.metric small{display:block;color:var(--muted);font-size:10px;font-weight:700;letter-spacing:.07em;text-transform:uppercase}
    .metric strong{display:block;margin-top:5px;font-size:19px;font-variant-numeric:tabular-nums}.unit{margin-left:3px;color:var(--muted);font-size:11px;font-weight:500}
    .heading{display:flex;justify-content:space-between;align-items:end;margin:30px 0 13px}.heading h2{margin:0;font-size:16px}.heading p{margin:4px 0 0;color:var(--muted);font-size:11px}
    .grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.card,.panel{min-width:0;padding:17px;border:1px solid var(--border);border-radius:12px;background:linear-gradient(140deg,#121a24,#10161f)}
    .cardhead{display:flex;justify-content:space-between;gap:12px}.title{display:flex;align-items:center;gap:9px}.title h3{overflow:hidden;margin:0;font-size:14px;text-overflow:ellipsis;white-space:nowrap}
    .dot{width:8px;height:8px;border-radius:50%;background:#73808d}.dot.up{background:var(--green);box-shadow:0 0 0 4px #39d98a22}.dot.down{background:var(--red);box-shadow:0 0 0 4px #ff657722}
    .url{overflow:hidden;margin:6px 0 0 17px;color:#8b98a8;font:11px ui-monospace,monospace;text-overflow:ellipsis;white-space:nowrap}
    .pill{padding:3px 8px;border:1px solid #303b48;border-radius:99px;color:#aab6c3;font-size:9px;font-weight:700;text-transform:uppercase}
    .pill.up{border-color:#285d46;background:#153327;color:#73dfa6}.pill.down{border-color:#71323b;background:#351c23;color:#ff8995}
    .stats{display:flex;gap:22px;margin:17px 0 12px}.stats small{display:block;margin-bottom:3px;color:var(--muted);font-size:9px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
    .stats b{font-size:12px;font-variant-numeric:tabular-nums}.ok{color:#8ce2b1}
    .bars{display:flex;height:30px;align-items:end;gap:3px}.bar{flex:1;max-width:9px;border-radius:2px;background:#73808d}.bar.up{background:#34bd7b}.bar.down{background:#ed5a6c}
    .empty{color:#718091;font-size:10px}.foot{display:flex;justify-content:space-between;gap:10px;margin-top:12px;padding-top:10px;border-top:1px solid #202a36;color:#788697;font-size:10px}
    .lower{display:grid;grid-template-columns:1fr 1.15fr;gap:14px;margin-top:27px}.panel{background:#111720}.panel h2{margin:0 0 13px;font-size:13px}
    .incident,.logrow{padding:10px 0;border-top:1px solid #222c38;font-size:11px}.incident:first-of-type,.logrow:first-of-type{border-top:0}
    .incident strong{display:block}.detail,.time{margin-top:4px;color:#8b98a8;font-size:10px}.time{color:#6e7c8c}
    table{width:100%;border-collapse:collapse;text-align:left}th{padding:0 6px 9px;color:#7f8c9b;font-size:9px;letter-spacing:.06em;text-transform:uppercase}td{padding:9px 6px;border-top:1px solid #222c38;color:#bdc8d4;font-size:10px;white-space:nowrap}
    .footnote{margin-top:28px;color:#697787;text-align:center;font-size:10px}
    @media(max-width:850px){.summary{grid-template-columns:1fr repeat(2,minmax(90px,1fr))}.system{grid-column:1/-1}.metric:nth-child(2){border:0;padding-left:0}.lower{grid-template-columns:1fr}}
    @media(max-width:600px){main{padding:22px 14px 40px}.top{align-items:flex-start}.links{flex-direction:column;gap:5px;text-align:right}.summary{grid-template-columns:1fr 1fr;padding:16px}.metric{padding-left:10px}.metric:nth-child(2),.metric:nth-child(4){border:0;padding-left:0}.metric strong{font-size:17px}.grid{grid-template-columns:1fr}.stats{gap:16px}}
    """
    state_class = report["status"]
    monitor_cards = []
    for monitor in report["monitors"]:
        status = monitor["status"]
        status_label = {"up": "Operational", "down": "Down", "pending": "Pending"}[status]
        bars = "".join(
            f'<span class="bar {"up" if check["is_up"] else "down"}" style="height:{max(7, min(30, round((check["latency_ms"] or 100) / 12)))}px" title="{escape(check["checked_at"])} · {escape(str(check["status_code"] or check["error"] or "No response"))}"></span>'
            for check in monitor["checks"]
        )
        if not bars:
            bars = '<span class="empty">No check history yet</span>'
        badge = f'badge/{escape(monitor["id"], quote=True)}.svg'
        uptime = "—" if monitor["uptime_24h"] is None else f'{monitor["uptime_24h"]:.2f}%'
        latency = "—" if monitor["latency_ms"] is None else f'{monitor["latency_ms"]} ms'
        status_code = "—" if monitor["status_code"] is None else f'HTTP {monitor["status_code"]}'
        checked = escape(monitor["last_checked_at"] or "Waiting for first check")
        monitor_cards.append(f"""
        <article class="card">
          <div class="cardhead"><div style="min-width:0"><div class="title"><span class="dot {status}"></span><h3>{escape(monitor["name"])}</h3></div><p class="url" title="{escape(monitor["url"], quote=True)}">{escape(monitor["url"])}</p></div><span class="pill {status}">{status_label}</span></div>
          <div class="stats"><div><small>HTTP</small><b class="{'ok' if status == 'up' else ''}">{status_code}</b></div><div><small>Latency</small><b>{latency}</b></div><div><small>Uptime · 24h</small><b>{uptime}</b></div></div>
          <div class="bars" role="img" aria-label="Recent check history for {escape(monitor["name"], quote=True)}">{bars}</div>
          <div class="foot"><span>Checked {checked}</span><a href="{badge}">SVG badge ↗</a></div>
        </article>""")

    incident_rows = []
    for item in report["incidents"]:
        incident_state = "Resolved" if item["resolved_at"] else "Investigating"
        detail = item["error"] or f'HTTP {item["status_code"] or "request failed"}'
        duration = (
            f' · Duration {item["duration_seconds"]}s'
            if item["duration_seconds"] is not None else ""
        )
        incident_rows.append(
            f'<article class="incident"><strong>{escape(item["monitor_name"])} · {incident_state}</strong>'
            f'<div class="detail">{escape(detail)}</div>'
            f'<div class="time">Started {escape(item["started_at"])}{duration}</div></article>'
        )
    incidents = "".join(incident_rows) or '<div class="empty">No incidents recorded.</div>'
    logs = "".join(
        f'<tr><td>{escape(item["monitor_name"])}</td><td>{escape(str(item["status_code"] or item["error"] or "Error"))}</td>'
        f'<td>{escape(str(item["latency_ms"]))} ms</td><td>{escape(item["checked_at"])}</td></tr>'
        for item in report["recent_checks"]
    ) or '<tr><td colspan="4">No checks yet.</td></tr>'
    monitor_content = "\n".join(monitor_cards) or '<div class="panel empty">No monitors configured. Add entries to monitors.json.</div>'
    average = "—" if report["average_response_time_ms"] is None else f'{report["average_response_time_ms"]}<span class="unit">ms</span>'
    uptime = "—" if report["uptime_24h"] is None else f'{report["uptime_24h"]:.2f}<span class="unit">%</span>'
    last_updated = escape(report["updated_at"])
    return f"""<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="refresh" content="300"><meta name="theme-color" content="#090d14">
<title>StatusDeck — Service health</title><style>{css}</style></head>
<body><main>
<header class="top"><div class="brand"><div class="logo" aria-hidden="true">⌁</div><div><h1>StatusDeck</h1><p class="sub">Static status page · checks refresh every 5 minutes</p></div></div>
<nav class="links"><a href="status.json">JSON status ↗</a><a href="https://github.com/Rome2112/statusdeck/edit/main/monitors.json">Edit monitors in GitHub ↗</a></nav></header>
<section class="summary" aria-label="System summary">
<div class="system"><div class="system-icon {state_class}">◉</div><div><h2>{escape(report["label"])}</h2><p>{report["up_monitors"]} of {report["total_monitors"]} monitors currently up</p></div></div>
<div class="metric"><small>Monitors</small><strong>{report["total_monitors"]}</strong></div>
<div class="metric"><small>Avg response</small><strong>{average}</strong></div>
<div class="metric"><small>Uptime · 24h</small><strong>{uptime}</strong></div>
<div class="metric"><small>Updated</small><strong style="font-size:13px">{last_updated}</strong></div>
</section>
<div class="heading"><div><h2>Monitors</h2><p>Latest results and the last 30 checks</p></div><span class="sub">Source: monitors.json</span></div>
<section class="grid" aria-label="Monitors">{monitor_content}</section>
<section class="lower"><div class="panel"><h2>Incident timeline</h2>{incidents}</div>
<div class="panel"><h2>Recent checks</h2><div style="overflow-x:auto"><table><thead><tr><th>Service</th><th>Result</th><th>Latency</th><th>Checked</th></tr></thead><tbody>{logs}</tbody></table></div></div></section>
<footer class="footnote">Static GitHub Pages dashboard · GitHub Actions performs scheduled checks · <a href="https://github.com/Rome2112/statusdeck">Source repository</a></footer>
</main></body></html>
"""


def write_site(output: Path, report: dict) -> None:
    output.mkdir(parents=True, exist_ok=True)
    badges = output / "badge"
    badges.mkdir(parents=True, exist_ok=True)
    (output / "index.html").write_text(render_dashboard(report), encoding="utf-8")
    (output / "status.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    for monitor in report["monitors"]:
        (badges / f'{monitor["id"]}.svg').write_text(render_badge(monitor), encoding="utf-8")


def main() -> int:
    parser = argparse.ArgumentParser(description="Check endpoints and build the static StatusDeck site.")
    parser.add_argument("--monitors", type=Path, default=Path("monitors.json"))
    parser.add_argument("--state", type=Path, default=Path(".cache/statusdeck-state.json"))
    parser.add_argument("--output", type=Path, default=Path("_site"))
    args = parser.parse_args()

    monitors = load_monitors(args.monitors)
    state = json.loads(args.state.read_text(encoding="utf-8")) if args.state.exists() else {}
    checked_at = datetime.now(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")
    results = {}
    with ThreadPoolExecutor(max_workers=min(16, max(1, len(monitors)))) as executor:
        futures = {executor.submit(check_endpoint, monitor): monitor for monitor in monitors}
        for future in as_completed(futures):
            monitor = futures[future]
            results[monitor["id"]] = future.result()

    state = update_history(monitors, state, checked_at, results)
    args.state.parent.mkdir(parents=True, exist_ok=True)
    args.state.write_text(json.dumps(state, indent=2) + "\n", encoding="utf-8")
    report = build_report(monitors, state, checked_at)
    write_site(args.output, report)
    print(f"Built {args.output}/index.html: {report['up_monitors']}/{report['total_monitors']} monitors up.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
