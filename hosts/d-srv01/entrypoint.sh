#!/bin/bash
set -e

if [ -f /run/flag-secrets/flag1.txt ]; then
    install -o www-data -g www-data -m 0644 /run/flag-secrets/flag1.txt /var/www/flag1.txt
else
    echo "[-] Missing mounted secret /run/flag-secrets/flag1.txt" >&2
    exit 1
fi

if [ -f /run/flag-secrets/flag2.txt ]; then
    install -o root -g root -m 0600 /run/flag-secrets/flag2.txt /root/flag2.txt
else
    echo "[-] Missing mounted secret /run/flag-secrets/flag2.txt" >&2
    exit 1
fi

# The secrets are bind-mounted from the range checkout, which may live on a
# filesystem where chmod does not stick (e.g. WSL drvfs /mnt/c is always 777),
# leaving the raw flag files world-readable. Lock the mount directory after use.
chmod 700 /run/flag-secrets

exec apache2ctl -D FOREGROUND
