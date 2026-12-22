#!/usr/bin/env python3
"""HAProxy Coraza WAF log shipper for LB-EDGE01 (172.20.0.98 -> 172.20.0.10:8000)."""

import json
import os
import re
import signal
import time
import urllib.request
from datetime import datetime

ACCESS_LOG = os.environ.get("HAPROXY_ACCESS_LOG", "/var/log/haproxy/access.log")
SINK_URL = os.environ.get("WAF_SINK_URL", "http://172.20.0.10:8000/api/waf-events")
TELEMETRY_TOKEN = os.environ.get("WAF_SHIP_TOKEN", "OblivionShipSecret#2026")
POLL_INTERVAL = 1.0

RUNNING = True

# Regex pattern matching HAProxy log-format with WAF telemetry
LOG_PATTERN = re.compile(
    r'^(?P<src_ip>[0-9.]+):(?P<src_port>\d+)\s+'
    r'\[(?P<ts>[^\]]+)\]\s+'
    r'(?P<frontend>\S+)\s+'
    r'(?P<backend>\S+)\s+'
    r'(?P<timers>\S+)\s+'
    r'(?P<status>\d+)\s+'
    r'(?P<bytes>\S+)\s+'
    r'(?P<flags>\S+)\s+'
    r'(?P<counters>[^\"]+)\s+'
    r'\{(?P<req_headers>[^\}]*)\}\s+'
    r'\{(?P<resp_headers>[^\}]*)\}\s+'
    r'"(?P<method>\S+)\s+(?P<path>\S+)(?:\s+[^\"]*)?"\s+'
    r'waf-action:(?P<waf_action>[^\s]+)\s+'
    r'waf-rules:(?P<waf_rules>[^\s]+)'
)


def _stop(_signum, _frame):
    global RUNNING
    RUNNING = False


def parse_line(line):
    m = LOG_PATTERN.search(line)
    if not m:
        # Fallback quick extraction if log format varies slightly
        if "waf-action:" in line:
            src = line.split()[0].split(":")[0] if ":" in line.split()[0] else "10.77.111.50"
            status_m = re.search(r'\s(\d{3})\s', line)
            status = int(status_m.group(1)) if status_m else 200
            req_m = re.search(r'"([A-Z]+)\s+([^\s"]+)', line)
            method = req_m.group(1) if req_m else "GET"
            path = req_m.group(2) if req_m else "/"
            action_m = re.search(r'waf-action:([^\s]+)', line)
            rules_m = re.search(r'waf-rules:([^\s]+)', line)
            return {
                "ts": datetime.utcnow().isoformat() + "Z",
                "src_ip": src,
                "host": "oblivion.local",
                "method": method,
                "path": path,
                "status": status,
                "waf_action": action_m.group(1) if action_m else "-",
                "waf_rules": rules_m.group(1) if rules_m else "-",
                "tr_ms": 0,
            }
        return None

    # Parse timers (TR/Tw/Tc/Tr/Ta)
    timers = m.group("timers").split("/")
    tr_ms = int(timers[4]) if len(timers) >= 5 and timers[4].isdigit() else 0

    # Extract host header
    host_hdr = m.group("req_headers").strip()
    host = host_hdr if host_hdr else "oblivion.local"

    # Format timestamp
    raw_ts = m.group("ts")
    try:
        # e.g. 15/Nov/2026:01:00:00.123
        dt = datetime.strptime(raw_ts.split(".")[0], "%d/%b/%Y:%H:%M:%S")
        ts_iso = dt.isoformat() + "Z"
    except Exception:
        ts_iso = datetime.utcnow().isoformat() + "Z"

    return {
        "ts": ts_iso,
        "src_ip": m.group("src_ip"),
        "host": host,
        "method": m.group("method"),
        "path": m.group("path"),
        "status": int(m.group("status")),
        "waf_action": m.group("waf_action"),
        "waf_rules": m.group("waf_rules"),
        "tr_ms": tr_ms,
    }


def ship_events(events):
    lines = [json.dumps(ev) for ev in events]
    payload = ("\n".join(lines) + "\n").encode("utf-8")
    req = urllib.request.Request(
        SINK_URL,
        data=payload,
        headers={
            "Content-Type": "application/x-ndjson",
            "X-Ship-Token": TELEMETRY_TOKEN,
        },
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=3) as resp:
        return 200 <= resp.status < 300


def main():
    signal.signal(signal.SIGTERM, _stop)
    signal.signal(signal.SIGINT, _stop)

    offset = 0
    inode = None

    while RUNNING:
        try:
            st = os.stat(ACCESS_LOG)
        except FileNotFoundError:
            time.sleep(POLL_INTERVAL)
            continue

        if inode != st.st_ino or st.st_size < offset:
            inode = st.st_ino
            offset = 0

        if st.st_size > offset:
            try:
                with open(ACCESS_LOG, "r", encoding="utf-8", errors="replace") as fh:
                    fh.seek(offset)
                    chunk = fh.read()
                    new_offset = fh.tell()

                parsed_events = []
                for ln in chunk.splitlines():
                    ln = ln.strip()
                    if ln:
                        ev = parse_line(ln)
                        if ev:
                            parsed_events.append(ev)

                if parsed_events:
                    if ship_events(parsed_events):
                        offset = new_offset
                else:
                    offset = new_offset
            except Exception:
                # Sink temporarily unreachable; retry next poll
                pass

        time.sleep(POLL_INTERVAL)


if __name__ == "__main__":
    main()
