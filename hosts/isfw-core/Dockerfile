FROM alpine:3.18

LABEL org.opencontainers.image.title="DARTH OBLIVION - ISFW-CORE"
LABEL vuln.intended="false"
LABEL vuln.cve="N/A"
LABEL range.segment="dmz-net,internal-net,domain-net,mgmt-net"

RUN sed -i 's|https://|http://|g' /etc/apk/repositories \
    && apk add --no-cache \
    nftables \
    iproute2 \
    conntrack-tools \
    curl \
    tcpdump \
    && apk add --no-cache python3 \
    && apk add --no-cache suricata \
    && mkdir -p /etc/nftables /etc/suricata/rules /var/log/suricata /var/run/suricata

COPY nftables.rules /etc/nftables/isfw.rules
COPY suricata.yaml /etc/suricata/suricata.yaml
COPY rules/local.rules /etc/suricata/rules/local.rules
COPY ship_logs.py /usr/local/bin/ship_logs.py
COPY entrypoint.sh /usr/local/bin/entrypoint.sh

RUN sed -i 's/\r$//' /etc/nftables/isfw.rules /etc/suricata/suricata.yaml /etc/suricata/rules/local.rules /usr/local/bin/ship_logs.py /usr/local/bin/entrypoint.sh \
    && chmod 644 /etc/nftables/isfw.rules /etc/suricata/suricata.yaml /etc/suricata/rules/local.rules \
    && chmod +x /usr/local/bin/ship_logs.py /usr/local/bin/entrypoint.sh \
    && touch /etc/suricata/classification.config /etc/suricata/reference.config \
    && suricata -T -c /etc/suricata/suricata.yaml

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
