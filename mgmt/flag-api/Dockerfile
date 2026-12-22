FROM python:3.11-alpine

LABEL org.opencontainers.image.title="DARTH OBLIVION - FLAG-API"
LABEL range.segment="mgmt-net"

WORKDIR /app

RUN apk add --no-cache sqlite bash

COPY app.py generate.py /app/
RUN chmod +x /app/generate.py /app/app.py

ENV SCORING_DB=/data/scoring.db
ENV PORT=8000

EXPOSE 8000
CMD ["python3", "/app/app.py"]
