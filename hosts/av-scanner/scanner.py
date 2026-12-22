#!/usr/bin/env python3
"""Lightweight Antivirus & File Integrity Scanner for D-SRV01 webroot."""

import hashlib
import json
import os
import re
import signal
import sys
import time
import urllib.request
from datetime import datetime

SCAN_DIR = os.environ.get("SCAN_DIR", "/scandir/webroot")
LOG_FILE = os.environ.get("AV_LOG_FILE", "/var/log/av/scan.log")
SINK_URL = os.environ.get("LOG_SINK_URL", "http://172.20.0.10:8000/api/av-events")
SHIP_TOKEN = os.environ.get("AV_SHIP_TOKEN", "OblivionShipSecret#2026")
SCAN_INTERVAL = float(os.environ.get("SCAN_INTERVAL", "5.0"))

RUNNING = True

# Known built-in project files to baseline
KNOWN_BASELINE = {
    "admin/dashboard.php",
    "admin/index.php",
    "admin/logout.php",
    "dev/img.php",
    "dev/index.php",
    "dev/placeholder.svg",
    "dev/robots.txt",
    "www/cart.php",
    "www/checkout.php",
    "www/confirmation.php",
    "www/db.php",
    "www/index.php",
    "www/product.php",
}

SIGNATURES = [
    (re.compile(r"X5O!P%@AP\[4\\PZX54\(P\^\)7CC\)7\}\$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!\$H\+H\*"), "EICAR.StandardAntivirusTestFile"),
    (re.compile(r"<\?php\s+.*?(?:eval|system|shell_exec|passthru|exec|popen|proc_open)\s*\(", re.I | re.S), "PHP.Webshell.ArbitraryExecution"),
    (re.compile(r"(?:c99shell|r57shell|b374k|wso_version|FilesMan)", re.I), "PHP.Webshell.KnownTool"),
    (re.compile(r"base64_decode\s*\(\s*['\"][A-Za-z0-9+/=]{40,}['\"]\s*\)", re.I), "PHP.ObfuscatedPayload.Base64"),
    (re.compile(r"/dev/tcp/\d+\.\d+\.\d+\.\d+/\d+"), "Linux.Backdoor.ReverseShell.DevTcp"),
    (re.compile(r"(?:nc|netcat)\s+-[le]\s+/bin/"), "Linux.Backdoor.ReverseShell.Netcat"),
    (re.compile(r"CVE-2021-3156|baron-samedit|libnss_"), "Linux.Exploit.BaronSameditArtifact"),
]


def _stop(_signum, _frame):
    global RUNNING
    RUNNING = False


def ship_event(event_obj):
    try:
        payload = (json.dumps(event_obj) + "\n").encode("utf-8")
        req = urllib.request.Request(
            SINK_URL,
            data=payload,
            headers={
                "Content-Type": "application/x-ndjson",
                "X-Ship-Token": SHIP_TOKEN,
            },
            method="POST",
        )
        with urllib.request.urlopen(req, timeout=3) as resp:
            return 200 <= resp.status < 300
    except Exception:
        return False


def log_event(event_obj):
    os.makedirs(os.path.dirname(LOG_FILE), exist_ok=True)
    with open(LOG_FILE, "a", encoding="utf-8") as fh:
        fh.write(f"[{event_obj['ts']}] [{event_obj['action'].upper()}] {event_obj['signature']} - {event_obj['path']}\n")


def scan_file(fpath, rel_path):
    try:
        with open(fpath, "rb") as fh:
            content = fh.read()
    except Exception:
        return None

    # Check for EICAR string in raw bytes
    if b"EICAR-STANDARD-ANTIVIRUS-TEST-FILE" in content:
        return "EICAR.StandardAntivirusTestFile"

    # Decode text for pattern evaluation
    text = content.decode("utf-8", errors="ignore")

    # If file is not in known baseline, any executable script is heavily scrutinized
    is_new = rel_path not in KNOWN_BASELINE

    for regex, sig_name in SIGNATURES:
        if regex.search(text):
            # If in known baseline, skip built-in system usages (e.g. ping in dashboard.php)
            if not is_new and sig_name == "PHP.Webshell.ArbitraryExecution" and "dashboard.php" in rel_path:
                continue
            return sig_name

    # Flag un-baselined executable scripts
    if is_new and (rel_path.endswith(".php") or rel_path.endswith(".sh") or rel_path.endswith(".py") or rel_path.endswith(".so")):
        return "Heuristic.SuspiciousUploadedScript"

    return None


def main():
    signal.signal(signal.SIGTERM, _stop)
    signal.signal(signal.SIGINT, _stop)

    print(f"[*] AV Scanner started. Monitoring {SCAN_DIR}...")
    seen_detections = set()
    scan_count = 0

    while RUNNING:
        scan_count += 1
        detections_this_round = 0

        if os.path.exists(SCAN_DIR):
            for root, _, files in os.walk(SCAN_DIR):
                for fname in files:
                    full_p = os.path.join(root, fname)
                    rel_p = os.path.relpath(full_p, SCAN_DIR).replace("\\", "/")

                    sig = scan_file(full_p, rel_p)
                    if sig:
                        detections_this_round += 1
                        det_key = f"{rel_p}:{sig}"
                        if det_key not in seen_detections:
                            seen_detections.add(det_key)
                            ev = {
                                "ts": datetime.utcnow().isoformat() + "Z",
                                "path": f"/var/www/html/{rel_p}",
                                "signature": sig,
                                "action": "detected",
                            }
                            print(f"[!] THREAT DETECTED: {sig} in {ev['path']}")
                            log_event(ev)
                            ship_event(ev)

        # Periodic clean status report every 6 rounds (approx 30s) if nothing new detected
        if detections_this_round == 0 and scan_count % 6 == 0:
            ev = {
                "ts": datetime.utcnow().isoformat() + "Z",
                "path": "/var/www/html",
                "signature": "Heuristic.IntegrityClean",
                "action": "clean",
            }
            log_event(ev)
            ship_event(ev)

        time.sleep(SCAN_INTERVAL)


if __name__ == "__main__":
    main()
