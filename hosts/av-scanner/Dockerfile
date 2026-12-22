FROM python:3.11-alpine

LABEL org.opencontainers.image.title="DARTH OBLIVION - AV & File Integrity Scanner"
LABEL range.segment="mgmt-net"

RUN apk add --no-cache ca-certificates

WORKDIR /app
COPY scanner.py /app/scanner.py
COPY entrypoint.sh /app/entrypoint.sh

RUN chmod +x /app/scanner.py /app/entrypoint.sh

ENTRYPOINT ["/app/entrypoint.sh"]
