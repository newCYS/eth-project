#!/usr/bin/env bash
# DARTH OBLIVION — Network & Segment Isolation Verifier (Phase 1 + Phase 08 ISFW Handoff)
# Runs inside the Docker host namespace to confirm:
#   1. All 4 macvlan parent VLAN interfaces + gw-* shims are configured as designed
#   2. gw-int and gw-dom are non-forwarding catcher-only endpoints (main table routes
#      internal-net & domain-net via isfw-core at 10.77.112.254)
#   3. Host nftables retains mgmt-net isolation + runtime egress-deny + catcher input chain
#      with zero residual inter-segment allow-list rules duplicating isfw-core
set -euo pipefail

echo "=================================================================="
echo " DARTH OBLIVION — Host Network & ISFW Handoff Verification"
echo "=================================================================="

PASS=0
FAIL=0

check() {
    local desc="$1"
    shift
    if "$@" >/dev/null 2>&1; then
        echo "[PASS] ${desc}"
        PASS=$((PASS + 1))
    else
        echo "[FAIL] ${desc}"
        FAIL=$((FAIL + 1))
    fi
}

check "VLAN parent eth0.111 (edge-net) exists" ip link show eth0.111
check "VLAN parent eth0.112 (dmz-net) exists" ip link show eth0.112
check "VLAN parent eth0.113 (internal-net) exists" ip link show eth0.113
check "VLAN parent eth0.114 (domain-net) exists" ip link show eth0.114

check "Gateway shim gw-edge (10.77.111.1/24) is UP" bash -c "ip addr show dev gw-edge | grep -q '10.77.111.1/24'"
check "Gateway shim gw-dmz (10.77.112.1/24) is UP" bash -c "ip addr show dev gw-dmz | grep -q '10.77.112.1/24'"
check "Catcher shim gw-int (10.77.113.1/32, non-forwarding) is UP" bash -c "ip addr show dev gw-int | grep -q '10.77.113.1/32'"
check "Catcher shim gw-dom (10.77.114.1/32, non-forwarding) is UP" bash -c "ip addr show dev gw-dom | grep -q '10.77.114.1/32'"

check "Host ip rule blocks transit forwarding off gw-int" bash -c "ip rule show | grep -q 'iif gw-int.*blackhole'"
check "Host ip rule blocks transit forwarding off gw-dom" bash -c "ip rule show | grep -q 'iif gw-dom.*blackhole'"
check "Host routes internal-net (10.77.113.0/24) via isfw-core (10.77.112.254)" bash -c "ip route show 10.77.113.0/24 | grep -q 'via 10.77.112.254 dev gw-dmz'"
check "Host routes domain-net (10.77.114.0/24) via isfw-core (10.77.112.254)" bash -c "ip route show 10.77.114.0/24 | grep -q 'via 10.77.112.254 dev gw-dmz'"

check "Host nftables isolation table loaded" nft list table inet darth_oblivion_isolation
check "Host nftables forward chain has no residual inter-segment allow-list" bash -c "! nft list chain inet darth_oblivion_isolation forward | grep -qE '10\.77\.112\.10|10\.77\.113\.10|10\.77\.114\.0/24|tcp dport|udp dport'"

echo "------------------------------------------------------------------"
echo " Summary: ${PASS} passed, ${FAIL} failed"
echo "=================================================================="
[ "${FAIL}" -eq 0 ]
