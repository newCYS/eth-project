# 10 — Active Directory Escalation Overhaul (domain-net)

Supersedes the Stage 6 ending in `plan/02-vulnerability-chain.md`. Goal:
replace the flat "find a text file with DA creds, smbclient in" ending
with a real BloodHound-driven attack path: enumerate → find an
abusable edge → abuse it → land Domain Admin / DCSync rights →
secretsdump the domain.

Samba AD DC supports Kerberoasting, AS-REP roasting, LDAP ACL abuse
(GenericAll / GenericWrite / WriteDACL / WriteOwner / ForceChangePassword),
and DCSync (Get-Replicating-Directory-Changes rights) well enough for
this. Constrained/unconstrained delegation and Shadow Credentials
(msDS-KeyCredentialLink) are unreliable on Samba — treated as optional
stretch goals below, not the core path.

## 1. Why the current ending doesn't work as a target

- `pc-srv01`'s `/opt/domain_sync/dc_replication.conf` hands over DA
  creds in plaintext with no enumeration step at all.
- There is exactly one domain user (`domain-user`) and no OU/group
  structure — nothing for BloodHound to draw a graph from.
- No SPNs → nothing Kerberoastable. No `dontrequirepreauth` accounts →
  nothing AS-REP roastable. No interesting ACLs.

## 2. New domain object model (provisioned in `dc-srv01/entrypoint.sh`)

Add this after `samba-tool domain provision`, idempotent (guard with
the same `smb.conf.provisioned` check). Realm stays `OBLIVION.LOCAL`.

**OUs**
- `OU=Tier0,DC=oblivion,DC=local` — DA-equivalent service objects
- `OU=ServiceAccounts,DC=oblivion,DC=local`
- `OU=Helpdesk,DC=oblivion,DC=local`
- `OU=Workstations,DC=oblivion,DC=local`

**Users** (`samba-tool user create`)
- `svc-sql` (ServiceAccounts) — SPN `MSSQLSvc/d-srv02.oblivion.local:1433`
  set via `samba-tool spn add`. Password is a deliberately weak,
  crackable string (e.g. a seasonal/company pattern — pick something
  `hashcat` chews through in seconds with a small wordlist, not
  instant/trivial so the player has to actually roast+crack it).
  This is your Kerberoastable account.
- `svc-backup-agent` (ServiceAccounts) — flagged
  `--no-pre-auth-required` (sets `UF_DONT_REQUIRE_PREAUTH`) →
  AS-REP roastable. Also weak/crackable password.
- `j.khalil` (Helpdesk) — ordinary domain user, member of
  `Helpdesk-L1` group. This is who `domain-user` effectively becomes,
  or keep `domain-user` as this account's sAMAccountName for
  continuity with Stage 5.
- `svc-dcsync-agent` (Tier0) — the account that actually holds
  DCSync rights (see ACL section). Not directly reachable by
  password/roast — only reachable via the ACL chain below.

**Groups**
- `Helpdesk-L1` — contains `j.khalil`/`domain-user`.
- `Helpdesk-L1` is granted **GenericWrite** (or just
  **ForceChangePassword**, pick one — ForceChangePassword is cleaner
  for a first-timer path) over `svc-backup-agent`, via
  `samba-tool dsacl set` against the user's
  `nTSecurityDescriptor`.
- `SQL-Admins` — contains `svc-sql`. `SQL-Admins` is granted
  **GenericAll** over `svc-dcsync-agent`.
- `svc-dcsync-agent` is granted the
  **Replicating Directory Changes** + **Replicating Directory
  Changes All** extended rights at the domain root (the actual
  DCSync permission), via `samba-tool dsacl set` with those two
  `objectGUID`-scoped rights instead of full Domain Admins
  membership — more realistic than dropping the account straight
  into Domain Admins.

**GPP flavor (optional, cheap win for BloodHound/SYSVOL enumeration)**
- Drop a decoy `Groups.xml`-style file with an encrypted "cpassword"
  blob in `sysvol/oblivion.local/scripts/` referencing a red-herring
  account, so `gpp-decrypt`-style tooling has something to chew on
  even though Samba doesn't do real GPP deployment. Make it a dead
  end or a tier-redundant credential — don't make it the critical
  path, since it's cosmetic on Samba.

## 3. Rebuilt attack chain (replaces old Stage 6)

**Stage 5 (unchanged up to):** player lands on `PC-SRV01` as
`domain-user` (flag 5).

**Stage 6a — BloodHound collection**
- `PC-SRV01` needs LDAP reachable from it (already true, `domain-net`).
- No SharpHound on a Linux box — player uses `bloodhound-python`
  (or `bofhound` against captured LDAP/SMB traffic) from `PC-SRV01`
  or pivots the data back to their attacker box:
  `bloodhound-python -u domain-user -p <pw> -d oblivion.local -ns 10.77.114.10 -c All`
- Make sure anonymous LDAP bind is disabled (`samba-tool domain
  passwordsettings` / smb.conf) so they're forced to use the
  Stage-5 domain-user cred for collection — that's the realistic
  "lowest-tier creds unlock the graph" beat.
- Flag 6 (re-numbered from old 6): drop on **successful BloodHound
  collection**, e.g. a marker only retrievable once a specific
  LDAP query class/attribute is read (or simpler: a flag file in
  `domain-user`'s home that a provided checker script validates
  once it sees evidence of enumeration — your call on how
  programmatic you want the trigger to be; a static flag + writeup
  requirement is also fine for an HTB-style submission).

**Stage 6b — Kerberoast**
- Graph shows `svc-sql` has an SPN → Kerberoastable.
- Request the TGS (`impacket-GetUserSPNs` or `bloodhound`-informed
  `kerberoast`), crack offline.
- Flag 7: on authenticating as `svc-sql` (SMB/LDAP bind).

**Stage 6c — ACL abuse #1: Helpdesk → svc-backup-agent**
- Separately, graph shows `Helpdesk-L1` (domain-user's group) has
  `ForceChangePassword` over `svc-backup-agent`.
- Player resets `svc-backup-agent`'s password directly (no cracking
  needed) — this is the "cheap" edge, intentionally parallel/independent
  of the Kerberoast path so there are two valid routes in, which is
  more realistic and more interesting for a BloodHound exercise than
  one linear chain.
- Not required for the critical path if 6b/6d is in it — keep it as a
  genuine alternate route, not a detour. Flag 8 (optional) if you want
  to reward finding/using it.

**Stage 6d — ACL abuse #2: SQL-Admins → svc-dcsync-agent**
- `svc-sql` (from 6b) is a member of `SQL-Admins`, which has
  **GenericAll** over `svc-dcsync-agent`.
- GenericAll → reset `svc-dcsync-agent`'s password (or add an SPN /
  shadow cred if you later get delegation working — password reset
  is the reliable Samba-safe move).
- Flag 9: on authenticating as `svc-dcsync-agent`.

**Stage 6e — DCSync → domain compromise**
- `svc-dcsync-agent` holds the Replicating Directory Changes rights
  set up in §2 → `impacket-secretsdump -just-dc-user Administrator
  oblivion.local/svc-dcsync-agent:<newpw>@10.77.114.10`
- Dump `Administrator`'s NTLM hash (and `krbtgt` while they're at it,
  for a stretch golden-ticket exercise).
- Pass-the-hash / overpass-the-hash to `DC-SRV01` as `Administrator`.
- Flag 10 (final): same placement as old flag 6, `/root/flag6.txt` on
  `DC-SRV01` — just re-triggered via DCSync+PtH instead of a leaked
  plaintext password.

## 4. Files to change

- `hosts/dc-srv01/entrypoint.sh` — add the OU/user/group/SPN/ACL
  provisioning block from §2 (all idempotent, guarded like the
  existing provisioning check).
- `hosts/dc-srv01/vuln-checklist.md` — rewrite the "Intended
  Vulnerabilities" section to list Kerberoasting, AS-REP roasting,
  the two ACL edges, and the DCSync right, with the exact
  `samba-tool dsacl` commands used so you (or an HTB reviewer) can
  verify the ACLs are exactly what's intended and nothing extra
  leaked in.
- `hosts/pc-srv01/Dockerfile` + `entrypoint.sh` — **remove** the
  `/opt/domain_sync/dc_replication.conf` plaintext-DA-creds file and
  the `sync-dc` script entirely. Replace with nothing (or a decoy
  that points at the GPP cpassword red herring from §2) — the whole
  point is that creds no longer sit in a text file.
- `hosts/pc-srv01/vuln-checklist.md` — update to reflect "domain
  member foothold only; no credential disclosure beyond this host."
- `plan/02-vulnerability-chain.md` — replace the Stage 6 section and
  flag table with a pointer to this file, update flag count 6 → 10.
- `secrets/flags/` — generate flag6.txt through flag10.txt per the
  new placements; retire the single old flag6.txt.
- `scripts/range-verifier.py` / `VERIFICATION-REPORT.md` — extend
  verification to check: SPN exists on svc-sql, UF_DONT_REQUIRE_PREAUTH
  set on svc-backup-agent, the two ACL grants resolve via `samba-tool
  dsacl get`, and the DCSync extended rights are present only on
  svc-dcsync-agent (not accidentally inherited by Domain Users).

## 5. Stretch goals (only if Samba cooperates — test in isolation first)

- **Unconstrained delegation** on a decoy print/file server host —
  Samba's support here is partial; validate a TGT actually lands in
  the ccache before building a flag around it.
- **Shadow credentials** (`msDS-KeyCredentialLink` abuse via
  Certipy/Whisker-equivalent) — generally not reliably supported on
  Samba AD without ADCS, which you don't have. Skip unless you stand
  up a real CA.
- **Golden ticket** using the krbtgt hash pulled in Stage 6e as a
  closing "now you own the domain forever" flourish/epilogue flag
  rather than a required stage.
- **Tiering visualization** — since you're already building a
  cinematic flag-submission site, BloodHound's own graph export
  (or a Neo4j screenshot) could be a nice "trophy" artifact players
  submit alongside flags for the HTB write-up.

## 6. Verification checklist before calling this done

- [ ] `bloodhound-python` run as `domain-user` with anonymous bind
      disabled successfully builds a graph showing both ACL edges
      and the Kerberoastable/AS-REP-roastable accounts.
- [ ] Kerberoasting `svc-sql` yields a crackable (not instant, not
      infeasible) hash with your chosen wordlist/ruleset.
- [ ] AS-REP roasting `svc-backup-agent` works without needing any
      prior credential (pre-auth truly disabled).
- [ ] `samba-tool dsacl get` confirms `Helpdesk-L1` → `ForceChangePassword`
      on `svc-backup-agent`, and `SQL-Admins` → `GenericAll` on
      `svc-dcsync-agent`, with no broader ACEs leaked onto
      `Domain Users` / `Everyone`.
- [ ] `svc-dcsync-agent` has DS-Replication-Get-Changes[-All] at the
      domain root; no other low-priv principal does.
- [ ] `secretsdump -just-dc-user Administrator` succeeds using only
      `svc-dcsync-agent`'s creds, with no other path to those rights.
- [ ] Old plaintext DA-credential file is gone from `pc-srv01`; a
      full filesystem grep on that host for the domain admin password
      string comes back empty.
