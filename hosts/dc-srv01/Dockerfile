FROM ubuntu:22.04

LABEL org.opencontainers.image.title="DARTH OBLIVION - DC-SRV01"
LABEL vuln.intended="true"
LABEL vuln.cve="SAMBA-AD-KERBEROAST"
LABEL range.segment="domain-net"

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
    samba \
    samba-dsdb-modules \
    samba-vfs-modules \
    smbclient \
    winbind \
    ldb-tools \
    krb5-user \
    krb5-config \
    ldap-utils \
    openssh-server \
    curl \
    iproute2 \
    iputils-ping \
    python3 \
    python3-cryptography \
    && rm -rf /var/lib/apt/lists/*

RUN mkdir -p /var/run/sshd /etc/samba /var/lib/samba/private /root

# Configure OpenSSH for management/administrative access
RUN cat <<'EOF' > /etc/ssh/sshd_config
Port 22
ListenAddress 0.0.0.0
PermitRootLogin yes
PasswordAuthentication yes
PubkeyAuthentication yes
Subsystem sftp /usr/lib/openssh/sftp-server
EOF

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 22 53 88 135 139 389 445 464
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
