#!/bin/sh
set -eu

# 1. Apply perimeter nftables firewall on LB-EDGE01
if [ -f /etc/nftables/edge-fw.rules ]; then
    echo "[*] Loading LB-EDGE01 perimeter firewall (nftables)..."
    nft -f /etc/nftables/edge-fw.rules 2>/dev/null || echo "[-] Warning: nftables failed to load (check NET_ADMIN capability)" >&2
fi

# 2. Start Coraza SPOA daemon
/usr/local/bin/coraza-spoa --config /etc/coraza-spoa/coraza-spoa.yaml &
SPOA_PID=$!

# Wait briefly until SPOA TCP listener is accepting connections before starting HAProxy health checks
i=0
while [ "$i" -lt 30 ]; do
    if nc -z 127.0.0.1 9000 >/dev/null 2>&1; then
        break
    fi
    i=$((i + 1))
    sleep 0.2
done

# 3. Ensure log directory and access log exist
mkdir -p /var/log/haproxy
touch /var/log/haproxy/access.log

# 4. Start WAF log shipper (eth-mgmt -> mgmt/flag-api:8000)
python3 /usr/local/bin/ship_waf_logs.py &
SHIP_PID=$!

cleanup() {
    echo "[*] Stopping LB-EDGE01 services..."
    [ -n "${HAPROXY_PID:-}" ] && kill -TERM "$HAPROXY_PID" 2>/dev/null || true
    [ -n "${SHIP_PID:-}" ] && kill -TERM "$SHIP_PID" 2>/dev/null || true
    kill -TERM "$SPOA_PID" 2>/dev/null || true
    wait || true
}
trap cleanup TERM INT

# 5. Start HAProxy teeing stdout into access.log for real-time telemetry shipping
haproxy -W -db -f /usr/local/etc/haproxy/haproxy.cfg 2>&1 | tee -a /var/log/haproxy/access.log &
HAPROXY_PID=$!

wait "$HAPROXY_PID"
cleanup
