<?php
session_start();
require_once __DIR__ . '/db.php';

$cartCount = 0;
if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $qty) {
        $cartCount += (int)$qty;
    }
}

$id = (int)($_GET['id'] ?? 0);
$db = get_db();

$stmt = $db->prepare("SELECT * FROM products WHERE id = :id");
$stmt->execute([':id' => $id]);
$product = $stmt->fetch();

if (!$product) {
    header("Location: index.php");
    exit;
}

$features = [];
if (!empty($product['features'])) {
    $features = array_map('trim', explode(';', $product['features']));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['name']); ?> — OBLIVION CORP</title>
    <style>
        :root {
            --bg: #0c0e12;
            --surface: #141720;
            --surface-hover: #1b202c;
            --border: #242938;
            --accent: #ff4757;
            --accent-hover: #ff6b81;
            --text: #e2e8f0;
            --muted: #8892b0;
            --success: #2ed573;
            --warning: #ffa502;
        }
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 0;
            line-height: 1.6;
        }
        a { color: inherit; text-decoration: none; }
        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 0 20px;
        }
        header {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            padding: 16px 0;
        }
        .header-inner {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .brand-logo {
            width: 32px;
            height: 32px;
            background: linear-gradient(135deg, #ff4757, #74101e);
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            font-size: 1.1rem;
            color: #fff;
        }
        .brand-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: #fff;
        }
        .cart-btn {
            background: #1c2130;
            border: 1px solid var(--border);
            padding: 8px 16px;
            border-radius: 6px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.88rem;
            color: #fff;
        }
        .cart-badge {
            background: var(--accent);
            color: #fff;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 12px;
        }
        .breadcrumb {
            padding: 24px 0 16px;
            font-size: 0.85rem;
            color: var(--muted);
        }
        .breadcrumb a:hover {
            color: #fff;
        }
        .product-layout {
            display: grid;
            grid-template-columns: 1fr 340px;
            gap: 32px;
            margin-bottom: 50px;
        }
        @media (max-width: 768px) {
            .product-layout { grid-template-columns: 1fr; }
        }
        .main-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 32px;
        }
        .category-badge {
            display: inline-block;
            background: rgba(255, 71, 87, 0.12);
            color: var(--accent);
            border: 1px solid rgba(255, 71, 87, 0.3);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            padding: 3px 8px;
            border-radius: 4px;
            margin-bottom: 12px;
        }
        h1 {
            color: #fff;
            margin: 0 0 8px;
            font-size: 1.8rem;
        }
        .sku-code {
            font-family: monospace;
            font-size: 0.82rem;
            color: var(--muted);
            margin-bottom: 20px;
        }
        .section-title {
            font-size: 0.95rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #fff;
            border-bottom: 1px solid var(--border);
            padding-bottom: 8px;
            margin: 28px 0 14px;
        }
        .features-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .features-list li {
            padding: 6px 0;
            font-size: 0.9rem;
            color: var(--muted);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .features-list li::before {
            content: "■";
            color: var(--accent);
            font-size: 0.7rem;
        }
        .side-panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 24px;
            height: fit-content;
        }
        .price-box {
            margin-bottom: 20px;
        }
        .price-label {
            font-size: 0.75rem;
            color: var(--muted);
            text-transform: uppercase;
        }
        .price-val {
            font-size: 2rem;
            font-weight: 700;
            color: #fff;
        }
        .stock-indicator {
            font-size: 0.82rem;
            color: var(--success);
            margin-bottom: 20px;
        }
        .qty-label {
            font-size: 0.82rem;
            color: var(--muted);
            margin-bottom: 6px;
            display: block;
        }
        .qty-input {
            width: 100%;
            background: #0c0e12;
            border: 1px solid var(--border);
            color: #fff;
            padding: 10px;
            border-radius: 6px;
            font-size: 1rem;
            margin-bottom: 16px;
        }
        .btn-submit {
            width: 100%;
            background: var(--accent);
            color: #fff;
            border: none;
            padding: 12px;
            border-radius: 6px;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s;
        }
        .btn-submit:hover {
            background: var(--accent-hover);
        }
        .security-badge {
            margin-top: 20px;
            border-top: 1px solid var(--border);
            padding-top: 14px;
            font-size: 0.78rem;
            color: var(--muted);
            line-height: 1.4;
        }
        footer {
            border-top: 1px solid var(--border);
            padding: 30px 0;
            color: var(--muted);
            font-size: 0.85rem;
            text-align: center;
        }
    </style>
</head>
<body>
    <header>
        <div class="container header-inner">
            <a href="index.php" class="brand">
                <div class="brand-logo">&#9670;</div>
                <div class="brand-title">OBLIVION CORP</div>
            </a>
            <a href="cart.php" class="cart-btn">
                <span>Hardware Cart</span>
                <span class="cart-badge"><?php echo $cartCount; ?></span>
            </a>
        </div>
    </header>

    <div class="container">
        <div class="breadcrumb">
            <a href="index.php">Catalog</a> &gt; <span><?php echo htmlspecialchars($product['category']); ?></span> &gt; <span style="color: #fff;"><?php echo htmlspecialchars($product['name']); ?></span>
        </div>

        <div class="product-layout">
            <div class="main-card">
                <span class="category-badge"><?php echo htmlspecialchars($product['category']); ?></span>
                <h1><?php echo htmlspecialchars($product['name']); ?></h1>
                <div class="sku-code">SKU: <?php echo htmlspecialchars($product['sku']); ?></div>
                <p style="font-size: 1.05rem; color: var(--text);"><?php echo htmlspecialchars($product['description']); ?></p>

                <div class="section-title">Hardware Specifications &amp; Architectural Features</div>
                <ul class="features-list">
                    <?php if (!empty($features)): ?>
                        <?php foreach ($features as $f): ?>
                            <li><?php echo htmlspecialchars($f); ?></li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li>Factory sealed cryptographic enclosure</li>
                        <li>High-assurance defense procurement standards compliant</li>
                    <?php endif; ?>
                </ul>

                <div class="section-title">Compliance &amp; Export Verification</div>
                <p style="color: var(--muted); font-size: 0.85rem;">
                    This item is subject to defense export controls and zero-trust inventory tracking. All dispatches are recorded to the Oblivion Central Ledger on D-SRV01.
                </p>
            </div>

            <div class="side-panel">
                <div class="price-box">
                    <div class="price-label">Unit Requisition Price</div>
                    <div class="price-val">$<?php echo number_format($product['price'], 2); ?></div>
                </div>
                <div class="stock-indicator">
                    &#9679; <?php echo (int)$product['stock']; ?> Units Ready for Allocation
                </div>

                <form method="POST" action="cart.php">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?php echo (int)$product['id']; ?>">
                    <label class="qty-label" for="qty">Requisition Quantity:</label>
                    <input type="number" id="qty" name="quantity" class="qty-input" value="1" min="1" max="<?php echo max(1, (int)$product['stock']); ?>">
                    <button type="submit" class="btn-submit">Add to Requisition</button>
                </form>

                <div class="security-badge">
                    <strong>Direct Allocation:</strong> Orders placed against active contracts are staged automatically in D-SRV01 inventory.
                </div>
            </div>
        </div>
    </div>

    <footer>
        <div class="container">
            &copy; 2026 Oblivion Cyber Systems IT Operations. Node ID: <code>D-SRV01.dmz-net</code>
        </div>
    </footer>
</body>
</html>
