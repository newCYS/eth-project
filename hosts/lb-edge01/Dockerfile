# Stage 1: Build static coraza-spoa v0.9.1 (embeds Coraza v3 + OWASP CRS v4)
FROM golang:1.25-alpine AS coraza-builder

RUN apk add --no-cache git
WORKDIR /src
RUN git clone --depth 1 --branch v0.9.1 https://github.com/corazawaf/coraza-spoa.git . \
    && CGO_ENABLED=0 go build -ldflags="-s -w" -o /usr/local/bin/coraza-spoa .

# Stage 2: HAProxy 2.9 + Coraza SPOA WAF on LB-EDGE01
FROM haproxy:2.9-alpine

LABEL org.opencontainers.image.title="DARTH OBLIVION - LB-EDGE01"
LABEL vuln.intended="false"
LABEL vuln.cve="N/A"
LABEL range.segment="edge-net,dmz-net"

USER root
RUN apk add --no-cache openssl iproute2 nftables python3 \
    && mkdir -p /etc/haproxy/certs /etc/coraza-spoa /etc/nftables /var/log/haproxy \
    && openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
       -keyout /etc/haproxy/certs/oblivion.key \
       -out /etc/haproxy/certs/oblivion.crt \
       -subj "/C=US/ST=Range/L=Lab/O=OblivionCorp/OU=Edge/CN=www.oblivion.local" \
       -addext "subjectAltName=DNS:oblivion.local,DNS:www.oblivion.local,DNS:dev.oblivion.local,DNS:admin.oblivion.local" \
       -addext "extendedKeyUsage=serverAuth" \
    && cat /etc/haproxy/certs/oblivion.crt /etc/haproxy/certs/oblivion.key > /etc/haproxy/certs/oblivion.pem \
    && chmod 600 /etc/haproxy/certs/oblivion.pem

COPY --from=coraza-builder /usr/local/bin/coraza-spoa /usr/local/bin/coraza-spoa
COPY coraza-spoa.yaml /etc/coraza-spoa/coraza-spoa.yaml
COPY coraza.cfg /usr/local/etc/haproxy/coraza.cfg
COPY haproxy.cfg /usr/local/etc/haproxy/haproxy.cfg
COPY edge-fw.rules /etc/nftables/edge-fw.rules
COPY ship_waf_logs.py /usr/local/bin/ship_waf_logs.py
COPY entrypoint.sh /usr/local/bin/entrypoint.sh

RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh /usr/local/bin/ship_waf_logs.py /usr/local/etc/haproxy/haproxy.cfg /usr/local/etc/haproxy/coraza.cfg /etc/coraza-spoa/coraza-spoa.yaml /etc/nftables/edge-fw.rules \
    && chmod +x /usr/local/bin/entrypoint.sh /usr/local/bin/ship_waf_logs.py \
    && haproxy -c -f /usr/local/etc/haproxy/haproxy.cfg

EXPOSE 80 443
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
