#!/usr/bin/env bash
# DARTH OBLIVION — Master Startup & Web Integration Script
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
RANGE_ROOT="$(dirname "${SCRIPT_DIR}")"
cd "${RANGE_ROOT}"

echo "=================================================================="
echo " [1/4] Initializing Network Segments & nftables Firewall..."
echo "=================================================================="
bash "${SCRIPT_DIR}/init-network.sh" "${RANGE_ROOT}/nftables/segment-isolation.rules"

echo ""
echo "=================================================================="
echo " [2/4] Initializing Cryptographic Flags & SQLite Scoring DB..."
echo "=================================================================="
python3 "${RANGE_ROOT}/mgmt/flag-api/generate.py" \
    --db "${RANGE_ROOT}/data/scoring.db" \
    --out "${RANGE_ROOT}/secrets/flags"

echo ""
echo "=================================================================="
echo " [3/4] Building & Launching Range Containers (Vulnerable Profile)..."
echo "=================================================================="
docker compose --profile vulnerable up -d --build

echo ""
echo "=================================================================="
echo " [4/4] Configuring Kali Linux Host Resolution..."
echo "=================================================================="
sed -i '/oblivion.local/d' /etc/hosts 2>/dev/null || true
echo "10.77.111.10 oblivion.local www.oblivion.local dev.oblivion.local admin.oblivion.local" >> /etc/hosts 2>/dev/null || true
echo "[+] Added 10.77.111.10 oblivion.local hosts entries to /etc/hosts"

echo ""
echo "=================================================================="
echo " DARTH OBLIVION IS READY FOR SOLVING FROM KALI LINUX"
echo "=================================================================="
echo " Telemetry & Scoring Website : http://localhost:8000 (or http://172.20.0.10:8000)"
echo " Initial Attack Target (Edge): 10.77.111.10"
echo " Virtual Host URLs           : http://www.oblivion.local"
echo "                               http://dev.oblivion.local"
echo "                               http://admin.oblivion.local"
echo "=================================================================="
