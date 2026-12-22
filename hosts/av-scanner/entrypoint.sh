#!/bin/sh
set -e

mkdir -p /var/log/av
exec python3 /app/scanner.py
