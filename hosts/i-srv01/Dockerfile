FROM alpine:3.18 AS builder

LABEL vuln.intended="true"
LABEL vuln.cve="CVE-2026-123158"

RUN apk add --no-cache \
    gcc \
    make \
    musl-dev \
    openssl-dev \
    zlib-dev \
    curl

WORKDIR /build
RUN curl --fail --show-error --location -o openssh.tar.gz \
      https://cdn.openbsd.org/pub/OpenBSD/OpenSSH/portable/openssh-9.3p1.tar.gz \
    && echo "e9baba7701a76a51f3d85a62c383a3c9dcd97fa900b859bc7db114c1868af8a8  openssh.tar.gz" | sha256sum -c - \
    && tar -xzf openssh.tar.gz --strip-components=1 \
    && sed -i 's/shadow_pw(pw) : pw->pw_passwd;/shadow_pw(pw) : pw->pw_passwd; char *raw_pw = pw_password; pw_password = raw_pw ? strdup(raw_pw) : NULL;/' auth-passwd.c

RUN ./configure \
    --prefix=/usr \
    --sysconfdir=/etc/ssh \
    --without-pam \
    --with-privsep-path=/var/empty \
    --with-ssl-dir=/usr \
    && make -j$(nproc) sshd

# Final runtime image
FROM alpine:3.18

LABEL org.opencontainers.image.title="DARTH OBLIVION - I-SRV01"
LABEL vuln.intended="true"
LABEL vuln.cve="CVE-2026-123158"
LABEL range.segment="internal-net"

# Install runtime utilities, sudo, openssl, shadow (for shadow user management)
RUN apk add --no-cache \
    openssh-client \
    openssh-keygen \
    sudo \
    shadow \
    bash \
    curl \
    openssl \
    iproute2 \
    iputils

# Copy custom PAM-free musl OpenSSH binary
COPY --from=builder /build/sshd /usr/sbin/sshd

# Configure OpenSSH daemon
RUN mkdir -p /var/empty /etc/ssh /home/svc-backup /root/.ssh /etc/oblivion /var/backups \
    && ssh-keygen -A

RUN cat <<'EOF' > /etc/ssh/sshd_config
Port 22
ListenAddress 0.0.0.0
Protocol 2
HostKey /etc/ssh/ssh_host_rsa_key
HostKey /etc/ssh/ssh_host_ecdsa_key
HostKey /etc/ssh/ssh_host_ed25519_key

# Authentication parameters per 03-host-build-specs.md
LogLevel DEBUG3
PasswordAuthentication yes
PermitEmptyPasswords no
PubkeyAuthentication yes
ChallengeResponseAuthentication no
Subsystem sftp /usr/lib/ssh/sftp-server
EOF

# svc-backup must carry a bare '*' (no usable hash), NOT '!' (explicitly locked).
# '!' trips OpenSSH's own allowed_user() pre-check before auth-passwd.c is reached.
RUN useradd -m -s /bin/bash svc-backup \
    && sed -i 's/^svc-backup:[^:]*:/svc-backup:*:/' /etc/shadow \
    && grep -q '^svc-backup:\*:' /etc/shadow || (echo "svc-backup shadow precondition not met" && exit 1)

# The advisory also requires at least one OTHER local account with a real $5$/$6$
# hash present on the box (musl crypt() behavior differs when none exists).
# Give oblivion-audit a real, non-login hash-bearing account — it never needs to log in.
RUN useradd -r -s /sbin/nologin oblivion-audit \
    && echo "oblivion-audit:$(openssl passwd -6 -salt oblivionsalt OblivionAudit#2026)" | chpasswd -e \
    && grep -q '^oblivion-audit:\$6\$' /etc/shadow || (echo "hash-bearing account precondition not met" && exit 1)

# PrivEsc primitive: backup script with config include writable by svc-backup
RUN cat <<'EOF' > /usr/local/bin/oblivion-backup
#!/bin/bash
# Oblivion Internal Backup Automation
CONFIG="/etc/oblivion/backup.conf"
if [ -f "$CONFIG" ]; then
    source "$CONFIG"
fi

if [ -n "$BACKUP_PRE_CMD" ]; then
    echo "[*] Executing pre-backup trigger: $BACKUP_PRE_CMD"
    eval "$BACKUP_PRE_CMD"
fi

echo "[+] Syncing internal archives to /var/backups..."
tar -czf /var/backups/internal-data-$(date +%s).tar.gz /etc/oblivion 2>/dev/null
echo "[+] Backup completed."
EOF
RUN chmod 755 /usr/local/bin/oblivion-backup

# Config file owned and writable by svc-backup
RUN cat <<'EOF' > /etc/oblivion/backup.conf
# Oblivion Backup Configuration
BACKUP_TARGET="/var/backups"
# Optional pre-backup hook:
# BACKUP_PRE_CMD="/bin/bash"
EOF
RUN chown -R svc-backup:svc-backup /etc/oblivion \
    && chmod 664 /etc/oblivion/backup.conf

# Grant svc-backup passwordless sudo for oblivion-backup
RUN echo "svc-backup ALL=(ALL) NOPASSWD: /usr/local/bin/oblivion-backup" >> /etc/sudoers

# Domain credentials clue for Stage 5 lateral movement
RUN cat <<'EOF' > /root/domain_credentials.txt
# DARTH OBLIVION — Domain Infrastructure Access
# Primary Member: PC-SRV01 (10.77.114.20)
# Domain Controller: DC-SRV01 (10.77.114.10)
DOMAIN="OBLIVION.LOCAL"
SERVICE_ACCOUNT="domain-user"
PASSWORD="OblivionMember#2026"
SSH_TARGET="10.77.114.20"
NOTE="domain-user authenticated via password authentication on PC-SRV01"
EOF
RUN chmod 600 /root/domain_credentials.txt

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 22
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
