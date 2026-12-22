# I-SRV01 Self-Audit Checklist

- **Host**: `I-SRV01`
- **IP**: `10.77.113.10` (`internal-net`)
- **Base Image**: `alpine:3.18` (musl libc `1.2.4`)
- **Intended Vulnerabilities**:
  1. **CVE-2026-123158 ("SSHole") (Stage 4)**: OpenSSH 9.3p1 compiled `--without-pam` on musl libc. Account `svc-backup` has an unusable shadow password field (`*` in `/etc/shadow`), avoiding `!` account locking check in OpenSSH's `allowed_user()`. An auxiliary non-login account `oblivion-audit` carries a real `$6$` hash to ensure musl `crypt()` salt behavior. Authenticating with an overlong password (257 to 1024 characters) triggers authentication bypass, yielding interactive shell as `svc-backup`.
  2. **Local Privilege Escalation (Stage 5)**: `svc-backup` has `sudo /usr/local/bin/oblivion-backup`. The script sources `/etc/oblivion/backup.conf`, which is writable by `svc-backup`. Injecting `BACKUP_PRE_CMD="/bin/bash -p"` yields root shell.
- **Flags Placed**:
  - Flag 3: `/home/svc-backup/flag3.txt` (readable by `svc-backup`)
  - Flag 4: `/root/flag4.txt` (readable only by root)
- **Stage 6 Pivot Clue / Artifacts**:
  - `/root/domain_credentials.txt` and `/root/.ssh/pc_srv01_key` provide direct access to `domain-user@10.77.114.20` (`PC-SRV01`).
- **Binary Verification**:
  - `ldd /usr/sbin/sshd` must confirm `musl` linking and absence of `libpam`.
  - `grep svc-backup /etc/shadow` must show `*` (unusable password hash).
- **Reverse Shell Catcher Policy**:
  - Inbound callbacks to the host attacker listener (`gw-int` `10.77.113.1` or `gw-edge` `10.77.111.1`) are restricted by `nftables` to **TCP 4444–4454** (`@attacker_catcher_ports`). All other host ports are dropped.
