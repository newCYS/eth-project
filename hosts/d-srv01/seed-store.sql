-- OBLIVION CORP — Storefront Database Seed
-- SQLite schema and initial dataset

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sku TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    category TEXT NOT NULL,
    description TEXT NOT NULL,
    price REAL NOT NULL,
    stock INTEGER NOT NULL,
    rating REAL DEFAULT 4.9,
    features TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS customers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    company TEXT,
    phone TEXT,
    address TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_number TEXT NOT NULL UNIQUE,
    customer_id INTEGER,
    customer_name TEXT NOT NULL,
    customer_email TEXT NOT NULL,
    shipping_address TEXT NOT NULL,
    total_amount REAL NOT NULL,
    status TEXT NOT NULL DEFAULT 'Processing',
    payment_method TEXT NOT NULL,
    payment_ref TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id)
);

CREATE TABLE IF NOT EXISTS order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    product_name TEXT NOT NULL,
    unit_price REAL NOT NULL,
    quantity INTEGER NOT NULL,
    subtotal REAL NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id)
);

-- Seed Products
INSERT INTO products (id, sku, name, category, description, price, stock, rating, features) VALUES
(1, 'OBL-TAP-100G', 'Oblivion 100G Optical Fiber TAP', 'Network Taps & Sensors', 'High-density 100Gbps zero-loss passive optical network test access point for edge traffic inspection and IDS ingestion.', 1299.00, 18, 4.9, 'Zero packet loss; 850nm / 1310nm dual-window optics; Fully passive - zero electrical footprint; Transparent to physical layer'),
(2, 'OBL-HSM-PCI', 'Oblivion Crypto HSM PCIe v3', 'Hardware Security Modules', 'FIPS 140-3 Level 4 certified PCIe accelerator card providing hardware root-of-trust, zeroization on chassis breach, and line-rate AES-256-GCM.', 2499.00, 12, 5.0, 'PCIe 4.0 x8 host interface; Physical tamper envelope with active zeroization; 50,000 RSA-4096 ops/sec; True Random Number Generator (TRNG)'),
(3, 'OBL-NODE-RACK', 'Oblivion 1U Edge Cryptographic Server', 'Hardened Appliances', 'Mil-spec short-depth rackmount server engineered for zero-trust boundary inspection, featuring out-of-band enclave management and encrypted flash.', 4850.00, 7, 4.8, 'Dual redundant hot-swap DC power supplies; TPM 2.0 + secure boot enforcement; 4x 25GbE SFP28 interfaces; Passive chassis convection cooling'),
(4, 'OBL-KEY-TITAN', 'Oblivion Titan FIDO3 Security Key', 'Access Tokens', 'Dual-interface NFC and USB-C hardware authenticator supporting FIDO2, WebAuthn, and PIV smart-card emulation with biometrics.', 85.00, 84, 4.9, 'NFC + USB-C dual interface; Waterproof & tamper-resistant IP68 epoxy; Custom Curve25519 & Ed25519 support; 128 resident credentials capacity'),
(5, 'OBL-ISOLATOR-RJ45', 'Galvanic Air-Gap Network Isolator', 'Air-Gap & Physical Security', '4kV galvanic surge isolator for gigabit copper Ethernet interfaces, mitigating ground loop interference and eavesdropping.', 340.00, 26, 4.7, '4000V AC dielectric isolation; IEEE 802.3ab 1000Base-T compliant; Aluminum RF-shielded housing; Zero operational latency (< 1ns)'),
(6, 'OBL-SHIELD-FARADAY', 'Tactical RF & EMP Faraday Enclosure', 'Air-Gap & Physical Security', 'Laboratory-grade RF shielding enclosure providing 100dB attenuation from 10MHz to 10GHz for mobile forensics and secure key generation.', 720.00, 15, 4.9, '>100dB attenuation across 10MHz - 10GHz; Dual-layer conductively lined seals; Screened inspection window; Filtered waveguide feedthrough'),
(7, 'OBL-PROBE-L2', 'Oblivion L2 Fiber Degradation Monitor', 'Network Taps & Sensors', 'Real-time optical time-domain reflectometry inline probe detecting micro-bends, physical fiber tapping, and signal degradation.', 1850.00, 9, 4.8, '0.01 dB optical sensitivity threshold; Sub-second intrusion alert telemetry; Inline insertion loss < 0.3 dB; Automated wavelength calibration'),
(8, 'OBL-TERMINAL-FIELD', 'Hardened Field Operations Console', 'Hardened Appliances', 'Ruggedized sealed terminal with sunlight-readable display, self-encrypting NVMe storage, and physical crypto-wipe emergency switch.', 3150.00, 5, 4.9, 'MIL-STD-810H and IP67 certified; Fast-zeroize hardware kill button; Sunlight-readable 1200 nit display; Hot-swappable 98Wh battery pack');

-- Seed Customers
INSERT INTO customers (id, name, email, company, phone, address, created_at) VALUES
(1, 'Marcus Vance', 'm.vance@helios-tel.com', 'Helios Telecommunications', '+1-555-0198', '1200 Telecom Way, Suite 400, Dallas, TX 75201', '2026-09-14 08:32:10'),
(2, 'Sarah Chen', 's.chen@apexdefense.internal', 'Apex Defense Research', '+1-555-0142', '400 Technology Pkwy, McLean, VA 22102', '2026-09-19 11:14:05'),
(3, 'David Ortiz', 'd.ortiz@vanguardcyber.net', 'Vanguard Cyber Insurance', '+1-555-0177', '88 Pine St, Fl 28, New York, NY 10005', '2026-09-28 14:45:22'),
(4, 'Katherine Bishop', 'k.bishop@horizon-energy.gov.priv', 'Horizon Nuclear Energy', '+1-555-0123', '700 Reactor Rd, Bldg B, Idaho Falls, ID 83401', '2026-10-04 09:05:41'),
(5, 'Elena Rostova', 'e.rostova@nqcl.org', 'Nordic Quantum Computing Labs', '+44-20-7946-0912', '14 St Andrew St, London EC4A 3AE, UK', '2026-10-12 16:20:19');

-- Seed Orders
-- Order 1: Marcus Vance (Helios Tel) -> 1x OBL-NODE-RACK ($4,850.00), 2x OBL-TAP-100G ($2,598.00) = $7,448.00
INSERT INTO orders (id, order_number, customer_id, customer_name, customer_email, shipping_address, total_amount, status, payment_method, payment_ref, created_at) VALUES
(1, 'ORD-2026-8041', 1, 'Marcus Vance', 'm.vance@helios-tel.com', '1200 Telecom Way, Suite 400, Dallas, TX 75201', 7448.00, 'Completed', 'Corporate Net-30', 'PO-2026-7819', '2026-10-15 10:22:45');

INSERT INTO order_items (id, order_id, product_id, product_name, unit_price, quantity, subtotal) VALUES
(1, 1, 3, 'Oblivion 1U Edge Cryptographic Server', 4850.00, 1, 4850.00),
(2, 1, 1, 'Oblivion 100G Optical Fiber TAP', 1299.00, 2, 2598.00);

-- Order 2: Sarah Chen (Apex Defense) -> 2x OBL-HSM-PCI ($4,998.00), 10x OBL-KEY-TITAN ($850.00) = $5,848.00
INSERT INTO orders (id, order_number, customer_id, customer_name, customer_email, shipping_address, total_amount, status, payment_method, payment_ref, created_at) VALUES
(2, 'ORD-2026-8042', 2, 'Sarah Chen', 's.chen@apexdefense.internal', '400 Technology Pkwy, McLean, VA 22102', 5848.00, 'Shipped', 'Corporate Card', 'CARD-ENDING-4821', '2026-10-22 13:05:12');

INSERT INTO order_items (id, order_id, product_id, product_name, unit_price, quantity, subtotal) VALUES
(3, 2, 2, 'Oblivion Crypto HSM PCIe v3', 2499.00, 2, 4998.00),
(4, 2, 4, 'Oblivion Titan FIDO3 Security Key', 85.00, 10, 850.00);

-- Order 3: David Ortiz (Vanguard Cyber) -> 1x OBL-SHIELD-FARADAY ($720.00), 2x OBL-ISOLATOR-RJ45 ($680.00) = $1,400.00
INSERT INTO orders (id, order_number, customer_id, customer_name, customer_email, shipping_address, total_amount, status, payment_method, payment_ref, created_at) VALUES
(3, 'ORD-2026-8043', 3, 'David Ortiz', 'd.ortiz@vanguardcyber.net', '88 Pine St, Fl 28, New York, NY 10005', 1400.00, 'Processing', 'Corporate Card', 'CARD-ENDING-9014', '2026-11-01 09:18:30');

INSERT INTO order_items (id, order_id, product_id, product_name, unit_price, quantity, subtotal) VALUES
(5, 3, 6, 'Tactical RF & EMP Faraday Enclosure', 720.00, 1, 720.00),
(6, 3, 5, 'Galvanic Air-Gap Network Isolator', 340.00, 2, 680.00);

-- Order 4: Katherine Bishop (Horizon Nuclear) -> 1x OBL-TERMINAL-FIELD ($3,150.00), 1x OBL-PROBE-L2 ($1,850.00) = $5,000.00
INSERT INTO orders (id, order_number, customer_id, customer_name, customer_email, shipping_address, total_amount, status, payment_method, payment_ref, created_at) VALUES
(4, 'ORD-2026-8044', 4, 'Katherine Bishop', 'k.bishop@horizon-energy.gov.priv', '700 Reactor Rd, Bldg B, Idaho Falls, ID 83401', 5000.00, 'Under Review', 'Encrypted Wire', 'WIRE-TX-88201', '2026-11-04 15:40:02');

INSERT INTO order_items (id, order_id, product_id, product_name, unit_price, quantity, subtotal) VALUES
(7, 4, 8, 'Hardened Field Operations Console', 3150.00, 1, 3150.00),
(8, 4, 7, 'Oblivion L2 Fiber Degradation Monitor', 1850.00, 1, 1850.00);

-- Order 5: Elena Rostova (Nordic Quantum) -> 1x OBL-HSM-PCI ($2,499.00), 1x OBL-NODE-RACK ($4,850.00) = $7,349.00
INSERT INTO orders (id, order_number, customer_id, customer_name, customer_email, shipping_address, total_amount, status, payment_method, payment_ref, created_at) VALUES
(5, 'ORD-2026-8045', 5, 'Elena Rostova', 'e.rostova@nqcl.org', '14 St Andrew St, London EC4A 3AE, UK', 7349.00, 'Completed', 'Corporate Net-30', 'PO-2026-8104', '2026-11-08 11:55:18');

INSERT INTO order_items (id, order_id, product_id, product_name, unit_price, quantity, subtotal) VALUES
(9, 5, 2, 'Oblivion Crypto HSM PCIe v3', 2499.00, 1, 2499.00),
(10, 5, 3, 'Oblivion 1U Edge Cryptographic Server', 4850.00, 1, 4850.00);
