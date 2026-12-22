#!/usr/bin/env python3
"""Lightweight one-way Suricata eve.json log shipper over eth-mgmt (172.20.0.99 -> 172.20.0.10:8000)."""

import os
import signal
import time
import urllib.request

EVE_PATH = os.environ.get("EVE_LOG_PATH", "/var/log/suricata/eve.json")
SINK_URL = os.environ.get("LOG_SINK_URL", "http://172.20.0.10:8000/api/isfw-events")
TELEMETRY_TOKEN = os.environ.get("ISFW_SHIP_TOKEN", "OblivionShipSecret#2026")
POLL_INTERVAL = 1.0

RUNNING = True


def _stop(_signum, _frame):
    global RUNNING
    RUNNING = False


def ship_batch(lines):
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
            st = os.stat(EVE_PATH)
        except FileNotFoundError:
            time.sleep(POLL_INTERVAL)
            continue

        if inode != st.st_ino or st.st_size < offset:
            inode = st.st_ino
            offset = 0

        if st.st_size > offset:
            try:
                with open(EVE_PATH, "r", encoding="utf-8", errors="replace") as fh:
                    fh.seek(offset)
                    chunk = fh.read()
                    new_offset = fh.tell()
                lines = [ln for ln in chunk.splitlines() if ln.strip()]
                if lines:
                    if ship_batch(lines):
                        offset = new_offset
                else:
                    offset = new_offset
            except Exception:
                # Sink temporarily unreachable; retry next poll without advancing offset.
                pass

        time.sleep(POLL_INTERVAL)


if __name__ == "__main__":
    main()
