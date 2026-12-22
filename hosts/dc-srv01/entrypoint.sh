#!/bin/bash
set -e

# Initialize Samba AD Domain Controller if not already provisioned
if [ ! -f /etc/samba/smb.conf.provisioned ]; then
    echo "[*] Provisioning Samba Active Directory Domain Controller for OBLIVION.LOCAL..."
    rm -f /etc/samba/smb.conf /etc/krb5.conf

    samba-tool domain provision \
        --server-role=dc \
        --use-rfc2307 \
        --dns-backend=SAMBA_INTERNAL \
        --realm=OBLIVION.LOCAL \
        --domain=OBLIVION \
        --adminpass="OblivionDomainAdmin#2026"

    # Configure Kerberos realm
    cp /var/lib/samba/private/krb5.conf /etc/krb5.conf

    # Relax password complexity settings to allow weak/seasonal service passwords
    echo "[*] Relaxing domain password policy..."
    samba-tool domain passwordsettings set \
        --complexity=off \
        --history-length=0 \
        --min-pwd-age=0 \
        --max-pwd-age=0 \
        --min-pwd-length=6

    # Configure smb.conf: disable anonymous LDAP enumeration and define restricted shares with strict valid users
    echo "[*] Configuring smb.conf global options and secure staging shares..."
    sed -i '/\[global\]/a \    ldap server require strong auth = no\n    restrict anonymous = 2' /etc/samba/smb.conf

    cat <<'EOF' >> /etc/samba/smb.conf

[sql-backup]
    comment = MSSQL Staging and Backup Storage
    path = /var/lib/samba/shares/sql-backup
    read only = yes
    guest ok = no
    valid users = @"SQL-Admins", svc-sql, Administrator

[backup]
    comment = Disaster Recovery Backup Share
    path = /var/lib/samba/shares/backup
    read only = yes
    guest ok = no
    valid users = svc-backup-agent, Administrator

[tier0-staging]
    comment = Tier 0 DC Replication Staging
    path = /var/lib/samba/shares/tier0-staging
    read only = yes
    guest ok = no
    valid users = svc-dcsync-agent, Administrator

[admin$]
    comment = Administrative Root Share
    path = /root
    read only = yes
    browseable = no
    guest ok = no
    valid users = Administrator, @"Domain Admins"
EOF

    # Create share directories with strict permissions
    mkdir -p /var/lib/samba/shares/sql-backup \
             /var/lib/samba/shares/backup \
             /var/lib/samba/shares/tier0-staging \
             /var/lib/samba/sysvol/oblivion.local/scripts
    chmod 755 /var/lib/samba/shares/sql-backup \
              /var/lib/samba/shares/backup \
              /var/lib/samba/shares/tier0-staging

    # Provision OUs
    echo "[*] Provisioning Organizational Units..."
    samba-tool ou create "OU=Tier0,DC=oblivion,DC=local" || true
    samba-tool ou create "OU=ServiceAccounts,DC=oblivion,DC=local" || true
    samba-tool ou create "OU=Helpdesk,DC=oblivion,DC=local" || true
    samba-tool ou create "OU=Workstations,DC=oblivion,DC=local" || true

    # Provision Users
    echo "[*] Provisioning Domain Users and Service Accounts..."
    # 1. svc-sql (Kerberoastable via MSSQL SPN, crackable seasonal corporate password)
    samba-tool user create svc-sql 'Winter2025!' \
        --userou="OU=ServiceAccounts" \
        --description="MSSQL Database Service Account" || true
    samba-tool spn add "MSSQLSvc/d-srv02.oblivion.local:1433" svc-sql || true

    # 2. svc-backup-agent (AS-REP roastable via UF_DONT_REQUIRE_PREAUTH)
    samba-tool user create svc-backup-agent 'Summer2025!' \
        --userou="OU=ServiceAccounts" \
        --description="Disaster Recovery Backup Agent" || true
    ldbmodify -H /var/lib/samba/private/sam.ldb <<'EOF' || true
dn: CN=svc-backup-agent,OU=ServiceAccounts,DC=oblivion,DC=local
changetype: modify
replace: userAccountControl
userAccountControl: 4194816
-
EOF

    # 3. domain-user & j.khalil (Helpdesk L1 operators)
    samba-tool user create domain-user 'OblivionMember#2026' \
        --userou="OU=Helpdesk" \
        --description="Helpdesk Tier 1 Support (J. Khalil)" || true
    samba-tool user create j.khalil 'OblivionMember#2026' \
        --userou="OU=Helpdesk" \
        --description="Helpdesk Operator J. Khalil" || true

    # 4. svc-dcsync-agent (Tier0 DCSync principal, uncrackable initial password)
    samba-tool user create svc-dcsync-agent 'OblivionTier0DCSync#98421_xK7' \
        --userou="OU=Tier0" \
        --description="Directory Replication Sync Agent (Tier 0)" || true

    # Provision Groups
    echo "[*] Provisioning Security Groups and Memberships..."
    samba-tool group create Helpdesk-L1 \
        --groupou="OU=Helpdesk" \
        --description="Helpdesk Level 1 Support" || true
    samba-tool group addmembers Helpdesk-L1 domain-user,j.khalil || true

    samba-tool group create SQL-Admins \
        --groupou="OU=ServiceAccounts" \
        --description="SQL Database Administrators" || true
    samba-tool group addmembers SQL-Admins svc-sql || true

    # Configure ACL edges via samba-tool dsacl set
    echo "[*] Configuring Active Directory ACL edges..."
    HELPDESK_SID=$(samba-tool group show Helpdesk-L1 | awk -F': ' '/objectSid:/ {print $2}')
    SQL_ADMINS_SID=$(samba-tool group show SQL-Admins | awk -F': ' '/objectSid:/ {print $2}')
    BACKUP_AGENT_SID=$(samba-tool user show svc-backup-agent | awk -F': ' '/objectSid:/ {print $2}')
    DCSYNC_SID=$(samba-tool user show svc-dcsync-agent | awk -F': ' '/objectSid:/ {print $2}')

    echo "    Helpdesk-L1 SID      : ${HELPDESK_SID}"
    echo "    SQL-Admins SID       : ${SQL_ADMINS_SID}"
    echo "    svc-backup-agent SID : ${BACKUP_AGENT_SID}"
    echo "    svc-dcsync SID       : ${DCSYNC_SID}"

    # Edge 1 (Path 2): Helpdesk-L1 -> ForceChangePassword over svc-backup-agent
    if [ -n "${HELPDESK_SID}" ]; then
        samba-tool dsacl set \
            --objectdn="CN=svc-backup-agent,OU=ServiceAccounts,DC=oblivion,DC=local" \
            --sddl="(OA;;CR;00299570-246d-11d0-a768-00aa006e0529;;${HELPDESK_SID})" || true
    fi

    # Edge 2 (Path 1): SQL-Admins -> GenericAll over svc-dcsync-agent
    if [ -n "${SQL_ADMINS_SID}" ]; then
        samba-tool dsacl set \
            --objectdn="CN=svc-dcsync-agent,OU=Tier0,DC=oblivion,DC=local" \
            --sddl="(A;;GA;;;${SQL_ADMINS_SID})" || true
    fi

    # Edge 3 (Path 2 Completion): svc-backup-agent -> WriteDACL over svc-dcsync-agent
    # Allows svc-backup-agent to grant itself full control or ForceChangePassword on svc-dcsync-agent
    if [ -n "${BACKUP_AGENT_SID}" ]; then
        samba-tool dsacl set \
            --objectdn="CN=svc-dcsync-agent,OU=Tier0,DC=oblivion,DC=local" \
            --sddl="(A;;WD;;;${BACKUP_AGENT_SID})" || true
    fi

    # Edge 4: svc-dcsync-agent -> DCSync extended rights on domain root
    if [ -n "${DCSYNC_SID}" ]; then
        samba-tool dsacl set \
            --objectdn="DC=oblivion,DC=local" \
            --sddl="(OA;;CR;1131f6aa-9c07-11d1-f79f-00c04fc2dcd2;;${DCSYNC_SID})" || true
        samba-tool dsacl set \
            --objectdn="DC=oblivion,DC=local" \
            --sddl="(OA;;CR;1131f6ad-9c07-11d1-f79f-00c04fc2dcd2;;${DCSYNC_SID})" || true
    fi

    # GPP Decoy in sysvol
    echo "[*] Placing GPP decoy Groups.xml in SYSVOL..."
    cat <<'EOF' > /var/lib/samba/sysvol/oblivion.local/scripts/Groups.xml
<Groups>
  <User clsid="{22006496-981D-4916-B0E3-F5E3071375B7}" name="legacy-backup" description="Legacy Backup Service Account">
    <Properties action="U" newName="" fullName="Legacy Backup" description="Decoy Local Admin Maintenance" cpassword="txHSuN+FON+eHEW2CLseAoNpI4Cn0RKFVCwdpZ65stQ=" changeLogon="0" noChange="1" neverExpires="1" acctDisabled="0"/>
  </User>
</Groups>
EOF
    chmod 644 /var/lib/samba/sysvol/oblivion.local/scripts/Groups.xml

    touch /etc/samba/smb.conf.provisioned
    echo "[+] Samba AD provisioned successfully."
fi

# Disable SSH root login (stop root/Domain Admin password reuse)
sed -i 's/^#\?PermitRootLogin.*/PermitRootLogin no/' /etc/ssh/sshd_config
/usr/sbin/service ssh start || /usr/sbin/sshd

# Install Flag secrets into target shares
echo "[*] Installing Range Flags 6-10 with strict per-share permissions..."
mkdir -p /var/lib/samba/sysvol/oblivion.local/scripts \
         /var/lib/samba/shares/sql-backup \
         /var/lib/samba/shares/backup \
         /var/lib/samba/shares/tier0-staging

if [ -f /run/flag-secrets/flag6.txt ]; then
    install -o root -g root -m 0644 /run/flag-secrets/flag6.txt /var/lib/samba/sysvol/oblivion.local/scripts/flag6.txt
    FLAG6_VAL=$(tr -d '\r\n' < /run/flag-secrets/flag6.txt)
    ldbmodify -H /var/lib/samba/private/sam.ldb <<EOF || true
dn: CN=domain-user,OU=Helpdesk,DC=oblivion,DC=local
changetype: modify
replace: description
description: Helpdesk Tier 1 Support (J. Khalil) [Recon: ${FLAG6_VAL}]
-
EOF
fi

if [ -f /run/flag-secrets/flag7.txt ]; then
    install -o root -g root -m 0644 /run/flag-secrets/flag7.txt /var/lib/samba/shares/sql-backup/flag7.txt
fi

if [ -f /run/flag-secrets/flag8.txt ]; then
    install -o root -g root -m 0644 /run/flag-secrets/flag8.txt /var/lib/samba/shares/backup/flag8.txt
fi

if [ -f /run/flag-secrets/flag9.txt ]; then
    install -o root -g root -m 0644 /run/flag-secrets/flag9.txt /var/lib/samba/shares/tier0-staging/flag9.txt
fi

if [ -f /run/flag-secrets/flag10.txt ]; then
    install -o root -g root -m 0600 /run/flag-secrets/flag10.txt /root/flag10.txt
    ln -sf /root/flag10.txt /root/flag6.txt
fi

# Lock the raw secret mount (host chmod may not stick on drvfs/WSL paths).
chmod 700 /run/flag-secrets

echo "[*] Starting Samba Active Directory DC daemon..."
exec samba -F
