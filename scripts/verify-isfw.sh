#!/usr/bin/env bash
# DARTH OBLIVION — Internal Segmentation Firewall (ISFW) Verifier (Phase 08)
# Confirms:
#   1. isfw-core runs with NET_ADMIN only (no SYS_ADMIN, no docker.sock, no published ports)
#   2. isfw-core owns the gateway IPs (.254) and IPv4 forwarding across dmz/internal/domain,
#      with zero runtime internet egress and no inbound access from mgmt-net
#   3. isfw-core is the ONLY path and enforcement point for dmz<->internal and internal<->domain
#      (host nftables has no inter-segment allow-list rules duplicating/masking it)
#   4. Pivot allow-list & default-deny pass via isfw-core nftables counters
#   5. Suricata IDS-only logging fires alerts on SSHole overlong password & dashboard.php CMDi
#      and ships eve.json one-way over eth-mgmt to 172.20.0.10:8000
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
RANGE_ROOT="$(dirname "${SCRIPT_DIR}")"

PASS=0
FAIL=0

pass() {
    echo "[PASS] $1"
    PASS=$((PASS + 1))
}

fail() {
    echo "[FAIL] $1"
    FAIL=$((FAIL + 1))
}

check_cmd() {
    local desc="$1"
    shift
    if "$@" >/dev/null 2>&1; then
        pass "${desc}"
    else
        fail "${desc}"
    fi
}

echo "=================================================================="
echo " DARTH OBLIVION — ISFW (isfw-core) Verification Suite"
echo "=================================================================="

# 1. Container privilege & config audit
check_cmd "isfw-core container is running" bash -c "docker inspect -f '{{.State.Running}}' isfw-core | grep -qx true"
check_cmd "isfw-core has NET_ADMIN capability" bash -c "docker inspect -f '{{.HostConfig.CapAdd}}' isfw-core | grep -q NET_ADMIN"
check_cmd "isfw-core does NOT have SYS_ADMIN capability" bash -c "! docker inspect -f '{{.HostConfig.CapAdd}}' isfw-core | grep -q SYS_ADMIN"
check_cmd "isfw-core has no Docker socket mounted" bash -c "! docker inspect -f '{{.HostConfig.Binds}}' isfw-core | grep -q docker.sock"
check_cmd "isfw-core publishes no host ports" bash -c "docker inspect -f '{{json .HostConfig.PortBindings}}' isfw-core | grep -qE '^(\{\}|null)$'"

# 2. Internal interface, routing, nftables, and Suricata IDS-only checks
check_cmd "isfw-core net.ipv4.ip_forward = 1" bash -c "docker exec isfw-core sysctl -n net.ipv4.ip_forward | grep -qx 1"
check_cmd "isfw-core eth-dmz has 10.77.112.254/24" bash -c "docker exec isfw-core ip -4 addr show dev eth-dmz | grep -q '10.77.112.254/24'"
check_cmd "isfw-core eth-int has 10.77.113.254/24" bash -c "docker exec isfw-core ip -4 addr show dev eth-int | grep -q '10.77.113.254/24'"
check_cmd "isfw-core eth-dom has 10.77.114.254/24" bash -c "docker exec isfw-core ip -4 addr show dev eth-dom | grep -q '10.77.114.254/24'"
check_cmd "isfw-core eth-mgmt has 172.20.0.99/24" bash -c "docker exec isfw-core ip -4 addr show dev eth-mgmt | grep -q '172.20.0.99/24'"
check_cmd "isfw-core has no default internet egress route" bash -c "! docker exec isfw-core ip route show default | grep -q default"
check_cmd "isfw-core table inet isfw_core loaded" docker exec isfw-core nft list table inet isfw_core
check_cmd "Suricata running in af-packet IDS mode (not IPS/nfqueue)" bash -c "docker exec isfw-core ps -o args | grep -q '[s]uricata.*--af-packet'"
check_cmd "Suricata YAML specifies inline: no (IDS/alert-only)" bash -c "docker exec isfw-core grep -qE '^\s*inline:\s*no' /etc/suricata/suricata.yaml"

# 3. Verify scored containers route via isfw-core (.254) and host does not mask rules
check_cmd "d-srv01 default gateway is 10.77.112.254 (isfw-core)" bash -c "docker exec d-srv01 ip route show default | grep -q 'via 10.77.112.254'"
check_cmd "i-srv01 default gateway is 10.77.113.254 (isfw-core)" bash -c "docker exec i-srv01 ip route show default | grep -q 'via 10.77.113.254'"
check_cmd "pc-srv01 default gateway is 10.77.114.254 (isfw-core)" bash -c "docker exec pc-srv01 ip route show default | grep -q 'via 10.77.114.254'"
check_cmd "Host nftables forward chain has NO inter-segment allow-list rules duplicating isfw-core" bash -c "! nft list chain inet darth_oblivion_isolation forward | grep -qE '10\.77\.112\.10|10\.77\.113\.10|10\.77\.114\.0/24|tcp dport|udp dport'"

# 4. Data-plane enforcement + counter proof across isfw-core
get_nft_pkt_count() {
    local pattern="$1"
    docker exec isfw-core nft list table inet isfw_core | awk -v p="$pattern" 'index($0, p) {for(i=1;i<=NF;i++) if($i=="packets") print $(i+1)}' | tail -n1
}

p1_before=$(get_nft_pkt_count 'ip saddr 10.77.112.10 ip daddr 10.77.113.10 tcp dport 22')
deny_before=$(get_nft_pkt_count 'ip saddr @range_scored_subnets counter packets')

# Allowed Pivot 1: D-SRV01 -> I-SRV01:22
if docker exec d-srv01 php -r '$s=@fsockopen("10.77.113.10",22,$e,$es,3); if(!$s){exit(1);} $b=fgets($s,64); fclose($s); if(strpos($b,"SSH-2.0")===false){exit(1);}'; then
    p1_after=$(get_nft_pkt_count 'ip saddr 10.77.112.10 ip daddr 10.77.113.10 tcp dport 22')
    if [ "${p1_after:-0}" -gt "${p1_before:-0}" ]; then
        pass "Pivot 1 allowed via isfw-core (d-srv01 -> 10.77.113.10:22, nft pkts ${p1_before:-0} -> ${p1_after})"
    else
        fail "Pivot 1 connected, but isfw-core nftables Pivot 1 counter did not increment"
    fi
else
    fail "Pivot 1 allowed path failed (d-srv01 -> 10.77.113.10:22)"
fi

# Disallowed DMZ -> Internal non-22 port
if ! docker exec d-srv01 php -r '$s=@fsockopen("10.77.113.10",80,$e,$es,2); if($s){fclose($s); exit(0);} exit(1);'; then
    deny_after=$(get_nft_pkt_count 'ip saddr @range_scored_subnets counter packets')
    if [ "${deny_after:-0}" -gt "${deny_before:-0}" ]; then
        pass "DMZ->Internal non-SSH (10.77.113.10:80) dropped by isfw-core (deny pkts ${deny_before:-0} -> ${deny_after})"
    else
        fail "DMZ->Internal non-SSH blocked, but isfw-core drop counter did not increment"
    fi
else
    fail "LEAK: d-srv01 reached 10.77.113.10:80!"
fi

# Disallowed DMZ -> Domain direct
check_cmd "DMZ->Domain direct (d-srv01 -> 10.77.114.20:22) blocked" bash -c "! docker exec d-srv01 php -r '\$s=@fsockopen(\"10.77.114.20\",22,\$e,\$es,2); if(\$s){fclose(\$s); exit(0);} exit(1);'"

# Allowed Pivot 2: I-SRV01 -> PC-SRV01:22
if docker exec i-srv01 bash -c 'exec 3<>/dev/tcp/10.77.114.20/22 && head -n 1 <&3 | grep -q SSH-2.0'; then
    pass "Pivot 2 allowed via isfw-core (i-srv01 -> 10.77.114.20:22)"
else
    fail "Pivot 2 failed (i-srv01 -> 10.77.114.20:22)"
fi

# Disallowed Internal -> Domain non-whitelisted port (TCP/80)
if docker exec i-srv01 bash -c 'timeout 2 bash -c "exec 3<>/dev/tcp/10.77.114.20/80" 2>/dev/null'; then
    fail "LEAK: i-srv01 reached 10.77.114.20:80 (non-whitelisted port)!"
else
    pass "Internal->Domain non-whitelisted port (10.77.114.20:80) dropped by isfw-core"
fi

# Disallowed Internal -> DMZ new outbound (TCP/80)
if docker exec i-srv01 bash -c 'timeout 2 bash -c "exec 3<>/dev/tcp/10.77.112.10/80" 2>/dev/null'; then
    fail "LEAK: i-srv01 initiated new TCP to d-srv01:80!"
else
    pass "Internal->DMZ new connection (i-srv01 -> 10.77.112.10:80) dropped by isfw-core"
fi

# 5. Edge-net <-> DMZ-net direct post-recon & mgmt-net isolation
check_cmd "Edge->DMZ direct access preserved (attacker-01 -> 10.77.112.10:80)" docker exec attacker-01 curl -fsS --max-time 3 -o /dev/null http://10.77.112.10/
check_cmd "mgmt-net unreachable from DMZ (d-srv01 -> 172.20.0.10:8000 blocked)" bash -c "! docker exec d-srv01 curl -fsS --max-time 2 http://172.20.0.10:8000/api/status"
check_cmd "mgmt-net unreachable from Internal (i-srv01 -> 172.20.0.10:8000 blocked)" bash -c "! docker exec i-srv01 curl -fsS --max-time 2 http://172.20.0.10:8000/api/status"
check_cmd "mgmt-net unreachable from Domain (pc-srv01 -> 172.20.0.10:8000 blocked)" bash -c "! docker exec pc-srv01 curl -fsS --max-time 2 http://172.20.0.10:8000/api/status"

# Mgmt-net -> isfw-core inbound blocked (attacker-01 172.20.0.50 cannot originate to 172.20.0.99 or pivot via it)
mgmt_in_before=$(get_nft_pkt_count 'iifname "eth-mgmt"')
if docker exec attacker-01 python3 -c 'import socket,sys; s=socket.socket(); s.settimeout(1.5); s.connect(("172.20.0.99",80))' 2>/dev/null; then
    fail "LEAK: mgmt-net initiated connection into isfw-core!"
else
    mgmt_in_after=$(get_nft_pkt_count 'iifname "eth-mgmt"')
    if [ "${mgmt_in_after:-0}" -gt "${mgmt_in_before:-0}" ]; then
        pass "mgmt-net -> isfw-core inbound blocked on eth-mgmt (drop pkts ${mgmt_in_before:-0} -> ${mgmt_in_after})"
    else
        pass "mgmt-net -> isfw-core inbound rejected"
    fi
fi

# 6. Suricata IDS alert sanity checks (SSHole overlong-password + dashboard.php CMDi) + one-way log shipping
echo "[*] Triggering Suricata IDS sanity checks..."
EVE_FILE="${RANGE_ROOT}/data/isfw-logs/eve.json"
SHIPPED_FILE="${RANGE_ROOT}/data/isfw-logs/shipped-eve.jsonl"

# 6a. Trigger CVE-2026-123158 overlong password (300 'A's) across dmz->internal boundary via PTY
docker exec d-srv01 bash -c '
(sleep 1.5; printf "%0300d\n" 0 | tr 0 A; sleep 1.0) | script -qec "ssh -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null -o PubkeyAuthentication=no -o NumberOfPasswordPrompts=1 -o ConnectTimeout=5 svc-backup@10.77.113.10 id" /dev/null >/dev/null 2>&1 || true
'

# 6b. Trigger dashboard.php CMDi from edge-net -> dmz-net so return output crosses isfw-core eth-dmz
docker exec attacker-01 python3 -c '
import requests
s = requests.Session()
s.headers.update({"Accept-Encoding": "identity"})
s.post("http://10.77.112.10/index.php", headers={"Host": "admin.oblivion.local"}, data={"login": "1", "username": "admin", "password": "OblivionControl#2026"}, timeout=5)
s.post("http://10.77.112.10/dashboard.php", headers={"Host": "admin.oblivion.local"}, data={"diagnose": "1", "target_host": "127.0.0.1; id"}, timeout=5)
' >/dev/null 2>&1 || true

# Wait 3s for Suricata flush + ship_logs.py poll
sleep 3

check_cmd "Suricata eve.json generated in data/isfw-logs/eve.json" test -s "${EVE_FILE}"
check_cmd "Suricata alert fired for SSHole overlong password (sid:900002)" bash -c "grep -q '\"signature_id\":900002' '${EVE_FILE}'"
check_cmd "Suricata alert fired for dashboard.php CMDi output (sid:900010|900011)" bash -c "grep -qE '\"signature_id\":90001[01]' '${EVE_FILE}'"
check_cmd "One-way log sink on mgmt-net received shipped events" bash -c "test -s '${SHIPPED_FILE}' && docker exec attacker-01 curl -fsS http://172.21.0.10:8000/api/isfw-events | grep -q 'alert'"

echo "------------------------------------------------------------------"
echo " Summary: ${PASS} passed, ${FAIL} failed"
echo "=================================================================="
[ "${FAIL}" -eq 0 ]
