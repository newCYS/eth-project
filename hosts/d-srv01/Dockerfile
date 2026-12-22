# Stage 1: Build intentional SUID decoy binary without leaving gcc in final runtime image
FROM ubuntu:20.04 AS decoy-builder

ENV DEBIAN_FRONTEND=noninteractive
RUN sed -i 's|http://archive.ubuntu.com|http://mirrors.edge.kernel.org|g' /etc/apt/sources.list \
    && apt-get update && apt-get install -y --no-install-recommends gcc libc6-dev \
    && rm -rf /var/lib/apt/lists/*

COPY audit-find.c /tmp/audit-find.c
RUN gcc -O2 /tmp/audit-find.c -o /tmp/audit-find

# Stage 2: Hardened D-SRV01 runtime image (CVE-2021-3156 Baron Samedit only privesc path)
FROM ubuntu:20.04

LABEL org.opencontainers.image.title="DARTH OBLIVION - D-SRV01"
LABEL vuln.intended="true"
LABEL vuln.cve="CWE-22,CWE-78,CVE-2021-3156"
LABEL range.segment="dmz-net"

ENV DEBIAN_FRONTEND=noninteractive

# Install Apache, PHP, core diagnostic tools, openssh-client (for Stage 4 pivot), and pinned sudo.
# Deliberately excludes cgroup-tools, kmod, python3, nc/netcat, policykit-1, and build-essential/gcc.
# Pin sudo=1.8.31-1ubuntu1 (Focal GA build, vulnerable to CVE-2021-3156 "Baron Samedit";
# focal-updates/focal-security carry 1.8.31-1ubuntu1.5 which includes the USN-4705-1 patch).
# No sudoers rules are added for www-data or any other user — CVE-2021-3156 triggers pre-auth.
RUN sed -i 's|http://archive.ubuntu.com|http://mirrors.edge.kernel.org|g' /etc/apt/sources.list \
    && apt-get update && apt-get install -y --no-install-recommends \
    apache2 \
    php \
    php-cli \
    php-sqlite3 \
    sqlite3 \
    libapache2-mod-php \
    iputils-ping \
    iproute2 \
    curl \
    openssh-client \
    sudo=1.8.31-1ubuntu1 \
    && apt-mark hold sudo \
    && rm -rf /var/lib/apt/lists/* \
    && dpkg --purge --force-depends libcap2-bin

# Configure Apache virtual hosts and modules
RUN a2enmod rewrite
COPY apache/vhosts.conf /etc/apache2/sites-available/000-default.conf

# Copy web applications
COPY webroot/www /var/www/html/www
COPY webroot/dev /var/www/html/dev
COPY webroot/admin /var/www/html/admin

# Create data directory and seed SQLite store database at build time
RUN mkdir -p /var/www/data
COPY seed-store.sql /tmp/seed-store.sql
RUN sqlite3 /var/www/data/store.db < /tmp/seed-store.sql \
    && rm -f /tmp/seed-store.sql \
    && chown -R www-data:www-data /var/www/data \
    && chmod 775 /var/www/data \
    && chmod 664 /var/www/data/store.db

# Install SUID decoy binary (/usr/local/bin/audit-find wraps /usr/bin/find but drops privs & sanitizes env)
COPY --from=decoy-builder /tmp/audit-find /usr/local/bin/audit-find
RUN chown root:root /usr/local/bin/audit-find && chmod 4755 /usr/local/bin/audit-find

# Align the NSS service layout with stock Ubuntu 20.04 (which lists "systemd" after
# "files" for passwd/group). The public blasty/CVE-2021-3156 target 1 heap grooming is
# tuned to that two-service layout; on the bare minimal image ("files" only) the
# overflow misses the service_user chunk. libnss_systemd need not be installed --
# glibc simply falls through to the next service when it cannot be loaded.
RUN sed -i 's/^passwd:.*/passwd: files systemd/; s/^group:.*/group: files systemd/' /etc/nsswitch.conf

# Create backup directory disclosing admin portal credentials via LFI
RUN mkdir -p /var/backups
RUN cat <<'EOF' > /var/backups/admin_auth.cfg
# OBLIVION CORP — Automated Configuration Backup
# Node: D-SRV01
# Generated: 2026-11-01

[admin_portal]
service_endpoint=http://admin.oblivion.local
operator_username=admin
operator_keyphrase=OblivionControl#2026
role=infrastructure_operator

[internal_sync]
note="Nightly sync configured with svc-backup@10.77.113.10"
EOF
RUN chmod 644 /var/backups/admin_auth.cfg

# Stage 4 discovery clue: backup job referencing svc-backup@10.77.113.10
RUN mkdir -p /opt/sync /root/.ssh /etc/cron.d
RUN cat <<'EOF' > /opt/sync/backup.sh
#!/bin/bash
# Oblivion Nightly Synchronizer
# Internal backup target: I-SRV01 (Alpine Linux 3.18 / Musl)
TARGET="svc-backup@10.77.113.10"
echo "[*] Connecting to internal backup host ${TARGET}..."
ssh -o BatchMode=no -o StrictHostKeyChecking=no -o ConnectTimeout=5 ${TARGET} "cat /etc/alpine-release"
EOF
RUN chmod +x /opt/sync/backup.sh

RUN cat <<'EOF' > /etc/cron.d/backup-sync
# Synchronize logs with internal backup server
*/15 * * * * root /opt/sync/backup.sh >/dev/null 2>&1
EOF
RUN chmod 644 /etc/cron.d/backup-sync

# Set up runtime directories and permissions
RUN chown -R www-data:www-data /var/www/html /var/www/data \
    && chmod -R 755 /var/www/html \
    && chmod 775 /var/www/data \
    && chmod 664 /var/www/data/store.db

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
