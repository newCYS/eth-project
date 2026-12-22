<?php
session_start();
require_once __DIR__ . '/db.php';

$cartCount = 0;
if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $qty) {
        $cartCount += (int)$qty;
    }
}

$db = get_db();

// Filter by category or search
$category = trim($_GET['cat'] ?? '');
$search = trim($_GET['q'] ?? '');

$query = "SELECT * FROM products WHERE 1=1";
$params = [];

if ($category !== '') {
    $query .= " AND category = :cat";
    $params[':cat'] = $category;
}
if ($search !== '') {
    $query .= " AND (name LIKE :q OR description LIKE :q OR sku LIKE :q)";
    $params[':q'] = '%' . $search . '%';
}
$query .= " ORDER BY id ASC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Get distinct categories
$catStmt = $db->query("SELECT DISTINCT category FROM products ORDER BY category ASC");
$categories = $catStmt->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OBLIVION CORP — High-Assurance Hardware &amp; Security Systems</title>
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
            max-width: 1140px;
            margin: 0 auto;
            padding: 0 20px;
        }
        header {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            padding: 16px 0;
            position: sticky;
            top: 0;
            z-index: 100;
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
            box-shadow: 0 0 10px rgba(255, 71, 87, 0.4);
        }
        .brand-title {
            font-size: 1.25rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            color: #fff;
        }
        .brand-sub {
            font-size: 0.72rem;
            color: var(--muted);
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }
        .nav-links {
            display: flex;
            align-items: center;
            gap: 20px;
            font-size: 0.9rem;
        }
        .nav-link {
            color: var(--muted);
            transition: color 0.2s;
        }
        .nav-link:hover {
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
            transition: all 0.2s;
        }
        .cart-btn:hover {
            border-color: var(--accent);
            background: #252b3e;
        }
        .cart-badge {
            background: var(--accent);
            color: #fff;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 12px;
        }
        .hero {
            padding: 40px 0 30px;
            border-bottom: 1px solid var(--border);
            background: radial-gradient(circle at 80% 20%, rgba(255, 71, 87, 0.07) 0%, transparent 60%);
        }
        .hero-badge {
            display: inline-block;
            background: rgba(255, 71, 87, 0.12);
            color: var(--accent);
            border: 1px solid rgba(255, 71, 87, 0.3);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            padding: 4px 10px;
            border-radius: 4px;
            margin-bottom: 12px;
        }
        .hero h1 {
            font-size: 2.2rem;
            margin: 0 0 10px;
            color: #fff;
            letter-spacing: -0.02em;
        }
        .hero p {
            color: var(--muted);
            max-width: 680px;
            margin: 0 0 20px;
            font-size: 1.05rem;
        }
        .search-bar {
            display: flex;
            gap: 12px;
            max-width: 580px;
        }
        .search-input {
            flex: 1;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text);
            padding: 10px 16px;
            border-radius: 6px;
            font-size: 0.9rem;
            outline: none;
        }
        .search-input:focus {
            border-color: var(--accent);
        }
        .search-btn {
            background: var(--accent);
            color: #fff;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.9rem;
            cursor: pointer;
            transition: background 0.2s;
        }
        .search-btn:hover {
            background: var(--accent-hover);
        }
        .categories-nav {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin: 25px 0 35px;
        }
        .cat-pill {
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--muted);
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.85rem;
            transition: all 0.2s;
        }
        .cat-pill:hover, .cat-pill.active {
            color: #fff;
            border-color: var(--accent);
            background: #1c2130;
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 22px;
            margin-bottom: 50px;
        }
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.2s, border-color 0.2s;
        }
        .card:hover {
            transform: translateY(-2px);
            border-color: rgba(255, 71, 87, 0.5);
            background: var(--surface-hover);
        }
        .card-top {
            margin-bottom: 15px;
        }
        .card-category {
            font-size: 0.72rem;
            color: var(--accent);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 6px;
        }
        .card-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: #fff;
            margin: 0 0 8px;
            line-height: 1.3;
        }
        .card-sku {
            font-family: monospace;
            font-size: 0.75rem;
            color: var(--muted);
            margin-bottom: 10px;
        }
        .card-desc {
            font-size: 0.85rem;
            color: var(--muted);
            margin-bottom: 16px;
            line-height: 1.5;
        }
        .card-bottom {
            border-top: 1px solid var(--border);
            padding-top: 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .price {
            font-size: 1.25rem;
            font-weight: 700;
            color: #fff;
        }
        .stock-tag {
            font-size: 0.72rem;
            color: var(--success);
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .stock-tag.low {
            color: var(--warning);
        }
        .card-actions {
            display: flex;
            gap: 8px;
            margin-top: 14px;
        }
        .btn-view {
            flex: 1;
            text-align: center;
            background: #1c2130;
            border: 1px solid var(--border);
            color: #fff;
            padding: 8px;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.2s;
        }
        .btn-view:hover {
            border-color: var(--accent);
        }
        .btn-add {
            background: var(--accent);
            border: none;
            color: #fff;
            padding: 8px 14px;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }
        .btn-add:hover {
            background: var(--accent-hover);
        }
        /* IT Support Desk Fold-in Section */
        .support-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 24px;
            margin-top: 50px;
            margin-bottom: 40px;
        }
        .support-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border);
            padding-bottom: 14px;
            margin-bottom: 16px;
        }
        .status-dot {
            height: 10px;
            width: 10px;
            background-color: var(--success);
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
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
                <div>
                    <div class="brand-title">OBLIVION CORP</div>
                    <div class="brand-sub">Tactical Systems &amp; Cryptography</div>
                </div>
            </a>
            <div class="nav-links">
                <a href="index.php" class="nav-link">Storefront</a>
                <a href="#support-portal" class="nav-link">Support &amp; Portal</a>
                <a href="cart.php" class="cart-btn">
                    <span>Hardware Cart</span>
                    <span class="cart-badge"><?php echo $cartCount; ?></span>
                </a>
            </div>
        </div>
    </header>

    <div class="container">
        <div class="hero">
            <span class="hero-badge">High-Assurance Military &amp; Enterprise Procurement</span>
            <h1>Hardware Security &amp; Network Appliances</h1>
            <p>Direct supply line for physical air-gap devices, certified cryptographic accelerator modules, and edge optical network taps.</p>
            
            <form method="GET" action="index.php" class="search-bar">
                <input type="text" name="q" class="search-input" placeholder="Search by SKU, appliance name, or specification..." value="<?php echo htmlspecialchars($search); ?>">
                <?php if ($category !== ''): ?>
                    <input type="hidden" name="cat" value="<?php echo htmlspecialchars($category); ?>">
                <?php endif; ?>
                <button type="submit" class="search-btn">Filter</button>
            </form>
        </div>

        <div class="categories-nav">
            <a href="index.php<?php echo $search !== '' ? '?q=' . urlencode($search) : ''; ?>" class="cat-pill <?php echo $category === '' ? 'active' : ''; ?>">All Hardware</a>
            <?php foreach ($categories as $cat): ?>
                <a href="index.php?cat=<?php echo urlencode($cat); ?><?php echo $search !== '' ? '&q=' . urlencode($search) : ''; ?>" class="cat-pill <?php echo $category === $cat ? 'active' : ''; ?>">
                    <?php echo htmlspecialchars($cat); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="grid">
            <?php if (empty($products)): ?>
                <div style="grid-column: 1 / -1; padding: 40px; text-align: center; color: var(--muted); background: var(--surface); border: 1px solid var(--border); border-radius: 8px;">
                    No hardware specifications matching current criteria. <a href="index.php" style="color: var(--accent); text-decoration: underline;">Reset filters</a>
                </div>
            <?php else: ?>
                <?php foreach ($products as $p): ?>
                    <div class="card">
                        <div class="card-top">
                            <div class="card-category"><?php echo htmlspecialchars($p['category']); ?></div>
                            <h3 class="card-title"><?php echo htmlspecialchars($p['name']); ?></h3>
                            <div class="card-sku">SKU: <?php echo htmlspecialchars($p['sku']); ?></div>
                            <div class="card-desc"><?php echo htmlspecialchars($p['description']); ?></div>
                        </div>
                        <div>
                            <div class="card-bottom">
                                <div class="price">$<?php echo number_format($p['price'], 2); ?></div>
                                <div class="stock-tag <?php echo $p['stock'] < 10 ? 'low' : ''; ?>">
                                    &#9679; <?php echo $p['stock'] > 0 ? htmlspecialchars($p['stock']) . ' Units Available' : 'Allocated / Backorder'; ?>
                                </div>
                            </div>
                            <div class="card-actions">
                                <a href="product.php?id=<?php echo (int)$p['id']; ?>" class="btn-view">Details</a>
                                <form method="POST" action="cart.php" style="margin: 0;">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
                                    <input type="hidden" name="quantity" value="1">
                                    <button type="submit" class="btn-add">Order</button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Preserved IT Portal Section (Folded In from Legacy IT Portal) -->
        <div id="support-portal" class="support-card">
            <div class="support-header">
                <div>
                    <h3 style="margin: 0; color: #fff; font-size: 1.15rem;">OBLIVION IT SERVICE DESK</h3>
                    <div style="color: var(--muted); font-size: 0.85rem;">Enterprise Helpdesk &amp; Incident Operations</div>
                </div>
                <div>
                    <span class="status-dot"></span><span style="font-size: 0.85rem; color: var(--success); font-weight: 600;">PORTAL ONLINE</span>
                </div>
            </div>
            <p style="color: var(--muted); font-size: 0.9rem; margin-top: 0;">
                <strong>Perimeter Support Gateway: D-SRV01</strong> — All enterprise procurement orders, hardware RMA requests, and infrastructure diagnostics are routed through authorized internal virtual hosts.
            </p>
            <ul style="color: var(--muted); font-size: 0.85rem; padding-left: 20px;">
                <li>Public Support Noticeboard: <code>www.oblivion.local</code></li>
                <li>Attachment Preview Staging: Restricted (Internal DNS)</li>
                <li>Operator Ticket Queue: Staff Authentication Required</li>
            </ul>
        </div>
    </div>

    <footer>
        <div class="container">
            &copy; 2026 Oblivion Cyber Systems IT Operations. Node ID: <code>D-SRV01.dmz-net</code>
        </div>
    </footer>
</body>
</html>
