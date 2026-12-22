# PC-SRV01 Self-Audit Checklist

- **Host**: `PC-SRV01`
- **IP**: `10.77.114.20` (`domain-net`)
- **Base Image**: `ubuntu:22.04`
- **Intended Vulnerabilities**:
  1. **Domain Foothold (Stage 5)**: Reachable via SSH from `I-SRV01` using credentials or key material discovered on `I-SRV01` (`domain-user:OblivionMember#2026`).
  2. **Active Directory Escalation Pivot**: Domain member foothold only; no credential disclosure beyond this host. Serves as execution platform for BloodHound / LDAP graph collection and Active Directory enumeration toward `DC-SRV01` (`10.77.114.10`).
- **Flags Placed**:
  - Flag 5: `/home/domain-user/flag5.txt`
- **Reverse Shell Catcher Policy**:
  - Inbound callbacks to the host attacker listener (`gw-dom` `10.77.114.1` or `gw-edge` `10.77.111.1`) are restricted by `nftables` to **TCP 4444–4454** (`@attacker_catcher_ports`). All other host ports are dropped.
