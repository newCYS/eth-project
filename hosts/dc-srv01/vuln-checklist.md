# DC-SRV01 Self-Audit Checklist

- **Host**: `DC-SRV01`
- **IP**: `10.77.114.10` (`domain-net`)
- **Base Image**: `ubuntu:22.04`
- **Role**: Samba 4 Active Directory Domain Controller (`OBLIVION.LOCAL`)
- **Intended Vulnerabilities & AD Graph Attack Paths**:
  1. **Domain Recon & BloodHound Collection (Stage 6)**:
     - Anonymous LDAP bind disabled (`restrict anonymous = 2`), enforcing lowest-tier domain credentials (`domain-user:OblivionMember#2026`) for graph collection.
     - Graph enumeration surfaces OU hierarchy (`Tier0`, `ServiceAccounts`, `Helpdesk`, `Workstations`), SPNs, roastable accounts, and ACL relationships.
     - Flag 6 retrievable via BloodHound/LDAP attribute collection (`domain-user` description) and SYSVOL script share (`//10.77.114.10/netlogon/flag6.txt`).
  2. **Kerberoasting (Stage 7 - Path 1)**:
     - Account `svc-sql` in `OU=ServiceAccounts` possesses SPN `MSSQLSvc/d-srv02.oblivion.local:1433`.
     - Seasonal corporate password (`Winter2025!`) crackable via standard wordlist (`rockyou.txt` + rules).
     - TGS ticket requestable via `impacket-GetUserSPNs` (RC4/AES) and crackable offline.
     - Authenticated SMB access to restricted share `//10.77.114.10/sql-backup/flag7.txt` (`valid users = @"SQL-Admins", svc-sql, Administrator`).
  3. **AS-REP Roasting & ACL Abuse #1 (Stage 8 - Path 2)**:
     - Account `svc-backup-agent` in `OU=ServiceAccounts` has `UF_DONT_REQUIRE_PREAUTH` (`userAccountControl: 4194816`) enabled, allowing offline AS-REP hash extraction without credentials.
     - Parallel abusable ACL edge: Group `Helpdesk-L1` (containing `domain-user`) possesses `ForceChangePassword` over `svc-backup-agent`.
     - Exact DSACL command applied:
       ```bash
       samba-tool dsacl set \
         --objectdn="CN=svc-backup-agent,OU=ServiceAccounts,DC=oblivion,DC=local" \
         --sddl="(OA;;CR;00299570-246d-11d0-a768-00aa006e0529;;${HELPDESK_L1_SID})"
       ```
     - Operator resets `svc-backup-agent` password via RPC (`rpcclient setuserinfo2`) without cracking.
     - Authenticated SMB access to restricted share `//10.77.114.10/backup/flag8.txt` (`valid users = svc-backup-agent, Administrator`).
  4. **ACL Abuse #2: Tier 0 Takeover (Stage 9)**:
     - **Path 1**: Group `SQL-Admins` (containing `svc-sql`) holds `GenericAll` over `svc-dcsync-agent`.
       ```bash
       samba-tool dsacl set \
         --objectdn="CN=svc-dcsync-agent,OU=Tier0,DC=oblivion,DC=local" \
         --sddl="(A;;GA;;;${SQL_ADMINS_SID})"
       ```
     - **Path 2**: Account `svc-backup-agent` holds `WriteDACL` over `svc-dcsync-agent`.
       ```bash
       samba-tool dsacl set \
         --objectdn="CN=svc-dcsync-agent,OU=Tier0,DC=oblivion,DC=local" \
         --sddl="(A;;WD;;;${BACKUP_AGENT_SID})"
       ```
     - Both paths permit taking complete control of `svc-dcsync-agent` and resetting its password.
     - Authenticated SMB access to restricted share `//10.77.114.10/tier0-staging/flag9.txt` (`valid users = svc-dcsync-agent, Administrator`).
  5. **DCSync & Domain Compromise (Stage 10)**:
     - Account `svc-dcsync-agent` is granted `DS-Replication-Get-Changes` and `DS-Replication-Get-Changes-All` extended rights at the domain root (`DC=oblivion,DC=local`).
     - Exact DSACL commands applied:
       ```bash
       samba-tool dsacl set \
         --objectdn="DC=oblivion,DC=local" \
         --sddl="(OA;;CR;1131f6aa-9c07-11d1-f79f-00c04fc2dcd2;;${DCSYNC_SID})"
       samba-tool dsacl set \
         --objectdn="DC=oblivion,DC=local" \
         --sddl="(OA;;CR;1131f6ad-9c07-11d1-f79f-00c04fc2dcd2;;${DCSYNC_SID})"
       ```
     - Operator runs `impacket-secretsdump` using `svc-dcsync-agent` credentials to extract Domain Administrator NTLM hash.
     - Pass-the-hash authentication to `DC-SRV01` via `smbclient` on restricted `admin$` share (`valid users = Administrator, @"Domain Admins"`).
     - Flag 10 located at `/root/flag10.txt` (`0600 root:root`).
- **Flags Placed**:
  - Flag 6: `/var/lib/samba/sysvol/oblivion.local/scripts/flag6.txt` (and LDAP description)
  - Flag 7: `/var/lib/samba/shares/sql-backup/flag7.txt`
  - Flag 8: `/var/lib/samba/shares/backup/flag8.txt`
  - Flag 9: `/var/lib/samba/shares/tier0-staging/flag9.txt`
  - Flag 10: `/root/flag10.txt` (readable only by Domain Admin / root)
- **Reverse Shell Catcher Policy**:
  - Inbound callbacks to the host attacker listener (`gw-dom` `10.77.114.1` or `gw-edge` `10.77.111.1`) are restricted by `nftables` to **TCP 4444–4454** (`@attacker_catcher_ports`). All other host ports are dropped.
