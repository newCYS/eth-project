# DARTH OBLIVION — Range Runbook & Reset Guide

## Range Topology & Addressing

| Node | Segment | IP | Intended Vulnerability / Role |
|---|---|---|---|
| `LB-EDGE01` | `edge-net`, `dmz-net`, `mgmt-net` | `10.77.111.10`, `10.77.112.5`, `172.20.0.98` | HAProxy TLS termination (curves `X25519MLKEM768:X25519:P-256`), Coraza SPOE WAF (CRS PL1), Edge Firewall (`edge-fw.rules`), WAF log shipper |
| `D-SRV01` | `dmz-net` | `10.77.112.10` | Double-encoding LFI (`dev.`), Newline OS Command Injection (`admin.`), Sudo Baron Samedit (CVE-2021-3156 local root) |
| `ISFW-CORE` | `dmz-net`, `internal-net`, `domain-net`, `mgmt-net` | `10.77.112.253`, `10.77.113.253`, `10.77.114.253`, `172.20.0.99` | nftables strict inter-segment firewall, Suricata 7 IDS, real-time eve.json shipper |
| `I-SRV01` | `internal-net` | `10.77.113.10` | **CVE-2026-123158** (SSHole overlong auth on musl account with unusable shadow hash `*`), sudo backup privesc |
| `I-SRV01-patched` | `internal-net` | `10.77.113.10` | Blue-team comparison profile (stock OpenSSH 9.3_p2-r4, auth bypass rejected) |
| `AV-SCANNER` | `mgmt-net` | `172.20.0.97` | File integrity / malware signature scanner monitoring D-SRV01 webroot, telemetry shipper |
| `PC-SRV01` | `domain-net` | `10.77.114.20` | Domain member foothold (`domain-user`), enumeration pivot (BloodHound / LDAP) |
| `DC-SRV01` | `domain-net` | `10.77.114.10` | Samba 4 Active Directory DC (`OBLIVION.LOCAL`), BloodHound graph abuse: Kerberoasting (`svc-sql`), ACL abuse (`Helpdesk-L1` -> `svc-backup-agent`, `SQL-Admins` -> `svc-dcsync-agent`), DCSync & Pass-the-Hash |
| `ATTACKER-01` | `edge-net`, `player-net` | `10.77.111.50`, `172.21.0.50` | Offensive operations console (preloaded with impacket, bloodhound-python, AD speedrun suite) |
| `FLAG-API` | `player-net`, `mgmt-net` | `172.21.0.10`, `172.20.0.10` | Telemetry & Flag Submission Engine (Web UI on `:8000`, `/scoreboard`, `/dashboard`) |

---

## 1. Initial Host Network Setup (One-time or after host reboot)
```bash
sudo bash scripts/init-network.sh /path/to/nftables/segment-isolation.rules
sudo bash scripts/verify-network.sh
```

## 2. Generating / Rotating Range Flags
```bash
# Idempotent init (no-op if already generated):
python3 mgmt/flag-api/generate.py --db ./data/scoring.db --out ./secrets/flags

# Force re-generation / rotation:
python3 mgmt/flag-api/generate.py --db ./data/scoring.db --out ./secrets/flags --rotate
```

## 3. Starting the Range (Vulnerable Profile)
```bash
docker compose --profile vulnerable up -d --build
```

## 4. Toggling to Blue-Team Patched Profile
```bash
# Stop vulnerable internal host and start patched variant
docker compose --profile vulnerable stop i-srv01
docker compose --profile patched up -d --build i-srv01-patched
```

## 5. Clean Range Teardown & Reset
```bash
docker compose --profile vulnerable --profile patched down -v --remove-orphans
rm -rf ./data/*.db ./secrets/flags/*
python3 mgmt/flag-api/generate.py --db ./data/scoring.db --out ./secrets/flags
docker compose --profile vulnerable up -d
```
