<?php
session_start();
require_once __DIR__ . '/db.php';

if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    header("Location: cart.php");
    exit;
}

$db = get_db();
$cartItems = [];
$totalAmount = 0.0;
$totalCount = 0;

$ids = array_keys($_SESSION['cart']);
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $db->prepare("SELECT * FROM products WHERE id IN ($placeholders)");
$stmt->execute($ids);
$products = $stmt->fetchAll();

foreach ($products as $p) {
    $pId = (int)$p['id'];
    $qty = (int)$_SESSION['cart'][$pId];
    $subtotal = $p['price'] * $qty;
    $totalAmount += $subtotal;
    $totalCount += $qty;
    $cartItems[] = [
        'product' => $p,
        'quantity' => $qty,
        'subtotal' => $subtotal,
    ];
}

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    $name = trim($_POST['customer_name'] ?? '');
    $company = trim($_POST['company'] ?? '');
    $email = trim($_POST['customer_email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['shipping_address'] ?? '');
    $paymentMethod = trim($_POST['payment_method'] ?? 'Corporate Card');
    $paymentRefRaw = trim($_POST['payment_ref'] ?? '');

    if ($name === '' || $email === '' || $address === '') {
        $error = "Please fill in all required procurement contact and delivery fields.";
    } else {
        // Format payment reference to never store real card numbers (only last 4 or PO reference)
        if ($paymentMethod === 'Corporate Card') {
            $digits = preg_replace('/\D/', '', $paymentRefRaw);
            $last4 = substr($digits, -4);
            if (empty($last4)) {
                $last4 = strval(mt_rand(1000, 9999));
            }
            $paymentRef = 'CARD-ENDING-' . $last4;
        } elseif ($paymentMethod === 'Corporate Net-30') {
            $paymentRef = !empty($paymentRefRaw) ? 'PO-' . preg_replace('/[^A-Za-z0-9\-]/', '', $paymentRefRaw) : 'PO-2026-' . mt_rand(1000, 9999);
        } else {
            $paymentRef = !empty($paymentRefRaw) ? 'WIRE-TX-' . preg_replace('/[^A-Za-z0-9\-]/', '', $paymentRefRaw) : 'WIRE-TX-' . mt_rand(10000, 99999);
        }

        try {
            $db->beginTransaction();

            // Find or insert customer
            $custStmt = $db->prepare("SELECT id FROM customers WHERE email = :email");
            $custStmt->execute([':email' => $email]);
            $existingCust = $custStmt->fetch();

            if ($existingCust) {
                $customerId = (int)$existingCust['id'];
                // Update company/phone/address if provided
                $updateCust = $db->prepare("UPDATE customers SET company = COALESCE(NULLIF(:comp, ''), company), address = :addr, phone = COALESCE(NULLIF(:phone, ''), phone) WHERE id = :id");
                $updateCust->execute([':comp' => $company, ':addr' => $address, ':phone' => $phone, ':id' => $customerId]);
            } else {
                $insertCust = $db->prepare("INSERT INTO customers (name, email, company, phone, address) VALUES (:name, :email, :comp, :phone, :addr)");
                $insertCust->execute([
                    ':name' => $name,
                    ':email' => $email,
                    ':comp' => $company ?: 'Independent Defense Contractor',
                    ':phone' => $phone ?: '+1-555-0100',
                    ':addr' => $address,
                ]);
                $customerId = (int)$db->lastInsertId();
            }

            // Generate unique order number
            $orderNum = 'ORD-2026-' . mt_rand(8050, 9999);

            // Insert order
            $orderStmt = $db->prepare("INSERT INTO orders (order_number, customer_id, customer_name, customer_email, shipping_address, total_amount, status, payment_method, payment_ref) VALUES (:ord, :cid, :cname, :cemail, :addr, :total, 'Processing', :pm, :pref)");
            $orderStmt->execute([
                ':ord' => $orderNum,
                ':cid' => $customerId,
                ':cname' => $name,
                ':cemail' => $email,
                ':addr' => $address,
                ':total' => $totalAmount,
                ':pm' => $paymentMethod,
                ':pref' => $paymentRef,
            ]);
            $orderId = (int)$db->lastInsertId();

            // Insert order items & decrement stock
            $itemStmt = $db->prepare("INSERT INTO order_items (order_id, product_id, product_name, unit_price, quantity, subtotal) VALUES (:oid, :pid, :pname, :price, :qty, :sub)");
            $stockStmt = $db->prepare("UPDATE products SET stock = MAX(0, stock - :qty) WHERE id = :pid");

            foreach ($cartItems as $item) {
                $p = $item['product'];
                $itemStmt->execute([
                    ':oid' => $orderId,
                    ':pid' => $p['id'],
                    ':pname' => $p['name'],
                    ':price' => $p['price'],
                    ':qty' => $item['quantity'],
                    ':sub' => $item['subtotal'],
                ]);
                $stockStmt->execute([
                    ':qty' => $item['quantity'],
                    ':pid' => $p['id'],
                ]);
            }

            $db->commit();

            // Clear cart
            $_SESSION['cart'] = [];

            header("Location: confirmation.php?order=" . urlencode($orderNum));
            exit;
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Failed to process requisition order: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Procurement Checkout — OBLIVION CORP</title>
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
            max-width: 1040px;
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
        .checkout-layout {
            display: grid;
            grid-template-columns: 1fr 360px;
            gap: 30px;
            margin: 40px 0;
        }
        @media (max-width: 800px) {
            .checkout-layout { grid-template-columns: 1fr; }
        }
        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 28px;
        }
        h1 {
            color: #fff;
            margin-top: 0;
            font-size: 1.6rem;
        }
        .form-group {
            margin-bottom: 18px;
        }
        label {
            display: block;
            font-size: 0.82rem;
            color: var(--muted);
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .form-control {
            width: 100%;
            background: #0c0e12;
            border: 1px solid var(--border);
            color: #fff;
            padding: 10px 14px;
            border-radius: 6px;
            font-size: 0.92rem;
            outline: none;
            transition: border-color 0.2s;
        }
        .form-control:focus {
            border-color: var(--accent);
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        .btn-order {
            width: 100%;
            background: var(--accent);
            color: #fff;
            border: none;
            padding: 14px;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s;
            margin-top: 10px;
        }
        .btn-order:hover {
            background: var(--accent-hover);
        }
        .item-summary-line {
            display: flex;
            justify-content: space-between;
            font-size: 0.85rem;
            padding: 8px 0;
            border-bottom: 1px solid var(--border);
        }
        .summary-total {
            border-top: 2px solid var(--border);
            padding-top: 14px;
            margin-top: 14px;
            display: flex;
            justify-content: space-between;
            font-size: 1.25rem;
            font-weight: 700;
            color: #fff;
        }
        .alert-error {
            background: rgba(255, 71, 87, 0.15);
            border: 1px solid var(--accent);
            color: #ff4757;
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 0.9rem;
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
            <a href="cart.php" style="color: var(--muted); font-size: 0.85rem;">&larr; Return to Cart</a>
        </div>
    </header>

    <div class="container">
        <div class="checkout-layout">
            <div class="panel">
                <h1>Hardware Requisition &amp; Order Authorization</h1>
                <p style="color: var(--muted); font-size: 0.88rem; margin-bottom: 24px;">
                    Provide delivery consignment specifications for secure logistics dispatch.
                </p>

                <?php if ($error !== ''): ?>
                    <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <form method="POST" action="checkout.php">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="customer_name">Authorized Officer / Name *</label>
                            <input type="text" id="customer_name" name="customer_name" class="form-control" required placeholder="e.g. Commander Sarah Chen" value="<?php echo htmlspecialchars($_POST['customer_name'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="company">Contracting Agency / Enterprise</label>
                            <input type="text" id="company" name="company" class="form-control" placeholder="e.g. Apex Defense Research" value="<?php echo htmlspecialchars($_POST['company'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="customer_email">Procurement Email *</label>
                            <input type="email" id="customer_email" name="customer_email" class="form-control" required placeholder="name@agency.internal" value="<?php echo htmlspecialchars($_POST['customer_email'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="phone">Secure Contact Phone</label>
                            <input type="text" id="phone" name="phone" class="form-control" placeholder="+1-555-0142" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="shipping_address">Delivery Consignment Facility / Address *</label>
                        <textarea id="shipping_address" name="shipping_address" class="form-control" rows="3" required placeholder="Secure Receiving Bay, 400 Technology Pkwy, McLean, VA 22102"><?php echo htmlspecialchars($_POST['shipping_address'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="payment_method">Billing &amp; Settlement Method</label>
                            <select id="payment_method" name="payment_method" class="form-control">
                                <option value="Corporate Card">Corporate Procurement Card (Simulated)</option>
                                <option value="Corporate Net-30">Corporate Net-30 Purchase Order</option>
                                <option value="Encrypted Wire">Encrypted Wire Transfer</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="payment_ref">Reference / Last-4 / PO Number</label>
                            <input type="text" id="payment_ref" name="payment_ref" class="form-control" placeholder="e.g. 4821 or PO-2026-9041" value="<?php echo htmlspecialchars($_POST['payment_ref'] ?? ''); ?>">
                        </div>
                    </div>

                    <button type="submit" name="place_order" class="btn-order">Authorize &amp; Place Order ($<?php echo number_format($totalAmount, 2); ?>)</button>
                </form>
            </div>

            <div class="panel" style="height: fit-content;">
                <h3 style="color: #fff; margin-top: 0; border-bottom: 1px solid var(--border); padding-bottom: 10px;">Requisition Review</h3>
                <?php foreach ($cartItems as $item): ?>
                    <div class="item-summary-line">
                        <div>
                            <div style="color: #fff; font-weight: 500;"><?php echo htmlspecialchars($item['product']['name']); ?></div>
                            <div style="color: var(--muted); font-size: 0.75rem;">Qty: <?php echo (int)$item['quantity']; ?> &times; $<?php echo number_format($item['product']['price'], 2); ?></div>
                        </div>
                        <div style="color: #fff; font-weight: 600;">$<?php echo number_format($item['subtotal'], 2); ?></div>
                    </div>
                <?php endforeach; ?>

                <div class="summary-total">
                    <span>Total Payable:</span>
                    <span>$<?php echo number_format($totalAmount, 2); ?></span>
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
