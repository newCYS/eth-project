#!/usr/bin/env bash
# DARTH OBLIVION — AD Pentest Speedrun Orchestrator (Stages 6 - 10)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MODE="live"

for arg in "$@"; do
    case "$arg" in
        --mode=rehearsal) MODE="rehearsal" ;;
        --mode=live) MODE="live" ;;
        -h|--help)
            echo "Usage: $0 [--mode=live|rehearsal]"
            echo "  --mode=live       Pause and wait for [Enter] between stages for narration (default)"
            echo "  --mode=rehearsal  Run stages 6-10 back-to-back unattended"
            exit 0
            ;;
    esac
done

START_TIME=$(date +%s)
FLAGS_CAPTURED=5 # Assuming flags 1-5 already captured

pause_step() {
    local next_stage="$1"
    if [ "$MODE" = "live" ]; then
        echo ""
        echo -e "\e[1;33m>>> Press [ENTER] to execute Stage ${next_stage} (or Ctrl+C to abort) <<<\e[0m"
        read -r
    fi
}

print_header() {
    local stage_num="$1"
    local stage_desc="$2"
    local now=$(date +%s)
    local elapsed=$((now - START_TIME))
    local elapsed_m=$((elapsed / 60))
    local elapsed_s=$((elapsed % 60))

    echo ""
    echo "=================================================================="
    echo " DARTH OBLIVION // AD SPEEDRUN [STAGE ${stage_num}/10]"
    echo " Target: ${stage_desc}"
    echo " Progress: ${FLAGS_CAPTURED}/10 Flags | Elapsed: ${elapsed_m}m ${elapsed_s}s | Mode: ${MODE}"
    echo "=================================================================="
}

run_stage() {
    local stage_num="$1"
    local script_name="$2"
    local stage_desc="$3"

    print_header "${stage_num}" "${stage_desc}"
    
    local cmd="bash ${SCRIPT_DIR}/${script_name}"
    if ! bash "${SCRIPT_DIR}/${script_name}"; then
        echo ""
        echo "[-] ERROR: Stage ${stage_num} failed!" >&2
        echo "[-] Failed Command: ${cmd}" >&2
        exit 1
    fi

    FLAGS_CAPTURED=$((FLAGS_CAPTURED + 1))
}

echo "=================================================================="
echo " DARTH OBLIVION // AD PENTEST SPEEDRUN MODULE SUITE"
echo " Orchestrator Mode: ${MODE}"
echo "=================================================================="

# Stage 6: Recon & BloodHound / SYSVOL
pause_step "6 (Recon)"
run_stage 6 "enum.sh" "Domain Topology & BloodHound Collection (Flag 6)"

# Stage 7: Kerberoasting svc-sql
pause_step "7 (Kerberoast)"
run_stage 7 "kerberoast.sh" "Kerberoasting svc-sql SPN (Flag 7)"

# Stage 8: ACL Abuse #1 (Helpdesk-L1 -> svc-backup-agent)
pause_step "8 (ACL Abuse #1)"
run_stage 8 "acl-abuse-helpdesk.sh" "Helpdesk-L1 ForceChangePassword over svc-backup-agent (Flag 8)"

# Stage 9: ACL Abuse #2 (SQL-Admins -> svc-dcsync-agent)
pause_step "9 (ACL Abuse #2)"
run_stage 9 "acl-abuse-tier0.sh" "SQL-Admins GenericAll over svc-dcsync-agent (Flag 9)"

# Stage 10: DCSync & PtH Administrator
pause_step "10 (DCSync)"
run_stage 10 "dcsync.sh" "DCSync Replication & Pass-the-Hash Root (Flag 10)"

TOTAL_TIME=$(($(date +%s) - START_TIME))
TOTAL_M=$((TOTAL_TIME / 60))
TOTAL_S=$((TOTAL_TIME % 60))

echo ""
echo "=================================================================="
echo " [!] ALL ACTIVE DIRECTORY STAGES (6-10) COMPLETED SUCCESSFULLY!"
echo "     Final Score: 10/10 Flags Captured"
echo "     Total Duration: ${TOTAL_M}m ${TOTAL_S}s"
echo "=================================================================="
