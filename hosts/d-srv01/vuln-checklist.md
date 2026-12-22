# D-SRV01 Self-Audit Checklist

- **Host**: `D-SRV01`
- **IP**: `10.77.112.10` (`dmz-net`)
- **Base Image**: `ubuntu:20.04` (glibc 2.31, x86_64)
- **Intended Vulnerabilities**:
  1. **LFI (Stage 2)**: `http://dev.oblivion.local/img.php?file=%252fvar%252fbackups%252fadmin_auth.cfg`.
     - **WAF Bypass Note**: `LB-EDGE01` runs Coraza + OWASP CRS PL1 with full rule evaluation (including `930100`, `930110`, `930120`, and `932160`) active on `dev.oblivion.local`. Plain traversal (`../../etc/passwd`) and OS-file-access signatures such as `/etc/passwd` return `403 Forbidden`. `img.php` performs a secondary defensive `urldecode()`, so double-URL-encoded (`%252f`) paths resolve to the same target as their plain form. Leaks operator credentials: `admin` / `OblivionControl#2026`.
  2. **OS Command Injection (Stage 2)**: `http://admin.oblivion.local/dashboard.php` takes `target_host` parameter and passes it unsanitized to `ping -c 2 <host> 2>&1`. Yields interactive code execution as `www-data`.
     - **WAF Note**: `ARGS:target_host` on `admin.oblivion.local/dashboard.php` is the only field exempted from the CRS v4.25.0 `932xxx` RCE rules (`id:10020` for the listed chaining/shell-content IDs, `id:10021` for the rest of the family). Chained (`;`, `|`, `&&`, backticks) and newline-separated payloads execute there; every other field and vhost remains under full CRS evaluation.
     - **Reverse Shell Catcher Policy**: Host firewall (`nftables`) allows inbound callbacks to the attacker/gateway on ports **TCP 4444–4454** (`@attacker_catcher_ports`). Use gateway `10.77.112.1` (or `10.77.111.1`) on any port in range `4444-4454` for listeners (e.g., `nc -lvnp 4444`). All other host ports (1-65535) are dropped.
  3. **Local Privilege Escalation — CVE-2021-3156 / Baron Samedit (Stage 3)**:
     - **Intentional dead end**: `/usr/local/bin/audit-find` (SUID-root) looks exploitable via GTFOBins `find` (`-exec /bin/sh -p \;`), but has been sanitized (`setresuid`/`setresgid` privilege drop to real UID/GID and `LD_PRELOAD`/`LD_LIBRARY_PATH`/`IFS`/`PATH` sanitization before `execv("/usr/bin/find", ...)`). Costs investigation time, does not lead to privesc.
     - **Real privesc chain**: `www-data` RCE via `dashboard.php` → enumerate SUID binaries and encounter/rule out `/usr/local/bin/audit-find` → confirm no `sudoers` privileges exist for `www-data` → confirm vulnerable `sudo` (`dpkg -l | grep sudo` shows `1.8.31-1ubuntu1`, `sudo -V` shows `Sudo version 1.8.31`, and `sudoedit -s '\' $(printf 'A%.0s' {1..200})` / `sudoedit -s -A /aa` crashes pre-auth) → exploit **CVE-2021-3156** with the canonical public PoC (`blasty/CVE-2021-3156`, target `1`) → `root`.
     - **Container `/etc/nsswitch.conf` note**: The runtime image ships `passwd: files systemd` and `group: files systemd`, matching stock Ubuntu 20.04's two-service NSS layout (the `systemd` module itself need not be installed; glibc falls through when it cannot be loaded). With this layout the `blasty/CVE-2021-3156` target `1` heap grooming hits the `service_user` chunk deterministically (verified 20/20 one-shot roots on this image). On a bare `files`-only image the same PoC misses the chunk and sudo simply prompts for a password.
- **Tooling Path (No On-Box Compiler)**:
  - `gcc` and `build-essential` are **omitted** from the runtime image (Option B). `python3`, `nc`/`netcat`, `cgroup-tools`, `kmod`, `policykit-1`, and `libcap2-bin`/`capsh` are also absent, `cap_add: [SYS_ADMIN]` is removed from `docker-compose.yml`, and no `sudoers` grant exists for any user.
  - **Intended solve workflow**: Build the public [`blasty/CVE-2021-3156`](https://github.com/blasty/CVE-2021-3156) PoC on the Kali attacker host (`make`), which produces:
    1. `sudo-hax-me-a-sandwich` — the trigger. If your Kali glibc is much newer than the target's, rebuild it statically (`gcc -std=c99 -static -o sudo-hax-me-a-sandwich hax.c`) to avoid `GLIBC_2.34+` symbol errors on Ubuntu 20.04 (`glibc 2.31`).
    2. `libnss_X/P0P_SH3LLZ_ .so.2` — the malicious NSS shared object (note the space before `.so.2`), built with basic POSIX symbols (`setuid`, `setgid`, `execv` → `GLIBC_2.2.5`) so it loads on the target's older glibc.
  - Smuggle both artifacts into `/tmp/.cve` on `D-SRV01` through the `dashboard.php` RCE via `base64` encoding and `base64 -d` (preserving the `libnss_X/` directory), then run from `/tmp/.cve`:
    `printf 'id -u; cat /root/flag2.txt\n' | ./sudo-hax-me-a-sandwich 1` → `root` → `/root/flag2.txt`.
- **Flags Placed**:
  - Flag 1: `/var/www/flag1.txt` (readable by `www-data`)
  - Flag 2: `/root/flag2.txt` (readable only by `root` post-Baron Samedit privesc)
- **Data Model & Post-Exploitation Loot (Ticket 09)**:
  - Storefront database: `/var/www/data/store.db` (SQLite 3, owned by `www-data`).
  - Contains tables `products`, `customers`, `orders`, and `order_items` representing Oblivion Corp high-assurance hardware procurement orders.
  - Linked live to `admin.oblivion.local/dashboard.php` Orders/Inventory/Customers console tabs.
- **Stage 4 Pivot Clue**:
  - Clue file: `/var/backups/admin_auth.cfg` mentions `svc-backup@10.77.113.10`
  - Clue file: `/opt/sync/backup.sh` and `/etc/cron.d/backup-sync` specify connection to `svc-backup@10.77.113.10`.
