FROM alpine:3.18

LABEL org.opencontainers.image.title="DARTH OBLIVION - I-SRV01 (PATCHED)"
LABEL vuln.intended="false"
LABEL vuln.cve="N/A"
LABEL range.segment="internal-net"

# Install stock patched OpenSSH pinned to 9.3_p2-r4
RUN apk add --no-cache "openssh-server=9.3_p2-r4" \
    openssh-client \
    openssh-keygen \
    sudo \
    shadow \
    bash \
    curl \
    iproute2 \
    iputils \
    && apk info openssh-server | grep -q '9.3_p2-r4' \
       || (echo "resolved openssh-server version drifted from pin" && exit 1)

RUN mkdir -p /var/empty /etc/ssh /home/svc-backup /root/.ssh /etc/oblivion /var/backups \
    && ssh-keygen -A

RUN cat <<'EOF' > /etc/ssh/sshd_config
Port 22
ListenAddress 0.0.0.0
Protocol 2
HostKey /etc/ssh/ssh_host_rsa_key
HostKey /etc/ssh/ssh_host_ecdsa_key
HostKey /etc/ssh/ssh_host_ed25519_key

PasswordAuthentication yes
PermitEmptyPasswords no
PubkeyAuthentication yes
ChallengeResponseAuthentication no
Subsystem sftp /usr/lib/ssh/sftp-server
EOF

# Create svc-backup service account with shadow password * (unusable hash, patched openssh rejects overlong auth)
RUN useradd -m -s /bin/bash svc-backup \
    && sed -i 's/^svc-backup:[^:]*:/svc-backup:*:/' /etc/shadow

EXPOSE 22
CMD ["/usr/sbin/sshd", "-D", "-e"]
