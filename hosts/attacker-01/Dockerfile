# Stage 1: Build the canonical public CVE-2021-3156 PoC (blasty) against glibc 2.31
# so the trigger and the malicious NSS object match D-SRV01's Ubuntu 20.04 runtime.
# Pinned upstream commit: da68f7c1a2961595a3226b903f1fc180b8824255
FROM ubuntu:20.04 AS cve-2021-3156-builder

ENV DEBIAN_FRONTEND=noninteractive
RUN sed -i 's|http://archive.ubuntu.com|http://mirrors.edge.kernel.org|g' /etc/apt/sources.list \
    && apt-get update && apt-get install -y --no-install-recommends \
    gcc libc6-dev make git ca-certificates \
    && rm -rf /var/lib/apt/lists/*

# Dockerfile COPY cannot address the upstream filename's embedded space, so keep a
# space-free copy in the image; the verifier restores "P0P_SH3LLZ_ .so.2" on the target.
WORKDIR /src
RUN git clone https://github.com/blasty/CVE-2021-3156.git /src \
    && git checkout da68f7c1a2961595a3226b903f1fc180b8824255 \
    && make \
    && cp 'libnss_X/P0P_SH3LLZ_ .so.2' libnss_X/P0P_SH3LLZ.so.2

# Stage 2: Attacker operations console
FROM debian:bookworm-slim

LABEL org.opencontainers.image.title="DARTH OBLIVION - ATTACKER-01"
LABEL range.segment="edge-net,player-net"

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
    nmap \
    curl \
    wget \
    iproute2 \
    iputils-ping \
    dnsutils \
    sshpass \
    openssh-client \
    proxychains4 \
    socat \
    netcat-traditional \
    smbclient \
    ldap-utils \
    python3 \
    python3-pip \
    python3-venv \
    ca-certificates \
    git \
    sudo \
    && rm -rf /var/lib/apt/lists/*

# Install offensive Python packages (impacket, bloodhound-python, requests) inside a venv
RUN python3 -m venv /opt/offensive-tools \
    && /opt/offensive-tools/bin/pip install --no-cache-dir --default-timeout=100 requests impacket bloodhound-python

ENV PATH="/opt/offensive-tools/bin:${PATH}"

# Copy AD Speedrun module suite
COPY ad-speedrun /root/ad-speedrun
RUN chmod +x /root/ad-speedrun/*.sh

# CVE-2021-3156 exploitation artifacts (consumed by scripts/range-verifier.py)
COPY --from=cve-2021-3156-builder /src/sudo-hax-me-a-sandwich /opt/cve-2021-3156/sudo-hax-me-a-sandwich
COPY --from=cve-2021-3156-builder /src/libnss_X/P0P_SH3LLZ.so.2 /opt/cve-2021-3156/libnss_X/P0P_SH3LLZ.so.2

# Configure default proxychains and static DNS hosts
RUN cat <<'EOF' > /etc/proxychains4.conf
strict_chain
proxy_dns
remote_dns_subnet 224
tcp_read_time_out 15000
tcp_connect_time_out 8000
[ProxyList]
socks5 127.0.0.1 1080
EOF

RUN echo "10.77.111.10 oblivion.local www.oblivion.local dev.oblivion.local admin.oblivion.local" >> /etc/hosts.range

# Startup script to apply hosts entries and launch bash
RUN cat <<'EOF' > /entrypoint.sh
#!/bin/bash
cat /etc/hosts.range >> /etc/hosts 2>/dev/null || true
echo "=================================================================="
echo " DARTH OBLIVION — Offensive Operations Console [ATTACKER-01]"
echo " Edge-Net IP: 10.77.111.50  |  Player-Net IP: 172.21.0.50"
echo " Initial Scan Target: 10.77.111.10 (LB-EDGE01)"
echo " Scoreboard / Telemetry: http://172.21.0.10:8000"
echo "=================================================================="
exec "$@"
EOF
RUN chmod +x /entrypoint.sh

WORKDIR /root
ENTRYPOINT ["/entrypoint.sh"]
CMD ["sleep", "infinity"]
