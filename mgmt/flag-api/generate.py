#!/usr/bin/env python3
"""
DARTH OBLIVION — Cryptographic Flag Generator & Scoring DB Initializer
Generates random RXR{32_hex} flags once at range provisioning.
Only SHA-256 hashes are written to the scoring database.
Plaintext flags are output to target-specific secret directories for container mounting.
"""

import os
import sys
import uuid
import hashlib
import sqlite3
import argparse

STAGES = [
    {
        "stage": 1,
        "name": "Initial Foothold (Web RCE)",
        "host": "D-SRV01",
        "points": 100,
        "filename": "flag1.txt",
        "dest_path": "/var/www/flag1.txt",
        "owner": "www-data:www-data",
        "chmod": "0644"
    },
    {
        "stage": 2,
        "name": "D-SRV01 Local PrivEsc (CVE-2021-3156)",
        "host": "D-SRV01",
        "points": 150,
        "filename": "flag2.txt",
        "dest_path": "/root/flag2.txt",
        "owner": "root:root",
        "chmod": "0600"
    },
    {
        "stage": 3,
        "name": "SSHole Pivot (CVE-2026-123158)",
        "host": "I-SRV01",
        "points": 200,
        "filename": "flag3.txt",
        "dest_path": "/home/svc-backup/flag3.txt",
        "owner": "svc-backup:svc-backup",
        "chmod": "0640"
    },
    {
        "stage": 4,
        "name": "Internal PrivEsc (Root)",
        "host": "I-SRV01",
        "points": 150,
        "filename": "flag4.txt",
        "dest_path": "/root/flag4.txt",
        "owner": "root:root",
        "chmod": "0600"
    },
    {
        "stage": 5,
        "name": "Domain Member Foothold",
        "host": "PC-SRV01",
        "points": 150,
        "filename": "flag5.txt",
        "dest_path": "/home/domain-user/flag5.txt",
        "owner": "domain-user:domain-user",
        "chmod": "0640"
    },
    {
        "stage": 6,
        "name": "Domain Recon (BloodHound Collection)",
        "host": "DC-SRV01",
        "points": 100,
        "filename": "flag6.txt",
        "dest_path": "/var/lib/samba/sysvol/oblivion.local/scripts/flag6.txt",
        "owner": "root:root",
        "chmod": "0644"
    },
    {
        "stage": 7,
        "name": "Kerberoasting (svc-sql)",
        "host": "DC-SRV01",
        "points": 150,
        "filename": "flag7.txt",
        "dest_path": "/var/lib/samba/shares/sql-backup/flag7.txt",
        "owner": "root:root",
        "chmod": "0640"
    },
    {
        "stage": 8,
        "name": "ACL Abuse #1 (Helpdesk -> svc-backup-agent)",
        "host": "DC-SRV01",
        "points": 100,
        "filename": "flag8.txt",
        "dest_path": "/var/lib/samba/shares/backup/flag8.txt",
        "owner": "root:root",
        "chmod": "0640"
    },
    {
        "stage": 9,
        "name": "ACL Abuse #2 (SQL-Admins -> svc-dcsync-agent)",
        "host": "DC-SRV01",
        "points": 150,
        "filename": "flag9.txt",
        "dest_path": "/var/lib/samba/shares/tier0-staging/flag9.txt",
        "owner": "root:root",
        "chmod": "0640"
    },
    {
        "stage": 10,
        "name": "Domain Compromise (DCSync & DC Pwn)",
        "host": "DC-SRV01",
        "points": 250,
        "filename": "flag10.txt",
        "dest_path": "/root/flag10.txt",
        "owner": "root:root",
        "chmod": "0600"
    }
]

def init_db(db_path: str):
    os.makedirs(os.path.dirname(os.path.abspath(db_path)), exist_ok=True)
    conn = sqlite3.connect(db_path)
    cur = conn.cursor()
    cur.execute("""
        CREATE TABLE IF NOT EXISTS flags (
            stage INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            host TEXT NOT NULL,
            points INTEGER NOT NULL,
            flag_sha256 TEXT NOT NULL,
            solved BOOLEAN DEFAULT 0,
            solved_at TIMESTAMP NULL
        )
    """)
    cur.execute("""
        CREATE TABLE IF NOT EXISTS submissions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            submitted_flag_sha256 TEXT NOT NULL,
            client_ip TEXT NOT NULL,
            stage INTEGER,
            is_valid BOOLEAN NOT NULL
        )
    """)
    conn.commit()
    return conn

def generate_flags(db_path: str, output_root: str, force: bool = False):
    conn = init_db(db_path)
    cur = conn.cursor()
    cur.execute("SELECT COUNT(*) FROM flags")
    already_initialized = cur.fetchone()[0] > 0
    if already_initialized and not force:
        print("[*] Instance already initialized — no-op. Use --rotate to force.")
        conn.close()
        return

    os.makedirs(output_root, exist_ok=True)

    for item in STAGES:
        raw_hex = uuid.uuid4().hex
        plaintext = f"RXR{{{raw_hex}}}"
        flag_hash = hashlib.sha256(plaintext.encode()).hexdigest()
        cur.execute("""
            INSERT INTO flags (stage, name, host, points, flag_sha256, solved, solved_at)
            VALUES (?, ?, ?, ?, ?, 0, NULL)
            ON CONFLICT(stage) DO UPDATE SET
                flag_sha256 = excluded.flag_sha256, points = excluded.points,
                name = excluded.name, host = excluded.host,
                solved = 0, solved_at = NULL
        """, (item["stage"], item["name"], item["host"], item["points"], flag_hash))

        target_dir = os.path.join(output_root, item["host"].lower())
        os.makedirs(target_dir, exist_ok=True)
        dest = os.path.join(target_dir, item["filename"])
        tmp = dest + ".tmp"
        with open(tmp, "w", encoding="utf-8") as f:
            f.write(plaintext + "\n")
        try:
            os.chmod(tmp, int(item["chmod"], 8))
        except Exception:
            pass
        os.replace(tmp, dest)  # atomic replacement

    conn.commit()
    conn.close()
    print(f"[+] Successfully generated {len(STAGES)} flags and stored hashes in {db_path}")
    print(f"[+] Target secret files written to: {output_root}")

if __name__ == "__main__":
    p = argparse.ArgumentParser(description="DARTH OBLIVION Flag Generator")
    p.add_argument("--db", default="./data/scoring.db", help="Path to SQLite scoring database")
    p.add_argument("--out", default="./secrets/flags", help="Output root directory for target flag secret files")
    p.add_argument("--rotate", action="store_true", help="Force-regenerate DB hashes AND target secret files together.")
    args = p.parse_args()

    generate_flags(args.db, args.out, force=args.rotate)
