# DARTH: OBLIVION v2 🪐

[![CTF Architecture](https://img.shields.io/badge/CTF-Multi--Tier%20Hard%20Range-red.svg)](#)
[![Flag System](https://img.shields.io/badge/Flags-10%20Stages%20%7C%201500%20Pts-blue.svg)](#)
[![Active Directory](https://img.shields.io/badge/Active%20Directory-Samba%204%20BloodHound%20%7C%20DCSync-green.svg)](#)
[![Defenses](https://img.shields.io/badge/Defenses-Coraza%20WAF%20%2B%20Suricata%20IDS%20%2B%20Edge%20FW%20%2B%20AV-orange.svg)](#)
[![Automated Verification](https://img.shields.io/badge/Automated%20Verification-26%2F26%20Checks%20Passed-brightgreen.svg)](#)

> **DARTH: OBLIVION** is an enterprise-grade, multi-tier adversarial cyber range designed for advanced penetration testers, red teamers, and CTF competitors. Built from scratch with zero shortcuts, it enforces strictly segmented physical/network firewalls, stateful Web Application Firewalls with double-decoding evasion, an internal segmentation firewall with Suricata 7 IDS, an antivirus/file-integrity monitoring agent, kernel/heap memory corruption primitives, modern zero-day authentication bypasses, and a fully weaponized Active Directory attack graph culminating in DCSync.

---

## 🏛 Range Architecture & Attack Topology

The environment models a defense-in-depth enterprise perimeter transitioning from a DMZ edge firewall and load balancer down to an isolated Active Directory Tier-0 domain controller, monitored by a dedicated management telemetry plane.

```mermaid
flowchart TD
    Attacker(["🎯 ATTACKER-01<br/>172.21.0.50 (Player Plane)<br/>10.77.111.50 (Edge Net)"])

    subgraph EdgePerimeter ["Perimeter / Edge Tier"]
        LB["🛡 LB-EDGE01 (10.77.111.10 / 10.77.112.5)<br/>• HAProxy 2.9 TLS & SPOE<br/>• Coraza WAF (OWASP CRS PL1)<br/>• Edge Firewall (nftables rate-limiting)"]
    end

    subgraph DMZTier ["DMZ Subnet (10.77.112.0/24)"]
        DSRV["💻 D-SRV01 (Web Server - 10.77.112.10)<br/>• Hardware Storefront & Dev/Admin Portals<br/>• Double-Encoding LFI Bypass (Flag 1 Creds)<br/>• Newline OS Command Injection (Flag 1)<br/>• Sudo Baron Samedit CVE-2021-3156 (Flag 2)"]
    end

    subgraph FirewallCore ["Segmentation & Packet Inspection"]
        ISFW["🔥 ISFW-CORE (10.77.112.253 / 113.253 / 114.253)<br/>• nftables Strict Inter-VLAN Ruleset<br/>• Suricata 7 IDS Core"]
    end

    subgraph InternalTier ["Internal Subnet (10.77.113.0/24)"]
        ISRV["🖥 I-SRV01 (Internal Jump - 10.77.113.10)<br/>• CVE-2026-123158 'SSHole' (Flag 3)<br/>• Sudoers oblivion-backup PrivEsc (Flag 4)"]
    end

    subgraph DomainTier ["Tier-0 Domain Subnet (10.77.114.0/24)"]
        PCSRV["💻 PC-SRV01 (Domain Member - 10.77.114.20)<br/>• Linux Domain Foothold (Flag 5)"]
        DCSRV["🏰 DC-SRV01 (Domain Controller - 10.77.114.10)<br/>OBLIVION.LOCAL<br/>• BloodHound / SYSVOL Recon (Flag 6)<br/>• Kerberoasting MSSQL SPN (Flag 7)<br/>• ACL ForceChangePassword (Flag 8)<br/>• ACL GenericAll Tier-0 (Flag 9)<br/>• DRSUAPI DCSync + PtH (Flag 10)"]
    end

    subgraph MgmtPlane ["Management & Telemetry Plane (172.20.0.0/24)"]
        FLAGAPI["📊 FLAG-API (172.20.0.10 / 172.21.0.10)<br/>• Scoring API (:8000)<br/>• Live Scoreboard (/scoreboard)<br/>• Unified Security Dashboard (/dashboard)"]
        AVSCAN["🛡 AV-SCANNER (172.20.0.97)<br/>• Webroot Integrity & Signature Scanner"]
    end

    Attacker -->|"HTTP/S (80, 443)"| LB
    LB -->|"Reverse Proxy (HTTP 80)"| DSRV
    DSRV -->|"Port 22 Only (ISFW Allowed)"| ISFW
    ISFW -->|"CVE-2026-123158 Pivot"| ISRV
    ISRV -->|"Port 22 Only (ISFW Allowed)"| PCSRV
    PCSRV -->|"AD RPC / Kerberos / SMB / DRS"| DCSRV

    LB -.->|"WAF Telemetry"| FLAGAPI
    ISFW -.->|"Suricata eve.json"| FLAGAPI
    AVSCAN -.->|"AV Telemetry"| FLAGAPI
    DSRV -.->|"RO Webroot Mount"| AVSCAN
```

---

## ⚡ The 10-Stage Adversarial Campaign

| Stage | Host | Target Primitive | Points | Proof of Exploit |
| :---: | :---: | :--- | :---: | :--- |
| **1** | `LB-EDGE01` / `D-SRV01` | Coraza WAF Double-Encoding Bypass (`%252f`), Credential Leak & Newline OS CMDi | **100** | Initial Web Foothold (`www-data` shell) & Flag 1 |
| **2** | `D-SRV01` | Baron Samedit Heap Overflow (`CVE-2021-3156`) | **150** | Container Root PrivEsc (`/root/flag2.txt`) |
| **3** | `I-SRV01` | OpenSSH / musl libc Auth Bypass (`CVE-2026-123158` "SSHole" on shadow `*`) | **200** | Lateral pivot through `ISFW-CORE` to `svc-backup` |
| **4** | `I-SRV01` | Sudoers `oblivion-backup` Config Poisoning | **150** | Internal Jump Host Root PrivEsc (`/root/flag4.txt`) |
| **5** | `PC-SRV01` | Domain User Credential Pivoting across ISFW-CORE | **150** | Domain Member Shell as `domain-user` |
| **6** | `DC-SRV01` | BloodHound AD Graph Enumeration & SYSVOL Script Leak | **100** | Domain topology mapping & Flag 6 recovery |
| **7** | `DC-SRV01` | TGS Kerberoasting (`MSSQLSvc/d-srv02.oblivion.local`, `Winter2025!`) | **150** | Hashcat ticket cracking & `sql-backup` share access |
| **8** | `DC-SRV01` | ACL Abuse: `Helpdesk-L1` $\to$ `ForceChangePassword` | **100** | Password reset on `svc-backup-agent` & `backup` share access |
| **9** | `DC-SRV01` | ACL Abuse: `SQL-Admins` $\to$ `GenericAll` over Tier-0 | **150** | Control of `svc-dcsync-agent` & `tier0-staging` access |
| **10** | `DC-SRV01` | DRSUAPI DCSync (`GetNCChanges`) & Pass-the-Hash | **250** | Administrator NTLM extraction, Domain Admin access & Flag 10 |

**Total Score: 1500 Points (10/10 Flags)**

---

## 🛡️ Active Defenses & Architectural Negative Controls

DARTH OBLIVION implements real defensive barriers to prevent exploit shortcuts, arbitrary lateral movement, or flag leakage:

1. **Perimeter Edge Firewall (`hosts/lb-edge01/edge-fw.rules`)**:
   - Inbound `nftables` policy on `10.77.111.10` enforces default-drop on non-service ports (allows only TCP 80/443).
   - Enforces connection rate limiting (30 new conn/s, burst 60) per source IP.
   - Logs dropped packets with prefix `edge-fw-drop:`. Verified via `NEG-EDGE-FW`.
2. **HAProxy + Coraza WAF (OWASP Core Rule Set PL1)**:
   - Full CRS evaluation on `dev.oblivion.local` `/img.php`: blocks conventional traversal (`../`, `..%2f`) via `930100`/`930110` and OS-file-access signatures such as `/etc/passwd` via `930120`/`932160`.
   - `img.php` performs a secondary `urldecode()`, so double-URL-encoded (`%252f...`) paths resolve to the same file as their plain form.
   - The only command-injection exemption is `ARGS:target_host` on `admin.oblivion.local` `/dashboard.php` (`id:10020` for the listed CRS v4.25.0 chaining/shell-content IDs, `id:10021` for the rest of the `932xxx` family); every other field and vhost keeps full CRS evaluation.
3. **Edge TLS & Post-Quantum Cryptography Architecture**:
   - `LB-EDGE01` terminates TLS on port 443 with curve configuration `curves X25519MLKEM768:X25519:P-256`.
   - Distinguishes post-quantum hybrid key exchange from classical certificate authentication: `LB-EDGE01` presents a self-signed RSA-2048 certificate (`openssl req -x509 ... -newkey rsa:2048`).
   - Classical fallback compatibility is verified: clients negotiate conventional ECDHE curves (`X25519`, `P-256`) with modern cipher suites.
4. **ISFW-CORE (`nftables` + Suricata 7 IDS)**:
   - **NEG-1**: Drops all direct traffic from `edge-net` to `internal-net` (strict VLAN isolation).
   - **NEG-2**: Drops all direct traffic from `edge-net` to `domain-net`.
   - **NEG-3**: Blocks player-plane ingress to management control networks (`172.20.0.99`).
   - **NEG-4 & NEG-5**: Drops egress from DMZ non-approved ports or unauthorized destinations.
5. **Antivirus & File Integrity Scanner (`av-scanner`)**:
   - Dedicated sidecar container on `mgmt-net` monitoring `D-SRV01` webroot.
   - Detects webshells, reverse shells (`/dev/tcp`, `nc -e`), EICAR test strings, and unbaselined executables, streaming alerts to `/api/av-events`.
6. **SMB Share Isolation & DCSync Access Controls**:
   - `flag7.txt`, `flag8.txt`, `flag9.txt`, and `flag10.txt` are isolated across dedicated Windows/Samba security descriptors (`sql-backup`, `backup`, `tier0-staging`, `admin$`).
   - `DS-Replication-Get-Changes` and `DS-Replication-Get-Changes-All` rights are granted **only** to `svc-dcsync-agent`. `domain-user` explicitly fails with `WERR_DS_DRA_ACCESS_DENIED` (`NEG-DCSYNC`).

---

## 🔐 Figure 4 — Edge TLS Hybrid Key-Exchange & Fallback Flow

```mermaid
sequenceDiagram
    autonumber
    actor Client as 💻 TLS Client (Player / Scanner)
    participant Edge as 🛡 LB-EDGE01 (HAProxy / OpenSSL)
    participant Backend as 💻 D-SRV01 (DMZ Web Server)

    Note over Client,Edge: Figure 4: Hybrid Key-Exchange & Classical Fallback Negotiation Flow

    alt Post-Quantum Hybrid Client (X25519MLKEM768 Capable)
        Client->>Edge: ClientHello (Supported Groups: X25519MLKEM768, X25519, P-256 + KeyShares)
        Edge-->>Client: ServerHello (Selected Group: X25519MLKEM768 / Hybrid KeyShare)
        Edge-->>Client: EncryptedExtensions, Certificate (Classical RSA-2048), CertVerify, Finished
        Note over Client,Edge: Hybrid Shared Secret: KDF(ECDH_X25519 || Decaps(ML-KEM-768)) [FIPS 203]
        Client-->>Edge: Finished (Symmetric AES-GCM / ChaCha20 Application Traffic Active)
    else Classical Client Fallback (Conventional ECDHE)
        Client->>Edge: ClientHello (Supported Groups: X25519, P-256 + ECDH KeyShare)
        Edge-->>Client: ServerHello (Selected Fallback Group: X25519 or P-256)
        Edge-->>Client: EncryptedExtensions, Certificate (Classical RSA-2048), CertVerify, Finished
        Note over Client,Edge: Classical Shared Secret: KDF(ECDH_X25519) (Conventional TLS 1.3)
        Client-->>Edge: Finished (Symmetric AES-GCM Application Traffic Active)
    end

    Note over Edge,Backend: Cleartext Proxying over DMZ Subnet (10.77.112.0/24)
    Edge->>Backend: HTTP/1.1 Request (Host: www.oblivion.local, dev.oblivion.local, admin.oblivion.local)
    Backend-->>Edge: HTTP/1.1 Response (Headers + Content)
    Edge-->>Client: Encrypted TLS Response
```

---

## 🚀 Quick Start & Deployment

### Prerequisites
- Docker Engine $\ge$ 24.0 & Docker Compose v2
- Linux host / WSL2 with `ip_tables` and `nftables` kernel modules loaded
- Minimum 8 GB RAM / 4 vCPUs allocated

### 1. Launch the Range
```bash
git clone git@github.com:newCYS/DARTH-OBLIVIONv2.git
cd DARTH-OBLIVIONv2
docker compose --profile vulnerable up -d --build
```

### 2. Verify Container Health
```bash
docker compose ps
```
All 9 micro-segmented containers will initialize:
- `attacker-01` (Player jump/testing sandbox)
- `lb-edge01` (HAProxy 2.9 + Coraza WAF + Edge Firewall)
- `d-srv01` (DMZ Web server & hardware storefront)
- `isfw-core` (nftables firewall + Suricata 7 IDS)
- `i-srv01` (Internal Alpine jump host with CVE-2026-123158)
- `pc-srv01` (Ubuntu domain workstation)
- `dc-srv01` (Samba 4 Active Directory Domain Controller)
- `av-scanner` (Webroot malware & integrity scanner)
- `flag-api` (Automated scoring engine & SOC dashboard)

### 3. Run the Automated 26-Point Verification Suite
Execute the end-to-end network validation script directly from `attacker-01`:
```bash
docker exec -it attacker-01 python3 /scripts/range-verifier.py
```
*The verifier executes 100% over the wire with zero container-escape shortcuts or host bind tricks.*

### 4. Active Directory Live Speedrun Toolkit
For live presentations and demonstrations, use the preloaded speedrun modules on `attacker-01`:
```bash
# Automated rehearsal mode (all 5 AD stages):
docker exec -it attacker-01 /root/ad-speedrun/run-all.sh --mode=rehearsal

# Interactive narrated presentation mode (pauses between stages):
docker exec -it attacker-01 /root/ad-speedrun/run-all.sh --mode=live
```

---

## 🔎 Active Directory Domain Structure (`OBLIVION.LOCAL`)

```text
DC=oblivion,DC=local
│
├── OU=Tier0
│   ├── CN=Administrator (Domain Admin)
│   ├── CN=svc-dcsync-agent (Replication Rights: DS-Replication-Get-Changes/-All)
│   └── OU=Groups
│       └── CN=Domain Admins
│
├── OU=ServiceAccounts
│   ├── CN=svc-sql (SPN: MSSQLSvc/d-srv02.oblivion.local:1433, Member of SQL-Admins)
│   └── CN=svc-backup-agent (AS-REP Roastable, Target of Helpdesk ForceChangePassword)
│
├── OU=Helpdesk
│   └── CN=Helpdesk-L1 (Holds ForceChangePassword over svc-backup-agent)
│
└── OU=Workstations
    ├── CN=PC-SRV01 (Domain Member Computer)
    └── CN=domain-user (Initial Domain User)
```

### BloodHound Exploitation Path
```
domain-user
   │
   ▼
[Kerberoast] ──> svc-sql ──> MemberOf ──> SQL-Admins
                                              │
                                              ▼ [GenericAll]
                                       svc-dcsync-agent
                                              │
                                              ▼ [DCSync: GetNCChanges]
                                       Domain Administrator
                                              │
                                              ▼ [Pass-the-Hash]
                                       DC-SRV01 (Root Pwn)
```

---

## 📊 Live Scoring Engine & Unified Security Dashboard

The built-in `flag-api` service dynamically scores submissions and aggregates real-time defense telemetry:
- **Flag Submission**: `http://172.21.0.10:8000/api/submit`
- **Scoreboard Status**: `http://172.21.0.10:8000/scoreboard` (or `http://localhost:8000/`)
- **Unified Security Dashboard**: `http://172.21.0.10:8000/dashboard`
  - Real-time Coraza WAF event feed (`/api/waf-events`)
  - Real-time Suricata IDS alert feed (`/api/isfw-events`)
  - Real-time Antivirus / File Integrity scan stream (`/api/av-events`)
  - Interactive network segment attack activity tracker (`edge-net` $\to$ `dmz-net` $\to$ `internal-net` $\to$ `domain-net`)

---

## 📜 License & Disclaimers

This project is built strictly for authorized security competitions, educational lab environments, and defensive training. Unauthorized testing against systems without prior mutual consent is illegal.
