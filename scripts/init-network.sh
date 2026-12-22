#!/usr/bin/env bash
# DARTH OBLIVION — Host Network & Macvlan Isolation Initializer
# Phase 08 (ISFW):
#   - Creates 802.1Q VLAN parents eth0.111-114 for macvlan networks
#   - Keeps gw-edge (10.77.111.1/24) and gw-dmz (10.77.112.1/24) on host for edge-net <-> dmz-net
#   - Configures gw-int (10.77.113.1/32) and gw-dom (10.77.114.1/32) strictly as non-forwarding
#     host-input catcher endpoints (routing transit lookup blackholed; host routes internal-net &
#     domain-net solely via isfw-core at 10.77.112.254)
#   - Loads trimmed host nftables (mgmt-net isolation + egress-deny + catcher input chain)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
RANGE_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"

PARENT_NIC="${PARENT_NIC:-eth0}"

echo "[*] Checking parent NIC '${PARENT_NIC}' for macvlan/VLAN support..."
if ! ip link show "${PARENT_NIC}" >/dev/null 2>&1; then
    echo "[-] Parent NIC ${PARENT_NIC} not found. Creating dummy0 parent..."
    ip link add dummy0 type dummy || true
    ip link set dummy0 up
    PARENT_NIC="dummy0"
fi

ip link set "${PARENT_NIC}" promisc on 2>/dev/null || echo "[!] Warning: promiscuous mode toggle returned non-zero; relying on macvlan bridge mode."
if ip link show "${PARENT_NIC}" | grep -q "PROMISC"; then
    echo "[+] Parent NIC ${PARENT_NIC} supports PROMISC mode."
else
    echo "[!] Parent NIC ${PARENT_NIC} does not report PROMISC flag; using local VLAN sub-interfaces in macvlan bridge mode."
fi

# 1. Create 802.1Q VLAN sub-interfaces on PARENT_NIC for each segment
for vid in 111 112 113 114; do
    vlan_if="${PARENT_NIC}.${vid}"
    if ! ip link show "${vlan_if}" >/dev/null 2>&1; then
        echo "[*] Creating VLAN interface ${vlan_if} (id ${vid})..."
        ip link add link "${PARENT_NIC}" name "${vlan_if}" type vlan id "${vid}" 2>/dev/null || \
        ip link add "${vlan_if}" type dummy
    fi
    ip link set "${vlan_if}" up
done

# 2. Ensure macvlan shims exist:
#   gw-edge & gw-dmz route edge-net <-> dmz-net and deliver host->isfw-core traffic
#   gw-int & gw-dom hold /32 host-catcher IPs only (never route transit packets on the host)
declare -A GW_MAP=(
    ["111"]="gw-edge"
    ["112"]="gw-dmz"
    ["113"]="gw-int"
    ["114"]="gw-dom"
)

for vid in 111 112 113 114; do
    vlan_if="${PARENT_NIC}.${vid}"
    gw_if="${GW_MAP[$vid]}"
    if ! ip link show "${gw_if}" >/dev/null 2>&1; then
        echo "[*] Creating macvlan shim ${gw_if} on ${vlan_if}..."
        ip link add "${gw_if}" link "${vlan_if}" type macvlan mode bridge
    fi
    ip addr flush dev "${gw_if}" 2>/dev/null || true
    if [ "${vid}" = "111" ] || [ "${vid}" = "112" ]; then
        ip addr add "10.77.${vid}.1/24" dev "${gw_if}"
    else
        # /32 noprefixroute prevents kernel from adding 10.77.113.0/24 / 10.77.114.0/24
        # directly to host main routing table — all cross-segment forwarding goes via isfw-core.
        ip addr add "10.77.${vid}.1/32" dev "${gw_if}" noprefixroute
    fi
    ip link set "${gw_if}" up
done

# Disable ICMP redirects on gw-dmz for clean asymmetric edge<->dmz hairpin return
sysctl -w net.ipv4.conf.gw-dmz.send_redirects=0 >/dev/null 2>&1 || true
sysctl -w net.ipv4.conf.all.send_redirects=0 >/dev/null 2>&1 || true

# 3. Lock gw-int / gw-dom against host transit forwarding while keeping L2 local catcher replies intact
ip rule del from 10.77.113.1 table 113 2>/dev/null || true
ip rule del from 10.77.114.1 table 114 2>/dev/null || true
ip rule del iif gw-int blackhole 2>/dev/null || true
ip rule del iif gw-dom blackhole 2>/dev/null || true
ip route flush table 113 2>/dev/null || true
ip route flush table 114 2>/dev/null || true

ip route replace 10.77.113.0/24 dev gw-int scope link table 113
ip route replace 10.77.114.0/24 dev gw-dom scope link table 114
ip rule add priority 100 from 10.77.113.1 table 113
ip rule add priority 101 from 10.77.114.1 table 114
ip rule add priority 110 iif gw-int blackhole
ip rule add priority 111 iif gw-dom blackhole

# Route internal-net & domain-net from edge-net/host explicitly through isfw-core (10.77.112.254)
ip route replace 10.77.113.0/24 via 10.77.112.254 dev gw-dmz
ip route replace 10.77.114.0/24 via 10.77.112.254 dev gw-dmz

# 4. Keep IPv4 forwarding enabled for Docker bridges and edge-net <-> dmz-net -> isfw-core
sysctl -w net.ipv4.ip_forward=1 >/dev/null

# Allow host forwarding specifically between gw-edge <-> gw-dmz after priority -10 nftables hook
# (Docker sets default ip filter FORWARD policy to DROP, which would otherwise silently block
# edge<->dmz and edge->isfw-core before isfw-core can enforce policy).
if command -v iptables >/dev/null 2>&1; then
    iptables -C DOCKER-USER -i gw-edge -o gw-dmz -j ACCEPT 2>/dev/null || iptables -I DOCKER-USER 1 -i gw-edge -o gw-dmz -j ACCEPT
    iptables -C DOCKER-USER -i gw-dmz -o gw-edge -j ACCEPT 2>/dev/null || iptables -I DOCKER-USER 1 -i gw-dmz -o gw-edge -j ACCEPT
fi

# 5. Load host-level nftables isolation ruleset
RULES_FILE="${1:-${RANGE_ROOT}/nftables/segment-isolation.rules}"
if [ -f "${RULES_FILE}" ]; then
    echo "[*] Loading nftables ruleset from ${RULES_FILE}..."
    nft -f "${RULES_FILE}"
    echo "[+] nftables table 'inet darth_oblivion_isolation' active."
else
    echo "[-] Rules file ${RULES_FILE} not found!"
    exit 1
fi

echo "[+] DARTH OBLIVION host network initialization complete (ISFW handoff active)."
