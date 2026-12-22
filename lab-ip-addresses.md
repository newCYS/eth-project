# DARTH OBLIVION — IP Address Reference

## Attacker

| Node | Segment | Address |
|---|---|---|
| Kali host (your workstation, WSL) | edge-net | `10.77.111.1` |
| Kali host | dmz-net | `10.77.112.1` |
| Kali host | internal-net (catcher only) | `10.77.113.1` |
| Kali host | domain-net (catcher only) | `10.77.114.1` |
| attacker-01 (in-range console) | edge-net | `10.77.111.50` |
| attacker-01 | player-net | `172.21.0.50` |

Reverse-shell / file-transfer catchers: target → `10.77.<segment>.1` on TCP `4444-4454`.

## Targets

| Node | Segment | Address | Services |
|---|---|---|---|
| LB-EDGE01 | edge-net | `10.77.111.10` | HTTP 80 / HTTPS 443 |
| LB-EDGE01 | dmz-net | `10.77.112.5` | HAProxy → D-SRV01 |
| LB-EDGE01 | mgmt-net | `172.20.0.98` | WAF log shipping |
| D-SRV01 | dmz-net | `10.77.112.10` | HTTP 80 |
| ISFW-CORE | dmz-net | `10.77.112.253` | firewall / IDS |
| ISFW-CORE | internal-net | `10.77.113.253` | firewall / IDS |
| ISFW-CORE | domain-net | `10.77.114.253` | firewall / IDS |
| ISFW-CORE | mgmt-net | `172.20.0.99` | Suricata log shipping |
| I-SRV01 | internal-net | `10.77.113.10` | SSH 22 |
| PC-SRV01 | domain-net | `10.77.114.20` | SSH 22 |
| DC-SRV01 | domain-net | `10.77.114.10` | DNS 53, Kerberos 88, RPC, LDAP 389/636, SMB 445 |
| AV-SCANNER | mgmt-net | `172.20.0.97` | webroot scanner |
| FLAG-API | player-net | `172.21.0.10` | scoring API `:8000` |
| FLAG-API | mgmt-net | `172.20.0.10` | telemetry ingestion |
| FLAG-API | host | `127.0.0.1:8000` | scoreboard / dashboard from Windows |

## Subnets

| Segment | Subnet |
|---|---|
| edge-net | `10.77.111.0/24` |
| dmz-net | `10.77.112.0/24` |
| internal-net | `10.77.113.0/24` |
| domain-net | `10.77.114.0/24` |
| mgmt-net | `172.20.0.0/24` |
| player-net | `172.21.0.0/24` |

## Hostnames

| Name | Resolves to |
|---|---|
| `oblivion.local`, `www.oblivion.local`, `dev.oblivion.local`, `admin.oblivion.local` | `10.77.111.10` (LB-EDGE01) |
| `dc-srv01.oblivion.local` | `10.77.114.10` |
| `pc-srv01.oblivion.local` | `10.77.114.20` |
