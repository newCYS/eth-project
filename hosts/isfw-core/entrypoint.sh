#!/bin/sh
set -eu

rename_and_set_ip() {
    prefix="$1"
    target_name="$2"
    target_cidr="$3"

    if ip link show "$target_name" >/dev/null 2>&1; then
        old_dev="$target_name"
    else
        old_dev=$(ip -o -4 addr show | awk -v p="$prefix" '$4 ~ ("^" p) {print $2; exit}')
    fi

    if [ -z "$old_dev" ]; then
        echo "[-] Interface matching ${prefix} not found!" >&2
        exit 1
    fi

    if [ "$old_dev" != "$target_name" ]; then
        ip link set dev "$old_dev" down
        ip link set dev "$old_dev" name "$target_name"
    fi

    ip link set dev "$target_name" up
    ip addr flush dev "$target_name"
    ip addr add "$target_cidr" dev "$target_name"
}

echo "[*] Configuring ISFW-CORE zone-boundary interfaces..."
rename_and_set_ip "10\\.77\\.112\\." "eth-dmz"  "10.77.112.254/24"
rename_and_set_ip "10\\.77\\.113\\." "eth-int"  "10.77.113.254/24"
rename_and_set_ip "10\\.77\\.114\\." "eth-dom"  "10.77.114.254/24"
rename_and_set_ip "172\\.20\\.0\\."  "eth-mgmt" "172.20.0.99/24"

echo "[*] Verifying IPv4 forwarding and hardening routes (no runtime internet egress)..."
if [ "$(cat /proc/sys/net/ipv4/ip_forward)" != "1" ]; then
    sysctl -w net.ipv4.ip_forward=1 >/dev/null
fi
sysctl -w net.ipv4.conf.all.send_redirects=0 >/dev/null 2>&1 || true
sysctl -w net.ipv4.conf.eth-dmz.send_redirects=0 >/dev/null 2>&1 || true
sysctl -w net.ipv4.conf.eth-int.send_redirects=0 >/dev/null 2>&1 || true
sysctl -w net.ipv4.conf.eth-dom.send_redirects=0 >/dev/null 2>&1 || true

ip route del default >/dev/null 2>&1 || true
ip route replace 10.77.111.0/24 via 10.77.112.1 dev eth-dmz

echo "[*] Loading ISFW-CORE nftables segmentation ruleset..."
nft -f /etc/nftables/isfw.rules

echo "[*] Sending gratuitous ARP replies on zone-boundary interfaces..."
python3 - <<'PYEOF'
import fcntl, socket, struct

def send_garp(iface, ip_str):
    try:
        s = socket.socket(socket.AF_PACKET, socket.SOCK_RAW, socket.htons(0x0806))
        s.bind((iface, 0))
        mac = fcntl.ioctl(s.fileno(), 0x8927, struct.pack("256s", iface.encode()))[18:24]
        ip_b = socket.inet_aton(ip_str)
        bcast = b"\xff" * 6
        eth = bcast + mac + struct.pack("!H", 0x0806)
        arp = struct.pack("!HHBBH", 1, 0x0800, 6, 4, 2) + mac + ip_b + bcast + ip_b
        for _ in range(2):
            s.send(eth + arp)
        s.close()
    except Exception:
        pass

for ifn, ip in [("eth-dmz", "10.77.112.254"), ("eth-int", "10.77.113.254"), ("eth-dom", "10.77.114.254")]:
    send_garp(ifn, ip)
PYEOF

mkdir -p /var/log/suricata /var/run/suricata
rm -f /var/run/suricata.pid

echo "[*] Starting one-way Suricata eve.json log shipper (eth-mgmt -> 172.20.0.10:8000)..."
python3 /usr/local/bin/ship_logs.py &
SHIP_PID=$!

echo "[*] Starting Suricata in IDS/alert-only af-packet mode (eth-dmz, eth-int, eth-dom)..."
suricata -c /etc/suricata/suricata.yaml --af-packet -D --pidfile /var/run/suricata.pid

sleep 1
SURI_PID=$(cat /var/run/suricata.pid 2>/dev/null || true)

cleanup() {
    echo "[*] Stopping ISFW-CORE daemons..."
    [ -n "${SURI_PID:-}" ] && kill -TERM "$SURI_PID" 2>/dev/null || true
    kill -TERM "$SHIP_PID" 2>/dev/null || true
    wait || true
}
trap cleanup TERM INT

while [ -n "${SURI_PID:-}" ] && kill -0 "$SURI_PID" 2>/dev/null; do
    sleep 2
done

cleanup
exit 1
