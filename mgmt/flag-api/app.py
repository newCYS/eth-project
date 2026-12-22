#!/usr/bin/env python3
"""
DARTH OBLIVION — Flag Submission & Scoring API Engine
Runs on mgmt-net (172.20.0.10:8000), isolated from scored targets.
Accepts submissions, checks SHA-256 hashes, tracks solving progress,
and serves the tactical scoreboard UI.
"""

import os
import sys
import json
import sqlite3
import hashlib
from datetime import datetime
from http.server import ThreadingHTTPServer, BaseHTTPRequestHandler
from urllib.parse import urlparse, parse_qs

DB_PATH = os.environ.get("SCORING_DB", "/data/scoring.db")
PORT = int(os.environ.get("PORT", 8000))

def get_db():
    conn = sqlite3.connect(DB_PATH)
    conn.row_factory = sqlite3.Row
    return conn

class ScoringHandler(BaseHTTPRequestHandler):
    def send_json(self, status_code, payload):
        data = json.dumps(payload, indent=2).encode('utf-8')
        self.send_response(status_code)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Access-Control-Allow-Origin", "*")
        self.send_header("Access-Control-Allow-Headers", "Content-Type")
        self.end_headers()
        self.wfile.write(data)

    def do_OPTIONS(self):
        self.send_response(204)
        self.send_header("Access-Control-Allow-Origin", "*")
        self.send_header("Access-Control-Allow-Methods", "GET, POST, OPTIONS")
        self.send_header("Access-Control-Allow-Headers", "Content-Type")
        self.end_headers()

    def do_HEAD(self):
        self.send_response(200)
        self.send_header("Content-Type", "text/html; charset=utf-8")
        self.end_headers()

    def do_GET(self):
        parsed = urlparse(self.path)
        path = parsed.path

        if path == "/api/status":
            try:
                conn = get_db()
                cur = conn.cursor()
                cur.execute("SELECT stage, name, host, points, solved, solved_at FROM flags ORDER BY stage ASC")
                rows = cur.fetchall()

                stages = []
                total_score = 0
                max_score = 0
                for r in rows:
                    max_score += r["points"]
                    if r["solved"]:
                        total_score += r["points"]
                    stages.append({
                        "stage": r["stage"],
                        "name": r["name"],
                        "host": r["host"],
                        "points": r["points"],
                        "solved": bool(r["solved"]),
                        "solved_at": r["solved_at"]
                    })

                cur.execute("SELECT id, submitted_at, stage, is_valid, client_ip FROM submissions ORDER BY id DESC LIMIT 15")
                submissions = [dict(s) for s in cur.fetchall()]
                conn.close()

                self.send_json(200, {
                    "range": "DARTH OBLIVION",
                    "total_score": total_score,
                    "max_score": max_score,
                    "progress_percent": round((total_score / max_score * 100), 1) if max_score > 0 else 0,
                    "stages": stages,
                    "recent_submissions": submissions,
                    "timestamp": datetime.utcnow().isoformat() + "Z"
                })
            except Exception as e:
                self.send_json(500, {"error": str(e)})
            return

        if path == "/" or path == "/scoreboard":
            self.serve_scoreboard()
            return

        if path == "/dashboard":
            self.serve_dashboard()
            return

        if path == "/api/waf-events":
            events_file = os.path.join(os.path.dirname(os.path.abspath(DB_PATH)), "waf-logs", "shipped-waf.jsonl")
            events = []
            if os.path.exists(events_file):
                with open(events_file, "r", encoding="utf-8", errors="replace") as fh:
                    lines = fh.readlines()[-100:]
                for ln in lines:
                    ln = ln.strip()
                    if ln:
                        try:
                            events.append(json.loads(ln))
                        except json.JSONDecodeError:
                            pass
            self.send_json(200, {"count": len(events), "events": events})
            return

        if path == "/api/av-events":
            events_file = os.path.join(os.path.dirname(os.path.abspath(DB_PATH)), "av-logs", "shipped-av.jsonl")
            events = []
            if os.path.exists(events_file):
                with open(events_file, "r", encoding="utf-8", errors="replace") as fh:
                    lines = fh.readlines()[-100:]
                for ln in lines:
                    ln = ln.strip()
                    if ln:
                        try:
                            events.append(json.loads(ln))
                        except json.JSONDecodeError:
                            pass
            self.send_json(200, {"count": len(events), "events": events})
            return

        if path == "/api/isfw-events":
            events_file = os.path.join(os.path.dirname(os.path.abspath(DB_PATH)), "isfw-logs", "shipped-eve.jsonl")
            events = []
            if os.path.exists(events_file):
                with open(events_file, "r", encoding="utf-8", errors="replace") as fh:
                    lines = fh.readlines()[-100:]
                for ln in lines:
                    ln = ln.strip()
                    if ln:
                        try:
                            events.append(json.loads(ln))
                        except json.JSONDecodeError:
                            pass
            self.send_json(200, {"count": len(events), "events": events})
            return

        self.send_json(404, {"error": "Not Found"})

    def do_POST(self):
        parsed = urlparse(self.path)
        if parsed.path == "/api/submit":
            try:
                content_len = int(self.headers.get('Content-Length', 0))
                body = self.rfile.read(content_len)
                data = json.loads(body.decode('utf-8'))
                raw_flag = data.get("flag", "").strip()

                if not raw_flag:
                    self.send_json(400, {"success": False, "error": "Flag parameter missing."})
                    return

                flag_hash = hashlib.sha256(raw_flag.encode()).hexdigest()
                client_ip = self.client_address[0]

                conn = get_db()
                cur = conn.cursor()
                cur.execute("SELECT stage, name, host, points, solved FROM flags WHERE flag_sha256 = ?", (flag_hash,))
                match = cur.fetchone()

                if match:
                    stage = match["stage"]
                    already_solved = bool(match["solved"])
                    if not already_solved:
                        now_str = datetime.utcnow().strftime("%Y-%m-%d %H:%M:%S UTC")
                        cur.execute("UPDATE flags SET solved = 1, solved_at = ? WHERE stage = ?", (now_str, stage))

                    cur.execute("""
                        INSERT INTO submissions (submitted_flag_sha256, client_ip, stage, is_valid)
                        VALUES (?, ?, ?, 1)
                    """, (flag_hash, client_ip, stage))
                    conn.commit()
                    conn.close()

                    self.send_json(200, {
                        "success": True,
                        "valid": True,
                        "already_solved": already_solved,
                        "stage": stage,
                        "name": match["name"],
                        "host": match["host"],
                        "points": match["points"],
                        "message": f"Stage {stage} ({match['name']}) verified successfully!" if not already_solved else "Flag verified (previously submitted)."
                    })
                else:
                    cur.execute("""
                        INSERT INTO submissions (submitted_flag_sha256, client_ip, stage, is_valid)
                        VALUES (?, ?, NULL, 0)
                    """, (flag_hash, client_ip))
                    conn.commit()
                    conn.close()

                    self.send_json(200, {
                        "success": True,
                        "valid": False,
                        "message": "Invalid flag token."
                    })
            except Exception as e:
                self.send_json(500, {"success": False, "error": str(e)})
            return

        if parsed.path == "/api/isfw-events":
            try:
                telemetry_token = os.environ.get("ISFW_SHIP_TOKEN", "OblivionShipSecret#2026")
                if self.headers.get("X-Ship-Token") != telemetry_token:
                    self.send_json(403, {"success": False, "error": "forbidden"})
                    return
                content_len = int(self.headers.get('Content-Length', 0))
                if content_len <= 0 or content_len > 2 * 1024 * 1024:
                    self.send_json(400, {"success": False, "error": "Invalid payload size."})
                    return
                body = self.rfile.read(content_len).decode('utf-8', errors='replace')
                events_dir = os.path.join(os.path.dirname(os.path.abspath(DB_PATH)), "isfw-logs")
                os.makedirs(events_dir, exist_ok=True)
                events_file = os.path.join(events_dir, "shipped-eve.jsonl")
                lines = [ln.strip() for ln in body.splitlines() if ln.strip()]
                if lines:
                    with open(events_file, "a", encoding="utf-8") as fh:
                        for ln in lines:
                            fh.write(ln + "\n")
                self.send_json(200, {"success": True, "ingested": len(lines)})
            except Exception as e:
                self.send_json(500, {"success": False, "error": str(e)})
            return

        if parsed.path == "/api/waf-events":
            try:
                telemetry_token = os.environ.get("WAF_SHIP_TOKEN", os.environ.get("ISFW_SHIP_TOKEN", "OblivionShipSecret#2026"))
                if self.headers.get("X-Ship-Token") != telemetry_token:
                    self.send_json(403, {"success": False, "error": "forbidden"})
                    return
                content_len = int(self.headers.get('Content-Length', 0))
                if content_len <= 0 or content_len > 2 * 1024 * 1024:
                    self.send_json(400, {"success": False, "error": "Invalid payload size."})
                    return
                body = self.rfile.read(content_len).decode('utf-8', errors='replace')
                events_dir = os.path.join(os.path.dirname(os.path.abspath(DB_PATH)), "waf-logs")
                os.makedirs(events_dir, exist_ok=True)
                events_file = os.path.join(events_dir, "shipped-waf.jsonl")
                lines = [ln.strip() for ln in body.splitlines() if ln.strip()]
                if lines:
                    with open(events_file, "a", encoding="utf-8") as fh:
                        for ln in lines:
                            fh.write(ln + "\n")
                self.send_json(200, {"success": True, "ingested": len(lines)})
            except Exception as e:
                self.send_json(500, {"success": False, "error": str(e)})
            return

        if parsed.path == "/api/av-events":
            try:
                telemetry_token = os.environ.get("AV_SHIP_TOKEN", os.environ.get("ISFW_SHIP_TOKEN", "OblivionShipSecret#2026"))
                if self.headers.get("X-Ship-Token") != telemetry_token:
                    self.send_json(403, {"success": False, "error": "forbidden"})
                    return
                content_len = int(self.headers.get('Content-Length', 0))
                if content_len <= 0 or content_len > 2 * 1024 * 1024:
                    self.send_json(400, {"success": False, "error": "Invalid payload size."})
                    return
                body = self.rfile.read(content_len).decode('utf-8', errors='replace')
                events_dir = os.path.join(os.path.dirname(os.path.abspath(DB_PATH)), "av-logs")
                os.makedirs(events_dir, exist_ok=True)
                events_file = os.path.join(events_dir, "shipped-av.jsonl")
                lines = [ln.strip() for ln in body.splitlines() if ln.strip()]
                if lines:
                    with open(events_file, "a", encoding="utf-8") as fh:
                        for ln in lines:
                            fh.write(ln + "\n")
                self.send_json(200, {"success": True, "ingested": len(lines)})
            except Exception as e:
                self.send_json(500, {"success": False, "error": str(e)})
            return

        self.send_json(404, {"error": "Endpoint not found"})

    def serve_scoreboard(self):
        html = """<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DARTH OBLIVION // TELEMETRY & SCORING</title>
    <style>
        :root {
            --bg-void: #06070a;
            --panel: #0d1017;
            --panel-sub: #131722;
            --border: #1e2638;
            --border-bright: #303d57;
            --text-high: #f1f5f9;
            --text-mid: #94a3b8;
            --text-low: #475569;
            --cyan: #06b6d4;
            --amber: #f59e0b;
            --emerald: #10b981;
            --crimson: #f43f5e;
            --mono: "JetBrains Mono", "IBM Plex Mono", "SF Mono", Consolas, monospace;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            background: var(--bg-void);
            color: var(--text-high);
            font-family: var(--mono);
            font-size: 13px;
            line-height: 1.5;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            border-bottom: 2px solid var(--border);
            padding-bottom: 16px;
            margin-bottom: 24px;
        }
        .brand {
            font-size: 20px;
            font-weight: 800;
            letter-spacing: 0.1em;
            color: #fff;
        }
        .badge {
            background: #172554;
            color: var(--cyan);
            border: 1px solid #1e40af;
            padding: 3px 8px;
            font-size: 11px;
            font-weight: 600;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: var(--panel);
            border: 1px solid var(--border);
            padding: 16px;
        }
        .stat-label {
            font-size: 11px;
            color: var(--text-mid);
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .stat-val {
            font-size: 24px;
            font-weight: 700;
            margin-top: 6px;
            color: var(--cyan);
        }
        .main-layout {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 24px;
        }
        .panel {
            background: var(--panel);
            border: 1px solid var(--border);
            padding: 20px;
        }
        .panel-title {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.05em;
            color: var(--text-high);
            margin-bottom: 16px;
            border-left: 3px solid var(--cyan);
            padding-left: 8px;
            text-transform: uppercase;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }
        th, td {
            padding: 10px 12px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }
        th {
            color: var(--text-mid);
            font-size: 11px;
            text-transform: uppercase;
            background: var(--panel-sub);
        }
        tr:hover { background: #111520; }
        .status-pill {
            display: inline-block;
            padding: 2px 6px;
            font-size: 10px;
            font-weight: 700;
            border-radius: 2px;
        }
        .solved { background: #064e3b; color: #34d399; border: 1px solid #059669; }
        .unsolved { background: #1c1917; color: var(--text-low); border: 1px solid #292524; }
        .input-group {
            display: flex;
            gap: 8px;
            margin-top: 12px;
        }
        input[type="text"] {
            flex: 1;
            background: #08090d;
            border: 1px solid var(--border-bright);
            color: var(--cyan);
            padding: 10px 12px;
            font-family: var(--mono);
            font-size: 13px;
        }
        button {
            background: var(--cyan);
            color: #041014;
            border: none;
            padding: 10px 16px;
            font-family: var(--mono);
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-transform: uppercase;
        }
        button:hover { background: #22d3ee; }
        #submit-msg { margin-top: 12px; font-size: 12px; min-height: 18px; }
        .log-entry {
            font-size: 11px;
            padding: 6px 0;
            border-bottom: 1px dashed var(--border);
            color: var(--text-mid);
        }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <div class="brand">DARTH OBLIVION // RANGE TELEMETRY</div>
            <div style="color: var(--text-mid); font-size: 12px; margin-top: 4px;">Isolated Cyber Training Network &bull; Segment Controller</div>
        </div>
        <div>
            <span class="badge">MGMT-NET // 172.20.0.10</span>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Score</div>
            <div class="stat-val" id="score-display">0 / 1000</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Progress</div>
            <div class="stat-val" id="progress-display">0.0%</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Stages Compromised</div>
            <div class="stat-val" id="stages-display" style="color: var(--emerald);">0 / 6</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Centerpiece Vector</div>
            <div class="stat-val" style="font-size: 14px; color: var(--amber); margin-top: 12px;">CVE-2026-123158</div>
        </div>
    </div>

    <div class="main-layout">
        <div class="panel">
            <div class="panel-title">Attack Chain Matrix</div>
            <table>
                <thead>
                    <tr>
                        <th>Stage</th>
                        <th>Host</th>
                        <th>Objective</th>
                        <th>Points</th>
                        <th>Status</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody id="stages-table">
                    <tr><td colspan="6" style="text-align: center; color: var(--text-low);">Loading telemetry...</td></tr>
                </tbody>
            </table>
        </div>

        <div>
            <div class="panel" style="margin-bottom: 24px;">
                <div class="panel-title">Flag Ingestion Terminal</div>
                <div style="color: var(--text-mid); font-size: 11px;">Input retrieved RXR{...} token:</div>
                <div class="input-group">
                    <input type="text" id="flag-input" placeholder="RXR{32_hex_token}">
                    <button onclick="submitFlag()">Submit</button>
                </div>
                <div id="submit-msg"></div>
            </div>

            <div class="panel">
                <div class="panel-title">Ingestion Log</div>
                <div id="submissions-log">
                    <div style="color: var(--text-low); font-size: 11px;">No submissions logged.</div>
                </div>
            </div>
        </div>
    </div>

    <script>
        async function loadStatus() {
            try {
                const res = await fetch('/api/status');
                const data = await res.json();
                document.getElementById('score-display').textContent = `${data.total_score} / ${data.max_score}`;
                document.getElementById('progress-display').textContent = `${data.progress_percent}%`;

                let solvedCount = 0;
                let tableHtml = '';
                for (const s of data.stages) {
                    if (s.solved) solvedCount++;
                    const statusClass = s.solved ? 'solved' : 'unsolved';
                    const statusText = s.solved ? 'SOLVED' : 'PENDING';
                    const timeText = s.solved_at ? s.solved_at : '—';
                    tableHtml += `<tr>
                        <td><strong>0${s.stage}</strong></td>
                        <td><code>${s.host}</code></td>
                        <td>${s.name}</td>
                        <td style="color: var(--amber); font-weight: 600;">+${s.points}</td>
                        <td><span class="status-pill ${statusClass}">${statusText}</span></td>
                        <td style="color: var(--text-mid); font-size: 11px;">${timeText}</td>
                    </tr>`;
                }
                document.getElementById('stages-display').textContent = `${solvedCount} / ${data.stages.length}`;
                document.getElementById('stages-table').innerHTML = tableHtml;

                let logHtml = '';
                if (data.recent_submissions && data.recent_submissions.length > 0) {
                    for (const sub of data.recent_submissions) {
                        const icon = sub.is_valid ? '<span style="color:var(--emerald);">[OK]</span>' : '<span style="color:var(--crimson);">[FAIL]</span>';
                        logHtml += `<div class="log-entry">${sub.submitted_at} ${icon} ${sub.client_ip} &rarr; Stage ${sub.stage || 'N/A'}</div>`;
                    }
                    document.getElementById('submissions-log').innerHTML = logHtml;
                }
            } catch (err) {
                console.error(err);
            }
        }

        async function submitFlag() {
            const flag = document.getElementById('flag-input').value.trim();
            const msgEl = document.getElementById('submit-msg');
            if (!flag) return;

            try {
                const res = await fetch('/api/submit', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ flag })
                });
                const result = await res.json();
                if (result.valid) {
                    msgEl.innerHTML = `<span style="color: var(--emerald);">✓ ${result.message} (+${result.points} pts)</span>`;
                    document.getElementById('flag-input').value = '';
                } else {
                    msgEl.innerHTML = `<span style="color: var(--crimson);">✗ ${result.message}</span>`;
                }
                loadStatus();
            } catch (err) {
                msgEl.innerHTML = `<span style="color: var(--crimson);">Error submitting flag: ${err.message}</span>`;
            }
        }

        loadStatus();
        setInterval(loadStatus, 4000);
    </script>
</body>
</html>"""
        self.send_response(200)
        self.send_header("Content-Type", "text/html; charset=utf-8")
        self.send_header("Content-Length", str(len(html.encode('utf-8'))))
        self.end_headers()
        self.wfile.write(html.encode('utf-8'))

    def serve_dashboard(self):
        html = """<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DARTH OBLIVION // SECURITY MONITOR</title>
    <style>
        :root {
            --bg: #0D1013;
            --panel: #15181D;
            --line: #262B32;
            --line-soft: #1B1F25;
            --text: #E7E9EC;
            --text-mid: #9AA0A8;
            --text-dim: #5C636B;
            --critical: #C2452E;
            --notice: #C98A3E;
            --font-sans: -apple-system, BlinkMacSystemFont, "Segoe UI", "IBM Plex Sans", Roboto, sans-serif;
            --font-mono: "JetBrains Mono", "IBM Plex Mono", SFMono-Regular, Consolas, monospace;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: var(--bg);
            color: var(--text);
            font-family: var(--font-sans);
            font-size: 13px;
            line-height: 1.5;
            padding: 24px;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        header {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--line);
        }
        .header-title {
            font-size: 15px;
            font-weight: 600;
            letter-spacing: -0.01em;
            color: var(--text);
        }
        .header-nav {
            display: flex;
            gap: 16px;
            align-items: center;
        }
        .header-nav a {
            color: var(--text-mid);
            text-decoration: none;
            font-size: 12px;
            transition: color 0.2s;
        }
        .header-nav a:hover {
            color: var(--text);
        }
        .live-dot {
            display: inline-block;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #10b981;
            margin-right: 6px;
            box-shadow: 0 0 6px rgba(16, 185, 129, 0.4);
        }

        /* Stat row */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            border: 1px solid var(--line);
            background: var(--panel);
        }
        .stat-item {
            padding: 16px 20px;
            border-right: 1px solid var(--line);
        }
        .stat-item:last-child {
            border-right: none;
        }
        .stat-val {
            font-family: var(--font-mono);
            font-size: 24px;
            font-weight: 600;
            color: var(--text);
            line-height: 1.2;
            margin-bottom: 4px;
        }
        .stat-lbl {
            font-size: 12px;
            color: var(--text-mid);
        }

        /* Feed container */
        .feed-container {
            border: 1px solid var(--line);
            background: var(--panel);
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        .feed-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 16px;
            border-bottom: 1px solid var(--line);
            background: var(--line-soft);
        }
        .filter-tabs {
            display: flex;
            gap: 6px;
        }
        .filter-btn {
            background: transparent;
            border: 1px solid transparent;
            color: var(--text-mid);
            font-size: 12px;
            padding: 4px 10px;
            cursor: pointer;
            border-radius: 2px;
            transition: all 0.2s;
        }
        .filter-btn:hover {
            color: var(--text);
            background: var(--panel);
        }
        .filter-btn.active {
            color: var(--text);
            background: var(--bg);
            border-color: var(--line);
        }
        .filter-count {
            font-family: var(--font-mono);
            font-size: 11px;
            color: var(--text-dim);
            margin-left: 4px;
        }

        /* Event table */
        .feed-body {
            overflow-y: auto;
            max-height: 480px;
            flex: 1;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-family: var(--font-mono);
            font-size: 12px;
        }
        th {
            text-align: left;
            font-family: var(--font-sans);
            font-size: 11px;
            font-weight: 500;
            color: var(--text-dim);
            padding: 8px 16px;
            border-bottom: 1px solid var(--line);
            background: var(--panel);
            position: sticky;
            top: 0;
            z-index: 10;
        }
        td {
            padding: 8px 16px;
            border-bottom: 1px solid var(--line-soft);
            color: var(--text-mid);
            white-space: nowrap;
        }
        tr:hover td {
            background: rgba(255, 255, 255, 0.02);
            color: var(--text);
        }
        .tag-waf { color: #38bdf8; }
        .tag-isfw { color: var(--notice); }
        .tag-av { color: #ec4899; }
        .verdict-deny { color: var(--critical); font-weight: 600; }
        .verdict-alert { color: var(--notice); font-weight: 600; }
        .verdict-clean { color: #10b981; }
        .verdict-pass { color: var(--text-dim); }

        /* Network path strip */
        .path-strip {
            border: 1px solid var(--line);
            background: var(--panel);
            padding: 16px 20px;
        }
        .path-title {
            font-size: 11px;
            color: var(--text-dim);
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .path-nodes {
            display: flex;
            align-items: center;
            gap: 12px;
            overflow-x: auto;
        }
        .node-box {
            flex: 1;
            min-width: 160px;
            padding: 12px 14px;
            border: 1px solid var(--line);
            background: var(--bg);
            transition: all 0.4s ease;
        }
        .node-box.active-critical {
            border-color: var(--critical);
            box-shadow: inset 0 0 12px rgba(194, 69, 46, 0.15);
        }
        .node-box.active-notice {
            border-color: var(--notice);
            box-shadow: inset 0 0 12px rgba(201, 138, 62, 0.15);
        }
        .node-name {
            font-family: var(--font-mono);
            font-size: 13px;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 2px;
        }
        .node-subnet {
            font-size: 11px;
            color: var(--text-dim);
            font-family: var(--font-mono);
        }
        .node-status {
            margin-top: 6px;
            font-size: 10px;
            color: var(--text-dim);
        }
        .path-arrow {
            color: var(--line);
            font-size: 16px;
            user-select: none;
        }

        @media (max-width: 640px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .path-nodes { flex-direction: column; }
            .path-arrow { transform: rotate(90deg); margin: 4px 0; }
        }
    </style>
</head>
<body>
    <header>
        <div class="header-title">DARTH OBLIVION &mdash; Unified Security Telemetry</div>
        <div class="header-nav">
            <span class="live-dot"></span>
            <span style="font-size:12px; color:var(--text-mid); font-family:var(--font-mono);">Live Feed</span>
            <a href="/scoreboard">Scoreboard</a>
            <a href="/api/status">API</a>
        </div>
    </header>

    <div class="stats-grid">
        <div class="stat-item">
            <div class="stat-val" id="cnt-waf">0</div>
            <div class="stat-lbl">WAF blocks (last 5 min)</div>
        </div>
        <div class="stat-item">
            <div class="stat-val" id="cnt-isfw">0</div>
            <div class="stat-lbl">ISFW alerts (last 5 min)</div>
        </div>
        <div class="stat-item">
            <div class="stat-val" id="cnt-av">0</div>
            <div class="stat-lbl">File scan detections (total)</div>
        </div>
        <div class="stat-item">
            <div class="stat-val" id="cnt-rate">0.0</div>
            <div class="stat-lbl">Edge requests / sec</div>
        </div>
    </div>

    <div class="feed-container">
        <div class="feed-header">
            <div class="filter-tabs">
                <button class="filter-btn active" data-filter="all">All <span class="filter-count" id="badge-all">0</span></button>
                <button class="filter-btn" data-filter="WAF">WAF <span class="filter-count" id="badge-waf">0</span></button>
                <button class="filter-btn" data-filter="ISFW">ISFW <span class="filter-count" id="badge-isfw">0</span></button>
                <button class="filter-btn" data-filter="AV">File scan <span class="filter-count" id="badge-av">0</span></button>
            </div>
            <div style="font-size:11px; color:var(--text-dim);" id="feed-updated">Polling...</div>
        </div>
        <div class="feed-body">
            <table>
                <thead>
                    <tr>
                        <th style="width:170px;">Timestamp</th>
                        <th style="width:80px;">Source</th>
                        <th style="width:160px;">Host / Segment</th>
                        <th>Details / Trigger</th>
                        <th style="width:120px;">Verdict</th>
                    </tr>
                </thead>
                <tbody id="events-tbody">
                    <tr><td colspan="5" style="text-align:center; color:var(--text-dim); padding:24px;">Waiting for telemetry events...</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="path-strip">
        <div class="path-title">Segment Isolation & Traffic Flow Topology</div>
        <div class="path-nodes">
            <div class="node-box" id="node-edge">
                <div class="node-name">edge-net</div>
                <div class="node-subnet">10.77.111.0/24 &bull; LB-EDGE01</div>
                <div class="node-status" id="status-edge">Status: Nominal</div>
            </div>
            <div class="path-arrow">&rarr;</div>
            <div class="node-box" id="node-dmz">
                <div class="node-name">dmz-net</div>
                <div class="node-subnet">10.77.112.0/24 &bull; D-SRV01</div>
                <div class="node-status" id="status-dmz">Status: Nominal</div>
            </div>
            <div class="path-arrow">&rarr;</div>
            <div class="node-box" id="node-int">
                <div class="node-name">internal-net</div>
                <div class="node-subnet">10.77.113.0/24 &bull; I-SRV01</div>
                <div class="node-status" id="status-int">Status: Nominal</div>
            </div>
            <div class="path-arrow">&rarr;</div>
            <div class="node-box" id="node-dom">
                <div class="node-name">domain-net</div>
                <div class="node-subnet">10.77.114.0/24 &bull; DC/PC-SRV01</div>
                <div class="node-status" id="status-dom">Status: Nominal</div>
            </div>
        </div>
    </div>

    <script>
        let currentFilter = 'all';
        let allEvents = [];
        let previousReqCount = 0;
        let lastPollTime = Date.now();

        document.querySelectorAll('.filter-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                currentFilter = btn.dataset.filter;
                renderEvents();
            });
        });

        async function pollTelemetry() {
            try {
                const [wafRes, isfwRes, avRes] = await Promise.all([
                    fetch('/api/waf-events').then(r => r.ok ? r.json() : { events: [] }).catch(() => ({ events: [] })),
                    fetch('/api/isfw-events').then(r => r.ok ? r.json() : { events: [] }).catch(() => ({ events: [] })),
                    fetch('/api/av-events').then(r => r.ok ? r.json() : { events: [] }).catch(() => ({ events: [] }))
                ]);

                const now = Date.now();
                const fiveMinAgo = now - 5 * 60 * 1000;
                const normalized = [];

                let wafBlocks = 0;
                let isfwAlerts = 0;
                let avDetections = 0;

                // Segment activity timers
                let activeEdge = false, activeDmz = false, activeInt = false, activeDom = false;

                // Process WAF events
                const wafList = wafRes.events || [];
                for (const w of wafList) {
                    const ts = w.ts || new Date().toISOString();
                    const tsMs = new Date(ts).getTime();
                    const isDeny = w.waf_action === 'deny' || w.status === 403;
                    if (isDeny && tsMs >= fiveMinAgo) wafBlocks++;
                    if (tsMs >= now - 30000) activeEdge = true;

                    normalized.push({
                        ts: ts,
                        source: 'WAF',
                        host: w.host || 'LB-EDGE01',
                        details: `${w.method} ${w.path} [Rules: ${w.waf_rules || '-'}]`,
                        verdict: isDeny ? 'DENY' : (w.status ? String(w.status) : 'PASS'),
                        severity: isDeny ? 'critical' : 'pass'
                    });
                }

                // Process ISFW events
                const isfwList = isfwRes.events || [];
                for (const i of isfwList) {
                    const ts = i.timestamp || new Date().toISOString();
                    const tsMs = new Date(ts).getTime();
                    const alertMsg = i.alert ? i.alert.signature : (i.event_type || 'packet');
                    if (i.event_type === 'alert' && tsMs >= fiveMinAgo) isfwAlerts++;

                    const srcIp = i.src_ip || '';
                    const dstIp = i.dest_ip || '';
                    if (srcIp.startsWith('10.77.112.') || dstIp.startsWith('10.77.112.')) activeDmz = true;
                    if (srcIp.startsWith('10.77.113.') || dstIp.startsWith('10.77.113.')) activeInt = true;
                    if (srcIp.startsWith('10.77.114.') || dstIp.startsWith('10.77.114.')) activeDom = true;

                    normalized.push({
                        ts: ts,
                        source: 'ISFW',
                        host: `${srcIp} &rarr; ${dstIp}`,
                        details: alertMsg,
                        verdict: i.alert ? 'ALERT' : 'FLOW',
                        severity: i.alert ? 'notice' : 'pass'
                    });
                }

                // Process AV events
                const avList = avRes.events || [];
                for (const a of avList) {
                    const ts = a.ts || new Date().toISOString();
                    const isDetected = a.action === 'detected';
                    if (isDetected) {
                        avDetections++;
                        activeDmz = true;
                    }
                    normalized.push({
                        ts: ts,
                        source: 'AV',
                        host: 'D-SRV01 (webroot)',
                        details: `${a.signature} &bull; ${a.path}`,
                        verdict: isDetected ? 'DETECTED' : 'CLEAN',
                        severity: isDetected ? 'critical' : 'clean'
                    });
                }

                // Calculate requests/sec through edge
                const dtSec = (now - lastPollTime) / 1000;
                if (dtSec > 0 && previousReqCount > 0) {
                    const rate = Math.max(0, (wafList.length - previousReqCount) / dtSec).toFixed(1);
                    document.getElementById('cnt-rate').textContent = rate;
                }
                previousReqCount = wafList.length;
                lastPollTime = now;

                // Update counters
                document.getElementById('cnt-waf').textContent = wafBlocks;
                document.getElementById('cnt-isfw').textContent = isfwAlerts;
                document.getElementById('cnt-av').textContent = avDetections;

                // Sort descending
                normalized.sort((a, b) => new Date(b.ts).getTime() - new Date(a.ts).getTime());
                allEvents = normalized;

                // Update badges
                document.getElementById('badge-all').textContent = allEvents.length;
                document.getElementById('badge-waf').textContent = wafList.length;
                document.getElementById('badge-isfw').textContent = isfwList.length;
                document.getElementById('badge-av').textContent = avList.length;

                // Update network node lights
                updateNode('node-edge', 'status-edge', activeEdge, 'critical', 'Edge Traffic Active');
                updateNode('node-dmz', 'status-dmz', activeDmz, 'notice', 'DMZ Activity Detected');
                updateNode('node-int', 'status-int', activeInt, 'critical', 'Internal Pivot Flow');
                updateNode('node-dom', 'status-dom', activeDom, 'critical', 'Domain Lateral Movement');

                renderEvents();
                document.getElementById('feed-updated').textContent = `Updated ${new Date().toLocaleTimeString()}`;
            } catch (err) {
                console.error("Poll telemetry error:", err);
            }
        }

        function updateNode(nodeId, statusId, isActive, severity, activeText) {
            const el = document.getElementById(nodeId);
            const statusEl = document.getElementById(statusId);
            if (!el || !statusEl) return;
            el.classList.remove('active-critical', 'active-notice');
            if (isActive) {
                el.classList.add(severity === 'critical' ? 'active-critical' : 'active-notice');
                statusEl.textContent = `Status: ${activeText}`;
                statusEl.style.color = severity === 'critical' ? 'var(--critical)' : 'var(--notice)';
            } else {
                statusEl.textContent = 'Status: Nominal';
                statusEl.style.color = 'var(--text-dim)';
            }
        }

        function renderEvents() {
            const tbody = document.getElementById('events-tbody');
            const filtered = currentFilter === 'all' 
                ? allEvents 
                : allEvents.filter(e => e.source === currentFilter);

            if (filtered.length === 0) {
                tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; color:var(--text-dim); padding:24px;">No ${currentFilter === 'all' ? '' : currentFilter + ' '}events logged yet.</td></tr>`;
                return;
            }

            let rows = '';
            for (const ev of filtered.slice(0, 100)) {
                let tagClass = 'tag-waf';
                if (ev.source === 'ISFW') tagClass = 'tag-isfw';
                if (ev.source === 'AV') tagClass = 'tag-av';

                let verdictClass = 'verdict-pass';
                if (ev.severity === 'critical') verdictClass = 'verdict-deny';
                else if (ev.severity === 'notice') verdictClass = 'verdict-alert';
                else if (ev.severity === 'clean') verdictClass = 'verdict-clean';

                const tsDisplay = ev.ts.replace('T', ' ').replace('Z', '').split('.')[0];

                rows += `<tr>
                    <td style="color:var(--text-dim);">${tsDisplay}</td>
                    <td><span class="${tagClass}">[${ev.source}]</span></td>
                    <td style="color:var(--text);">${ev.host}</td>
                    <td>${ev.details}</td>
                    <td><span class="${verdictClass}">${ev.verdict}</span></td>
                </tr>`;
            }
            tbody.innerHTML = rows;
        }

        pollTelemetry();
        setInterval(pollTelemetry, 2000);
    </script>
</body>
</html>"""
        self.send_response(200)
        self.send_header("Content-Type", "text/html; charset=utf-8")
        self.send_header("Content-Length", str(len(html.encode('utf-8'))))
        self.end_headers()
        self.wfile.write(html.encode('utf-8'))


if __name__ == "__main__":
    os.makedirs(os.path.dirname(os.path.abspath(DB_PATH)), exist_ok=True)
    server = ThreadingHTTPServer(("0.0.0.0", PORT), ScoringHandler)
    print(f"[*] Flag Scoring Server active on http://0.0.0.0:{PORT} (DB: {DB_PATH})")
    server.serve_forever()
