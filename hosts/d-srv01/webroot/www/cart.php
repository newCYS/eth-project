<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Handle cart actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $productId = (int)($_POST['product_id'] ?? 0);
    $qty = (int)($_POST['quantity'] ?? 1);

    if ($action === 'add' && $productId > 0) {
        if (!isset($_SESSION['cart'][$productId])) {
            $_SESSION['cart'][$productId] = 0;
        }
        $_SESSION['cart'][$productId] += max(1, $qty);
        header("Location: cart.php");
        exit;
    } elseif ($action === 'update' && $productId > 0) {
        if ($qty > 0) {
            $_SESSION['cart'][$productId] = $qty;
        } else {
            unset($_SESSION['cart'][$productId]);
        }
        header("Location: cart.php");
        exit;
    } elseif ($action === 'remove' && $productId > 0) {
        unset($_SESSION['cart'][$productId]);
        header("Location: cart.php");
        exit;
    } elseif ($action === 'clear') {
        $_SESSION['cart'] = [];
        header("Location: cart.php");
        exit;
    }
}

$db = get_db();
$cartItems = [];
$totalAmount = 0.0;
$totalCount = 0;

if (!empty($_SESSION['cart'])) {
    $ids = array_keys($_SESSION['cart']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("SELECT * FROM products WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    $products = $stmt->fetchAll();

    foreach ($products as $p) {
        $pId = (int)$p['id'];
        $quantity = (int)$_SESSION['cart'][$pId];
        $subtotal = $p['price'] * $quantity;
        $totalAmount += $subtotal;
        $totalCount += $quantity;
        $cartItems[] = [
            'product' => $p,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hardware Requisition Cart — OBLIVION CORP</title>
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
        .cart-layout {
            display: grid;
            grid-template-columns: 1fr 320px;
            gap: 30px;
            margin: 40px 0;
        }
        @media (max-width: 768px) {
            .cart-layout { grid-template-columns: 1fr; }
        }
        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 24px;
        }
        h1 {
            color: #fff;
            margin-top: 0;
            font-size: 1.6rem;
            border-bottom: 1px solid var(--border);
            padding-bottom: 14px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            text-align: left;
            padding: 12px 10px;
            border-bottom: 1px solid var(--border);
        }
        th {
            color: var(--muted);
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .item-sku {
            font-family: monospace;
            font-size: 0.75rem;
            color: var(--muted);
        }
        .qty-form {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .qty-input {
            width: 50px;
            background: #0c0e12;
            border: 1px solid var(--border);
            color: #fff;
            padding: 6px;
            border-radius: 4px;
            font-size: 0.88rem;
            text-align: center;
        }
        .btn-update {
            background: #1c2130;
            border: 1px solid var(--border);
            color: var(--muted);
            padding: 6px 10px;
            border-radius: 4px;
            font-size: 0.75rem;
            cursor: pointer;
        }
        .btn-update:hover {
            color: #fff;
            border-color: var(--accent);
        }
        .btn-del {
            background: transparent;
            border: none;
            color: #ff4757;
            font-size: 0.8rem;
            cursor: pointer;
            padding: 0;
        }
        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            font-size: 0.9rem;
            color: var(--muted);
        }
        .summary-total {
            border-top: 1px solid var(--border);
            padding-top: 14px;
            margin-top: 10px;
            display: flex;
            justify-content: space-between;
            font-size: 1.25rem;
            font-weight: 700;
            color: #fff;
        }
        .btn-checkout {
            display: block;
            width: 100%;
            background: var(--accent);
            color: #fff;
            text-align: center;
            padding: 12px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 0.95rem;
            margin-top: 20px;
            cursor: pointer;
            border: none;
            transition: background 0.2s;
        }
        .btn-checkout:hover {
            background: var(--accent-hover);
        }
        .btn-secondary {
            display: inline-block;
            background: #1c2130;
            border: 1px solid var(--border);
            color: var(--muted);
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 0.85rem;
            margin-top: 16px;
        }
        .btn-secondary:hover {
            color: #fff;
            border-color: var(--accent);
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
            <a href="index.php" class="btn-secondary" style="margin: 0;">Back to Hardware Catalog</a>
        </div>
    </header>

    <div class="container">
        <div class="cart-layout">
            <div class="panel">
                <h1>Hardware Requisition Staging</h1>

                <?php if (empty($cartItems)): ?>
                    <div style="padding: 40px 0; text-align: center; color: var(--muted);">
                        <p style="font-size: 1.1rem; margin-bottom: 20px;">Your requisition staging queue is currently empty.</p>
                        <a href="index.php" class="btn-checkout" style="display: inline-block; width: auto; padding: 10px 24px;">Browse Hardware Catalog</a>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Item Specification</th>
                                <th>Unit Price</th>
                                <th>Quantity</th>
                                <th>Subtotal</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cartItems as $item): ?>
                                <?php $p = $item['product']; ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 600; color: #fff;"><?php echo htmlspecialchars($p['name']); ?></div>
                                        <div class="item-sku">SKU: <?php echo htmlspecialchars($p['sku']); ?></div>
                                    </td>
                                    <td>$<?php echo number_format($p['price'], 2); ?></td>
                                    <td>
                                        <form method="POST" action="cart.php" class="qty-form">
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
                                            <input type="number" name="quantity" class="qty-input" value="<?php echo (int)$item['quantity']; ?>" min="1" max="<?php echo max(1, (int)$p['stock']); ?>">
                                            <button type="submit" class="btn-update">Set</button>
                                        </form>
                                    </td>
                                    <td style="font-weight: 600; color: #fff;">$<?php echo number_format($item['subtotal'], 2); ?></td>
                                    <td style="text-align: right;">
                                        <form method="POST" action="cart.php" style="margin: 0;">
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
                                            <button type="submit" class="btn-del">&#10005; Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div style="margin-top: 20px; display: flex; justify-content: space-between; align-items: center;">
                        <a href="index.php" class="btn-secondary">&larr; Continue Procurement</a>
                        <form method="POST" action="cart.php" style="margin: 0;">
                            <input type="hidden" name="action" value="clear">
                            <button type="submit" class="btn-secondary" style="border-color: rgba(255, 71, 87, 0.4); color: #ff4757;">Clear Queue</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>

            <div class="panel" style="height: fit-content;">
                <h3 style="color: #fff; margin-top: 0; border-bottom: 1px solid var(--border); padding-bottom: 10px;">Requisition Summary</h3>
                <div class="summary-row">
                    <span>Allocated Hardware Units:</span>
                    <span style="color: #fff; font-weight: 600;"><?php echo $totalCount; ?></span>
                </div>
                <div class="summary-row">
                    <span>Hardware Subtotal:</span>
                    <span>$<?php echo number_format($totalAmount, 2); ?></span>
                </div>
                <div class="summary-row">
                    <span>Courier Security Transit:</span>
                    <span style="color: var(--success);">Compliant ($0.00)</span>
                </div>
                <div class="summary-total">
                    <span>Total Procurement:</span>
                    <span>$<?php echo number_format($totalAmount, 2); ?></span>
                </div>

                <?php if (!empty($cartItems)): ?>
                    <a href="checkout.php" class="btn-checkout">Proceed to Secure Checkout &rarr;</a>
                <?php endif; ?>

                <div style="margin-top: 20px; font-size: 0.78rem; color: var(--muted); border-top: 1px solid var(--border); padding-top: 12px; line-height: 1.4;">
                    Requisitions submitted here will create an authoritative order record in the D-SRV01 inventory registry for dispatch verification.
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
