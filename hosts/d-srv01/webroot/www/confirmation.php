<?php
session_start();
require_once __DIR__ . '/db.php';

$orderNum = trim($_GET['order'] ?? '');
if ($orderNum === '') {
    header("Location: index.php");
    exit;
}

$db = get_db();
$stmt = $db->prepare("SELECT * FROM orders WHERE order_number = :ord");
$stmt->execute([':ord' => $orderNum]);
$order = $stmt->fetch();

if (!$order) {
    header("Location: index.php");
    exit;
}

$itemStmt = $db->prepare("SELECT * FROM order_items WHERE order_id = :oid");
$itemStmt->execute([':oid' => $order['id']]);
$items = $itemStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Requisition Confirmed // <?php echo htmlspecialchars($order['order_number']); ?> — OBLIVION CORP</title>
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
            max-width: 860px;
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
        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 32px;
            margin: 40px 0;
        }
        .success-banner {
            background: rgba(46, 213, 115, 0.1);
            border: 1px solid var(--success);
            border-radius: 6px;
            padding: 18px 24px;
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 28px;
        }
        .success-icon {
            color: var(--success);
            font-size: 1.8rem;
            font-weight: 900;
        }
        .order-meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 18px;
            background: #0c0e12;
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 28px;
        }
        .meta-label {
            font-size: 0.75rem;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 4px;
        }
        .meta-val {
            color: #fff;
            font-weight: 600;
            font-size: 0.95rem;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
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
        }
        .btn-home {
            display: inline-block;
            background: var(--accent);
            color: #fff;
            padding: 10px 22px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 0.9rem;
            margin-top: 10px;
        }
        .btn-home:hover {
            background: var(--accent-hover);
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
            <a href="index.php" style="color: var(--muted); font-size: 0.85rem;">Hardware Catalog</a>
        </div>
    </header>

    <div class="container">
        <div class="panel">
            <div class="success-banner">
                <div class="success-icon">&#10003;</div>
                <div>
                    <h2 style="margin: 0; color: #fff; font-size: 1.3rem;">Hardware Requisition Confirmed &amp; Staged</h2>
                    <div style="color: var(--muted); font-size: 0.85rem;">Authorization committed to D-SRV01 inventory registry.</div>
                </div>
            </div>

            <div class="order-meta-grid">
                <div>
                    <div class="meta-label">Requisition Number</div>
                    <div class="meta-val" style="font-family: monospace; color: var(--accent);"><?php echo htmlspecialchars($order['order_number']); ?></div>
                </div>
                <div>
                    <div class="meta-label">Dispatch Status</div>
                    <div class="meta-val" style="color: var(--success);">&#9679; <?php echo htmlspecialchars($order['status']); ?></div>
                </div>
                <div>
                    <div class="meta-label">Settlement Reference</div>
                    <div class="meta-val"><?php echo htmlspecialchars($order['payment_ref']); ?></div>
                </div>
                <div>
                    <div class="meta-label">Staged Timestamp</div>
                    <div class="meta-val"><?php echo htmlspecialchars($order['created_at']); ?></div>
                </div>
            </div>

            <div style="margin-bottom: 24px;">
                <div class="meta-label">Consignment Recipient &amp; Delivery Destination:</div>
                <div style="color: #fff; font-size: 0.95rem; margin-top: 4px;">
                    <strong><?php echo htmlspecialchars($order['customer_name']); ?></strong> (<?php echo htmlspecialchars($order['customer_email']); ?>)<br>
                    <?php echo nl2br(htmlspecialchars($order['shipping_address'])); ?>
                </div>
            </div>

            <h3 style="color: #fff; margin-bottom: 12px; font-size: 1.05rem;">Allocated Hardware Items</h3>
            <table>
                <thead>
                    <tr>
                        <th>Hardware Model</th>
                        <th>Unit Rate</th>
                        <th>Allocated Qty</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td style="color: #fff; font-weight: 500;"><?php echo htmlspecialchars($it['product_name']); ?></td>
                            <td>$<?php echo number_format($it['unit_price'], 2); ?></td>
                            <td><?php echo (int)$it['quantity']; ?></td>
                            <td style="color: #fff; font-weight: 600;">$<?php echo number_format($it['subtotal'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div style="display: flex; justify-content: flex-end; margin-bottom: 30px;">
                <div style="font-size: 1.25rem; font-weight: 700; color: #fff;">
                    Total Procurement: $<?php echo number_format($order['total_amount'], 2); ?>
                </div>
            </div>

            <div style="border-top: 1px solid var(--border); padding-top: 20px;">
                <a href="index.php" class="btn-home">&larr; Return to Hardware Storefront</a>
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
