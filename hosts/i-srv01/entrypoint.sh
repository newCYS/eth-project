#!/bin/bash
set -e

if [ -f /run/flag-secrets/flag3.txt ]; then
    install -o svc-backup -g svc-backup -m 0640 /run/flag-secrets/flag3.txt /home/svc-backup/flag3.txt
else
    echo "[-] Missing mounted secret /run/flag-secrets/flag3.txt" >&2
    exit 1
fi

if [ -f /run/flag-secrets/flag4.txt ]; then
    install -o root -g root -m 0600 /run/flag-secrets/flag4.txt /root/flag4.txt
else
    echo "[-] Missing mounted secret /run/flag-secrets/flag4.txt" >&2
    exit 1
fi

# Lock the raw secret mount (host chmod may not stick on drvfs/WSL paths).
chmod 700 /run/flag-secrets

exec /usr/sbin/sshd -D -e
