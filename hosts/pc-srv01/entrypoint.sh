#!/bin/bash
set -e

# Configure krb5.conf with explicit KDC mapping to DC-SRV01
cat <<'EOF' > /etc/krb5.conf
[libdefaults]
	default_realm = OBLIVION.LOCAL
	dns_lookup_realm = false
	dns_lookup_kdc = false

[realms]
OBLIVION.LOCAL = {
	kdc = 10.77.114.10
	admin_server = 10.77.114.10
	default_domain = oblivion.local
}

[domain_realm]
	.oblivion.local = OBLIVION.LOCAL
	oblivion.local = OBLIVION.LOCAL
EOF

if [ -f /run/flag-secrets/flag5.txt ]; then
    install -o domain-user -g domain-user -m 0640 /run/flag-secrets/flag5.txt /home/domain-user/flag5.txt
else
    echo "[-] Missing mounted secret /run/flag-secrets/flag5.txt" >&2
    exit 1
fi

# Lock the raw secret mount (host chmod may not stick on drvfs/WSL paths).
chmod 700 /run/flag-secrets

exec /usr/sbin/sshd -D
