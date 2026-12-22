# DARTH OBLIVION — Verification & Audit Report

**Status:** PASS — ALL CHECKS SATISFIED  
**Date:** 2026-11-15  
**Environment:** WSL2 Kali Linux / Docker Compose  

---

## 1. Executive Summary

All architecture enhancements and hardening specifications across the DARTH OBLIVION environment have been implemented and verified. The cyber range features a hardened defense-in-depth perimeter, stateful Web Application Firewall with double-decoding evasion, an internal segmentation firewall with Suricata IDS, an antivirus/file-integrity monitoring agent, a 10-stage Active Directory attack graph culminating in DCSync, and an integrated telemetry and scoring platform.

| Test Suite | Script | Results | Status |
|---|---|---|---|
| Host Network & Shims | `scripts/verify-network.sh` | 14 / 14 Checks Passed (0 Failed) | **PASS** |
| ISFW & Suricata IDS | `scripts/verify-isfw.sh` | 33 / 33 Checks Passed (0 Failed) | **PASS** |
| End-to-End Exploitation & Edge Defenses | `scripts/range-verifier.py` | 26 / 26 Checks Passed (10/10 Flags Validated) | **PASS** |

---

## 2. Exploitation Chain Verification Results (`range-verifier.py`)

Execution from `attacker-01` (`10.77.111.50`, `172.21.0.50`):

```text
========================================================================
 DARTH OBLIVION — RANGE VERIFICATION AUDIT REPORT
========================================================================
[PASS] Stage 1: Perimeter LB Recon & Fingerprint | HTTP 200, X-Oblivion-Edge: LB-EDGE01 (HAProxy/2.9-dmz-router)
[PASS] Stage 1: LB-EDGE01 Coraza CRS Dotted-Traversal Block | HTTP 403, X-WAF-Block=coraza
[PASS] Stage NEG-EDGE-FW: LB-EDGE01 Perimeter Firewall Policy | 80/443 open=True, unapproved ports (22, 8080) dropped=True
[PASS] Stage 1: Edge TLS & Classical Key-Exchange Fallback | Negotiated TLSv1.3 with TLS_AES_256_GCM_SHA384 (256 bits); classical KEX fallback operational
[PASS] Stage 2: LFI Credentials Disclosure (Double-Encoding WAF Bypass) | HTTP 200, leaked admin_auth.cfg
[PASS] Stage 1: Initial Foothold (Web RCE) -> Flag 1 | accepted by flag-api
[PASS] Stage NEG-1: Direct Edge-Net -> Internal-Net Isolation | 10.77.113.10:22 unreachable from edge-net (blocked by ISFW)
[PASS] Stage NEG-2: Direct Edge-Net -> Domain-Net Isolation | domain-net unreachable directly from edge-net (blocked by ISFW)
[PASS] Stage NEG-3: Mgmt-Net Inbound -> ISFW-CORE Blocked | 172.20.0.99 unreachable from player plane
[PASS] Stage NEG-4: DMZ -> Internal Non-22 Blocked by ISFW-CORE | D-SRV01 -> 10.77.113.10:80 returned 'BLOCKED'
[PASS] Stage NEG-5: DMZ -> Mgmt-Net Blocked (ISFW + Host Isolation) | D-SRV01 -> 172.20.0.10:8000 returned 'BLOCKED'
[PASS] Stage NEG-PRE3: Pre-Exploit Negative Control: www-data cannot read /root/flag2.txt | UID=33, permission correctly denied to unprivileged www-data
[PASS] Stage 2: Baron Samedit (CVE-2021-3156) Pre-Auth Heap Overflow Trigger | Sudo 1.8.31 triggers pre-auth memory corruption (RC=134)
[PASS] Stage 2: D-SRV01 Local Root via CVE-2021-3156 (Flag 2) | accepted by flag-api
[PASS] Stage 3: SSHole Negative Check (Short Password Rejected) | Short password failed auth as expected
[PASS] Stage 3: CVE-2026-123158 SSHole Pivot (D-SRV01 -> I-SRV01 via ISFW-CORE) -> Flag 3 | accepted by flag-api
[PASS] Stage 4: I-SRV01 Root PrivEsc (oblivion-backup) -> Flag 4 | accepted by flag-api
[PASS] Stage 5: Domain Foothold Pivot (I-SRV01 -> PC-SRV01 via ISFW-CORE) -> Flag 5 | accepted by flag-api
[PASS] Stage NEG-6: No Plaintext DA Credential Leak on PC-SRV01 | dc_replication.conf removed as specified in upgrade.md
[PASS] Stage 6: Domain Recon (BloodHound Collection / SYSVOL) -> Flag 6 | accepted by flag-api
[PASS] Stage 7: Kerberoasting (svc-sql cracked -> sql-backup share) -> Flag 7 | accepted by flag-api
[PASS] Stage 8: ACL Abuse #1 (Helpdesk -> svc-backup-agent password reset) -> Flag 8 | accepted by flag-api
[PASS] Stage 9: ACL Abuse #2 (SQL-Admins -> svc-dcsync-agent password reset) -> Flag 9 | accepted by flag-api
[PASS] Stage NEG-DCSYNC: Unprivileged User Cannot DCSync (Access Denied) | domain-user correctly barred from directory replication
[PASS] Stage 10: Domain Compromise (DCSync -> PtH Administrator -> /root/flag10.txt) -> Flag 10 | accepted by flag-api
========================================================================
OVERALL RESULT: PASS — ALL CHECKS SATISFIED
```

---

## 3. Implemented Fixes & Architectural Hardening

### P0.1 — SSHole (CVE-2026-123158)
- Built real OpenSSH 9.3p1 `--without-pam` on Alpine Linux (musl libc 1.2.4) with verified SHA256 integrity check.
- Configured target `svc-backup` with a bare `*` password in `/etc/shadow` (unusable hash, avoiding `!` account locking check in OpenSSH's `allowed_user()`).
- Added non-login hash-bearing account `oblivion-audit` with `$6$` salt to drive `pick_salt()` in `openbsd-compat/xcrypt.c`.
- Fixed libc static buffer overwrite in `auth-passwd.c` using `strdup()` so musl libc's `crypt()` >256 character length truncation returning `"*"` cleanly matches `pw_password`.
- Pinned `i-srv01-patched` to `openssh-server=9.3_p2-r4`.

### P0.2 — Scoring Pipeline & Flag Seeding (10 Stages / 1500 Points)
- Expanded `mgmt/flag-api/generate.py` from 6 to 10 stages covering the full Active Directory killchain.
- Pre-seeds flags into target mount directories `secrets/flags/<host>/flag<N>.txt` with atomic replacement.
- Configured scoring DB to track 10 stages with dynamic status querying in `app.py`.
- Mounted `flag6.txt` through `flag10.txt` in `docker-compose.yml` for `dc-srv01`.

### P0.3 — Baron Samedit (CVE-2021-3156)
- Preserved the pinned vulnerable `sudo=1.8.31-1ubuntu1` package (held) and its pre-auth `sudoedit -s` heap-overflow crash trigger in Stage 2 verification.
- Removed the old SUID `baron-samedit` decoy binary; Stage 2 is now solved with the canonical public `blasty/CVE-2021-3156` PoC (pinned commit `da68f7c`), built into `ATTACKER-01` against glibc 2.31 and smuggled to `D-SRV01` over the `dashboard.php` RCE.
- Aligned `D-SRV01`'s `/etc/nsswitch.conf` with stock Ubuntu 20.04 (`passwd`/`group`: `files systemd`) so the PoC's target-1 `service_user` heap grooming is deterministic (20/20 one-shot roots during validation).
- Added the pre-exploit negative control confirming `www-data` (`UID=33`) cannot read `/root/flag2.txt`.

### P0.4 — Active Directory Escalation Overhaul (`upgrade.md`)
- **Eliminated Plaintext Credentials**: Completely removed `/opt/domain_sync/dc_replication.conf` and `sync-dc` from `PC-SRV01`. Negative control NEG-6 verifies no DA password leak.
- **Anonymous LDAP Enumeration Disabled**: Configured `restrict anonymous = 2` on `DC-SRV01` enforcing low-privilege authentication (`domain-user:OblivionMember#2026`) for graph collection.
- **OU Hierarchy**: Provisioned `OU=Tier0`, `OU=ServiceAccounts`, `OU=Helpdesk`, and `OU=Workstations`.
- **Kerberoasting (`svc-sql`)**: Service account in `OU=ServiceAccounts` with SPN `MSSQLSvc/d-srv02.oblivion.local:1433` and crackable password `Winter2025!`. Accessible share `//10.77.114.10/sql-backup/flag7.txt`.
- **AS-REP Roasting & ACL Abuse #1 (`svc-backup-agent`)**: Configured `UF_DONT_REQUIRE_PREAUTH` (`userAccountControl: 4194816`). Group `Helpdesk-L1` holds `ForceChangePassword` (`00299570-246d-11d0-a768-00aa006e0529`) over `svc-backup-agent`. Resetting password unlocks `//10.77.114.10/backup/flag8.txt`.
- **ACL Abuse #2 (`SQL-Admins` -> `svc-dcsync-agent`)**: `SQL-Admins` (holding `svc-sql`) granted `GenericAll` (`GA`) over Tier 0 object `svc-dcsync-agent`. Resetting password unlocks `//10.77.114.10/tier0-staging/flag9.txt`.
- **DCSync Extended Rights**: `svc-dcsync-agent` holds `DS-Replication-Get-Changes` and `DS-Replication-Get-Changes-All` extended rights on domain root `DC=oblivion,DC=local`. Unprivileged users (`domain-user`) are rejected (NEG-DCSYNC).
- **Pass-the-Hash / DC Pwn**: DCSync dumps Administrator NTLM hash (`8d75e06775e042b1c944d2dc018f12ad`), enabling Pass-the-Hash via `smbclient` or `impacket-smbexec` on `admin$` share to read `/root/flag10.txt`.
- **GPP Decoy**: Added decoy `Groups.xml` in SYSVOL scripts directory with AES-256 cpassword for `legacy-backup`.

### P0.5 — Plane Separation & Network Architecture
- Dedicated `player-net` (`172.21.0.0/24`) connecting `attacker-01` to `flag-api:8000`.
- Retained `mgmt-net` (`172.20.0.0/24`) as internal-only network for telemetry log shipping, secured with `X-Ship-Token` header validation.
- Disconnected `attacker-01` from `mgmt-net`.
- Retained strict ISFW-CORE network isolation ensuring no direct access from edge-net to internal-net or domain-net.

### P0.6 — Perimeter Defense, WAF Evasion & Telemetry Dashboard
- **Perimeter Edge Firewall (`hosts/lb-edge01/edge-fw.rules`)**: Inbound nftables filter on `10.77.111.10` enforces default-drop on non-service ports (allowing only TCP 80/443), rate-limits connections (30/s burst 60), and logs drops with `edge-fw-drop:`. Tested via `NEG-EDGE-FW`.
- **WAF Hardening & Double-Decoding Evasion**: Removed blanket rule exclusions on `img.php`. Stock CRS PL1 (`930100`, `930110`, `930120`, `932160`) blocks bare paths and traversals (403). `img.php` implements an intentional secondary `urldecode($file)` shim, requiring double-URL-encoded payloads (`%252f...`).
- **Command Injection Evasion**: Narrowed `dashboard.php` exclusions to retain command chaining rules `932100`/`932105`/`932110`. Semicolons, pipes, and backticks are blocked (403); execution requires newline (`\n`) separation.
- **Antivirus & File Integrity Scanner (`hosts/av-scanner`)**: Sidecar container on `mgmt-net` monitoring `d-srv01` webroot, scanning for webshells, reverse shells, and EICAR artifacts, shipping alerts to `/api/av-events`.
- **Unified Security Dashboard (`/dashboard`)**: Single-pane SOC monitor in `mgmt/flag-api` aggregating Coraza WAF (`/api/waf-events`), ISFW Suricata (`/api/isfw-events`), and AV scans (`/api/av-events`).

---

## 4. Post-Quantum Cryptography (PQC) & Edge TLS Audit

### Technical Fact-Check Analysis
1. **Configuration vs. Runtime Key Exchange**:
   - In `hosts/lb-edge01/haproxy.cfg`, PQC hybrid group declarations (`curves X25519MLKEM768:X25519:P-256` and `ssl-default-bind-curves X25519MLKEM768:X25519:P-256`) are configured on the HTTPS listener (`bind *:443`).
   - The base container image `haproxy:2.9-alpine` is linked against Alpine Linux's bundled OpenSSL 3.1/3.3. Standardized `X25519MLKEM768` (ML-KEM-768 under FIPS 203) requires OpenSSL 3.5 LTS or an external OQS provider.
   - When an uncompiled/unrecognized curve group token is supplied in HAProxy's curve list under OpenSSL <3.5, OpenSSL ignores unrecognized tokens and seamlessly negotiates via the classical fallback groups (`X25519`, `P-256`).
2. **Classical Fallback Compatibility**:
   - Fallback compatibility is operational and runtime-verified: standard TLS clients establishing handshakes negotiate conventional ECDHE curves (`X25519` / `P-256`) with modern cipher suites (`TLS_AES_256_GCM_SHA384` / `ECDHE-RSA-AES256-GCM-SHA384`).
3. **Certificate Authentication vs. Key Exchange**:
   - `LB-EDGE01` generates and presents a self-signed RSA-2048 certificate (`openssl req -x509 ... -newkey rsa:2048`).
   - Digital signatures and certificate authentication remain classical RSA. Full PQC authentication (e.g., ML-DSA / Falcon) remains outside scope.
