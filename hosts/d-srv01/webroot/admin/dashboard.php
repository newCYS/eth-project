<?php
session_start();
if (!isset($_SESSION['admin_auth']) || $_SESSION['admin_auth'] !== true) {
    header("Location: index.php");
    exit;
}

$output = "";
$target_host = "";

// VULN-INTENDED: OS Command Injection via unescaped host parameter
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['diagnose'])) {
    $target_host = $_POST['target_host'] ?? '';
    if ($target_host !== '') {
        // Direct shell execution without shell escapes
        $cmd = "ping -c 2 " . $target_host . " 2>&1";
        $output = shell_exec($cmd);
    }
}

// Live Storefront Data Model connection (Additive loot & inventory console)
$storeDbPath = '/var/www/data/store.db';
$storeOrders = [];
$storeProducts = [];
$storeCustomers = [];
$totalRevenue = 0.0;
$totalOrdersCount = 0;
$totalInventoryValue = 0.0;
$totalInventoryStock = 0;
$pendingOrdersCount = 0;

if (file_exists($storeDbPath)) {
    try {
        $storeDb = new PDO('sqlite:' . $storeDbPath);
        $storeDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $storeDb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // Fetch Orders joined with item count
        $orderStmt = $storeDb->query("
            SELECT o.*, COUNT(oi.id) AS item_count
            FROM orders o
            LEFT JOIN order_items oi ON o.id = oi.order_id
            GROUP BY o.id
            ORDER BY o.id DESC
        ");
        $storeOrders = $orderStmt->fetchAll();
        $totalOrdersCount = count($storeOrders);
        foreach ($storeOrders as $o) {
            $totalRevenue += (float)$o['total_amount'];
            if ($o['status'] === 'Processing' || $o['status'] === 'Under Review') {
                $pendingOrdersCount++;
            }
        }

        // Fetch Inventory / Products
        $prodStmt = $storeDb->query("SELECT * FROM products ORDER BY id ASC");
        $storeProducts = $prodStmt->fetchAll();
        foreach ($storeProducts as $p) {
            $totalInventoryStock += (int)$p['stock'];
            $totalInventoryValue += ((float)$p['price'] * (int)$p['stock']);
        }

        // Fetch Customers with their total orders and spent
        $custStmt = $storeDb->query("
            SELECT c.*, COUNT(o.id) AS order_count, COALESCE(SUM(o.total_amount), 0.0) AS total_spent
            FROM customers c
            LEFT JOIN orders o ON c.id = o.customer_id
            GROUP BY c.id
            ORDER BY c.id ASC
        ");
        $storeCustomers = $custStmt->fetchAll();
    } catch (Exception $e) {
        // Keep operational if store.db is temporarily inaccessible
    }
}

$tickets = [
    [
        "id" => "INC-1042",
        "subject" => "Verify DMZ routing for new diagnostics tool",
        "note" => "Confirm ICMP reachability across DMZ interfaces using the embedded routing probe.",
        "requester" => "j.keller",
        "status" => "Open",
        "priority" => "High",
        "has_diag" => true,
    ],
    [
        "id" => "INC-1039",
        "subject" => "Confirm nightly diagnostics config backup",
        "note" => "The new diagnostics tool backup was synced per the usual process; verify archive retention prior to audit.",
        "requester" => "m.vance",
        "status" => "In Progress",
        "priority" => "Medium",
        "has_diag" => false,
    ],
    [
        "id" => "INC-1036",
        "subject" => "Renew internal TLS cert for staging proxy",
        "note" => "Rotate self-signed certificate on edge listener before next quarterly cycle.",
        "requester" => "d.ortiz",
        "status" => "Pending",
        "priority" => "Low",
        "has_diag" => false,
    ],
    [
        "id" => "INC-1033",
        "subject" => "Provision onboarding NOC workstation access",
        "note" => "Add new shift operator to read-only telemetry group.",
        "requester" => "hr-ops",
        "status" => "Open",
        "priority" => "Medium",
        "has_diag" => false,
    ],
    [
        "id" => "INC-1028",
        "subject" => "Investigate intermittent latency on branch uplink",
        "note" => "Packet loss observed around 03:00 UTC maintenance window; cleared post-failover.",
        "requester" => "noc-shift2",
        "status" => "Resolved",
        "priority" => "High",
        "has_diag" => false,
    ],
    [
        "id" => "INC-1024",
        "subject" => "Update ticket attachment preview thumbnails",
        "note" => "Validate SVG MIME handling on staging attachment previewer.",
        "requester" => "dev-ui",
        "status" => "Open",
        "priority" => "Low",
        "has_diag" => false,
    ],
    [
        "id" => "INC-1019",
        "subject" => "Decommission legacy FTP relay account",
        "note" => "Disable unused service user after migration sign-off.",
        "requester" => "sec-ops",
        "status" => "Resolved",
        "priority" => "Medium",
        "has_diag" => false,
    ],
    [
        "id" => "INC-1015",
        "subject" => "Audit printer spooler queue on Floor 3",
        "note" => "Duplicate jobs cleared from print spooler service.",
        "requester" => "a.lin",
        "status" => "Closed",
        "priority" => "Low",
        "has_diag" => false,
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Oblivion IT Service Desk — Ticket Queue</title>
    <style>
        :root {
            --bg: #0b0c10;
            --surface: #151722;
            --border: #272b3d;
            --accent: #e11d48;
            --text: #e2e8f0;
            --muted: #64748b;
        }
        body {
            font-family: monospace;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 30px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border);
            padding-bottom: 15px;
            margin-bottom: 18px;
        }
        .nav-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 22px;
            border-bottom: 1px solid var(--border);
            padding-bottom: 12px;
            flex-wrap: wrap;
        }
        .nav-tab {
            background: transparent;
            border: 1px solid var(--border);
            color: var(--muted);
            padding: 7px 14px;
            border-radius: 4px;
            font-family: monospace;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        .nav-tab.active {
            background: var(--surface);
            color: var(--text);
            border-color: var(--accent);
        }
        .nav-tab:hover {
            color: #fff;
        }
        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 25px;
        }
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: #0d0f17;
            border: 1px solid var(--border);
            border-radius: 4px;
            padding: 14px 18px;
        }
        .stat-label {
            color: var(--muted);
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 4px;
        }
        .stat-value {
            color: #fff;
            font-size: 1.4rem;
            font-weight: bold;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88rem;
        }
        th, td {
            text-align: left;
            padding: 12px 10px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }
        th {
            color: var(--muted);
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        tr.ticket-row:hover, tr.data-row:hover {
            background: #1a1d2b;
        }
        tr.clickable-ticket {
            cursor: pointer;
        }
        .ticket-note {
            color: var(--muted);
            font-size: 0.78rem;
            margin-top: 4px;
        }
        .pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 3px;
            font-size: 0.75rem;
            border: 1px solid var(--border);
            background: #0d0f17;
        }
        .prio-high { color: #f43f5e; border-color: #881337; }
        .prio-med  { color: #f59e0b; border-color: #78350f; }
        .prio-low  { color: #94a3b8; }
        .status-open { color: #38bdf8; }
        .status-prog { color: #f59e0b; }
        .status-done { color: #22c55e; }
        input[type="text"] {
            background: #0d0f17;
            border: 1px solid var(--border);
            color: #38bdf8;
            padding: 10px;
            width: 350px;
            font-family: monospace;
            border-radius: 4px;
        }
        button, .btn {
            background: var(--accent);
            border: none;
            color: #fff;
            padding: 10px 18px;
            font-family: monospace;
            font-weight: bold;
            border-radius: 4px;
            cursor: pointer;
        }
        .btn-secondary {
            background: #0d0f17;
            border: 1px solid var(--border);
            color: var(--text);
            padding: 6px 10px;
            font-size: 0.78rem;
        }
        .btn-secondary:hover {
            border-color: var(--accent);
        }
        pre {
            background: #08090d;
            border: 1px solid var(--border);
            padding: 15px;
            color: #22c55e;
            overflow-x: auto;
            border-radius: 4px;
        }
        a { color: var(--muted); text-decoration: none; }
        a:hover { color: #fff; }
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(5, 6, 10, 0.82);
            align-items: center;
            justify-content: center;
            padding: 20px;
            z-index: 50;
        }
        .modal-backdrop.open {
            display: flex;
        }
        .modal-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 24px;
            width: 100%;
            max-width: 740px;
            max-height: 88vh;
            overflow-y: auto;
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border);
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .coming-soon {
            display: none;
        }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <strong>OBLIVION IT SERVICE DESK [D-SRV01]</strong>
            <span style="color: var(--muted); font-size: 0.85rem; margin-left: 15px;">Operator: <?php echo htmlspecialchars($_SESSION['user']); ?></span>
        </div>
        <div>
            <a href="logout.php">[ Terminate Session ]</a>
        </div>
    </div>

    <div class="nav-tabs">
        <button type="button" class="nav-tab active" onclick="showTab('queue', this)">Ticket Queue</button>
        <button type="button" class="nav-tab" onclick="showTab('orders', this)">Orders</button>
        <button type="button" class="nav-tab" onclick="showTab('inventory', this)">Inventory</button>
        <button type="button" class="nav-tab" onclick="showTab('customers', this)">Customers</button>
        <button type="button" class="nav-tab" onclick="showTab('users', this)">Users</button>
        <button type="button" class="nav-tab" onclick="showTab('kb', this)">Knowledge Base</button>
        <button type="button" class="nav-tab" onclick="showTab('settings', this)">Settings</button>
    </div>

    <!-- TAB 1: Ticket Queue (Existing unmodified) -->
    <div id="tab-queue" class="panel">
        <h3 style="margin-top: 0;">Active Ticket Queue</h3>
        <p style="color: var(--muted); font-size: 0.85rem;">Select an incident to review notes. Network diagnostics are enabled on routing verification tickets.</p>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Subject</th>
                    <th>Requester</th>
                    <th>Status</th>
                    <th>Priority</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tickets as $t): ?>
                    <?php
                        $prioClass = $t['priority'] === 'High' ? 'prio-high' : ($t['priority'] === 'Medium' ? 'prio-med' : 'prio-low');
                        $statusClass = ($t['status'] === 'Open' || $t['status'] === 'Pending') ? 'status-open' : ($t['status'] === 'In Progress' ? 'status-prog' : 'status-done');
                    ?>
                    <tr class="ticket-row <?php echo $t['has_diag'] ? 'clickable-ticket' : ''; ?>" <?php echo $t['has_diag'] ? 'onclick="openDiagModal()"' : ''; ?>>
                        <td><code><?php echo htmlspecialchars($t['id']); ?></code></td>
                        <td>
                            <div><strong><?php echo htmlspecialchars($t['subject']); ?></strong></div>
                            <div class="ticket-note"><?php echo htmlspecialchars($t['note']); ?></div>
                        </td>
                        <td><?php echo htmlspecialchars($t['requester']); ?></td>
                        <td><span class="pill <?php echo $statusClass; ?>"><?php echo htmlspecialchars($t['status']); ?></span></td>
                        <td><span class="pill <?php echo $prioClass; ?>"><?php echo htmlspecialchars($t['priority']); ?></span></td>
                        <td>
                            <?php if ($t['has_diag']): ?>
                                <button type="button" class="btn-secondary" onclick="event.stopPropagation(); openDiagModal();">Run Diagnostics</button>
                            <?php else: ?>
                                <span style="color: var(--muted); font-size: 0.78rem;">Static record</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 2: Orders (New, connected to store.db) -->
    <div id="tab-orders" class="panel" style="display: none;">
        <h3 style="margin-top: 0;">Hardware Procurement Orders</h3>
        <p style="color: var(--muted); font-size: 0.85rem;">Authoritative record of defense requisitions and fulfillment commitments from <code>/var/www/data/store.db</code>.</p>

        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-label">Total Cumulative Revenue</div>
                <div class="stat-value" style="color: #22c55e;">$<?php echo number_format($totalRevenue, 2); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total Orders Logged</div>
                <div class="stat-value"><?php echo $totalOrdersCount; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Active / Pending Dispatch</div>
                <div class="stat-value" style="color: #38bdf8;"><?php echo $pendingOrdersCount; ?></div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Order Number</th>
                    <th>Timestamp</th>
                    <th>Customer / POC</th>
                    <th>Items</th>
                    <th>Total Amount</th>
                    <th>Payment Method &amp; Ref</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($storeOrders)): ?>
                    <tr><td colspan="7" style="color: var(--muted); text-align: center; padding: 20px;">No procurement orders found in store database.</td></tr>
                <?php else: ?>
                    <?php foreach ($storeOrders as $o): ?>
                        <?php
                            $stClass = ($o['status'] === 'Completed') ? 'status-done' : (($o['status'] === 'Shipped') ? 'status-open' : 'status-prog');
                        ?>
                        <tr class="data-row">
                            <td><code><?php echo htmlspecialchars($o['order_number']); ?></code></td>
                            <td style="color: var(--muted); font-size: 0.8rem;"><?php echo htmlspecialchars($o['created_at']); ?></td>
                            <td>
                                <div><strong><?php echo htmlspecialchars($o['customer_name']); ?></strong></div>
                                <div style="color: var(--muted); font-size: 0.78rem;"><?php echo htmlspecialchars($o['customer_email']); ?></div>
                            </td>
                            <td><?php echo (int)$o['item_count']; ?> item(s)</td>
                            <td style="font-weight: bold; color: #fff;">$<?php echo number_format($o['total_amount'], 2); ?></td>
                            <td>
                                <div><?php echo htmlspecialchars($o['payment_method']); ?></div>
                                <code style="color: var(--muted); font-size: 0.75rem;"><?php echo htmlspecialchars($o['payment_ref']); ?></code>
                            </td>
                            <td><span class="pill <?php echo $stClass; ?>"><?php echo htmlspecialchars($o['status']); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 3: Inventory (New, connected to store.db) -->
    <div id="tab-inventory" class="panel" style="display: none;">
        <h3 style="margin-top: 0;">Hardware Appliance Inventory</h3>
        <p style="color: var(--muted); font-size: 0.85rem;">Stock levels and unit pricing for cryptographic hardware products managed by D-SRV01.</p>

        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-label">Active Hardware Models</div>
                <div class="stat-value"><?php echo count($storeProducts); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Physical Units In Stock</div>
                <div class="stat-value" style="color: #38bdf8;"><?php echo $totalInventoryStock; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total Inventory Valuation</div>
                <div class="stat-value" style="color: #22c55e;">$<?php echo number_format($totalInventoryValue, 2); ?></div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Product Specification</th>
                    <th>Classification Category</th>
                    <th>Unit Price</th>
                    <th>Stock Level</th>
                    <th>Assurance</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($storeProducts)): ?>
                    <tr><td colspan="6" style="color: var(--muted); text-align: center; padding: 20px;">No inventory catalog records found in store database.</td></tr>
                <?php else: ?>
                    <?php foreach ($storeProducts as $p): ?>
                        <tr class="data-row">
                            <td><code><?php echo htmlspecialchars($p['sku']); ?></code></td>
                            <td>
                                <div><strong><?php echo htmlspecialchars($p['name']); ?></strong></div>
                                <div class="ticket-note"><?php echo htmlspecialchars(substr($p['description'], 0, 90)) . '...'; ?></div>
                            </td>
                            <td><span class="pill prio-low"><?php echo htmlspecialchars($p['category']); ?></span></td>
                            <td style="font-weight: bold; color: #fff;">$<?php echo number_format($p['price'], 2); ?></td>
                            <td>
                                <?php if ($p['stock'] < 10): ?>
                                    <span class="pill prio-high"><?php echo (int)$p['stock']; ?> Low Stock</span>
                                <?php else: ?>
                                    <span class="pill status-done"><?php echo (int)$p['stock']; ?> In Stock</span>
                                <?php endif; ?>
                            </td>
                            <td style="color: #f59e0b; font-size: 0.8rem;">★ <?php echo htmlspecialchars($p['rating'] ?? '4.9'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 4: Customers (New, connected to store.db) -->
    <div id="tab-customers" class="panel" style="display: none;">
        <h3 style="margin-top: 0;">Authorized Procurement Clients</h3>
        <p style="color: var(--muted); font-size: 0.85rem;">Contracting agencies and corporate client records stored on D-SRV01.</p>

        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-label">Total Registered Accounts</div>
                <div class="stat-value"><?php echo count($storeCustomers); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Cumulative Requisitions</div>
                <div class="stat-value" style="color: #38bdf8;"><?php echo $totalOrdersCount; ?></div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Authorized Officer</th>
                    <th>Contracting Enterprise</th>
                    <th>Secure Email &amp; Phone</th>
                    <th>Consignment Address</th>
                    <th>Requisitions</th>
                    <th>Total Spend</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($storeCustomers)): ?>
                    <tr><td colspan="7" style="color: var(--muted); text-align: center; padding: 20px;">No customer records found in store database.</td></tr>
                <?php else: ?>
                    <?php foreach ($storeCustomers as $c): ?>
                        <tr class="data-row">
                            <td><code>CST-<?php echo str_pad($c['id'], 3, '0', STR_PAD_LEFT); ?></code></td>
                            <td><strong><?php echo htmlspecialchars($c['name']); ?></strong></td>
                            <td style="color: #38bdf8;"><?php echo htmlspecialchars($c['company'] ?? 'Defense Entity'); ?></td>
                            <td>
                                <div><?php echo htmlspecialchars($c['email']); ?></div>
                                <div style="color: var(--muted); font-size: 0.75rem;"><?php echo htmlspecialchars($c['phone'] ?? 'N/A'); ?></div>
                            </td>
                            <td style="color: var(--muted); font-size: 0.78rem; max-width: 260px;"><?php echo htmlspecialchars($c['address']); ?></td>
                            <td><span class="pill status-open"><?php echo (int)$c['order_count']; ?> order(s)</span></td>
                            <td style="font-weight: bold; color: #22c55e;">$<?php echo number_format($c['total_spent'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB PLACEHOLDER for Users, KB, Settings -->
    <div id="tab-placeholder" class="panel coming-soon">
        <h3 id="placeholder-title" style="margin-top: 0;">Module Coming Soon</h3>
        <p style="color: var(--muted); font-size: 0.85rem;">This helpdesk portal section is scheduled for an upcoming sprint and is currently disabled in staging.</p>
    </div>

    <!-- RCE Diagnostic Modal (Existing unmodified) -->
    <div id="diag-modal" class="modal-backdrop<?php echo ($output !== '') ? ' open' : ''; ?>">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <strong>INC-1042 // Verify DMZ routing for new diagnostics tool</strong>
                    <div style="color: var(--muted); font-size: 0.8rem; margin-top: 4px;">Requester: j.keller &bull; Priority: High</div>
                </div>
                <button type="button" class="btn-secondary" onclick="closeDiagModal()">Close</button>
            </div>

            <h4>L3 Network Probing Utility</h4>
            <p style="color: var(--muted); font-size: 0.85rem;">Issue an ICMP probe against perimeter-adjacent endpoints to verify segment routing status for INC-1042.</p>
            <form method="POST" action="">
                <input type="text" name="target_host" placeholder="e.g. 10.77.112.5" value="<?php echo htmlspecialchars($target_host); ?>" required>
                <button type="submit" name="diagnose">Execute Probe</button>
            </form>

            <?php if ($output !== ""): ?>
                <h4 style="margin-top: 25px;">Console Diagnostic Output:</h4>
                <pre><?php echo htmlspecialchars($output); ?></pre>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function openDiagModal() {
            document.getElementById('diag-modal').classList.add('open');
        }
        function closeDiagModal() {
            document.getElementById('diag-modal').classList.remove('open');
        }
        function showTab(name, btn) {
            document.querySelectorAll('.nav-tab').forEach(function (el) { el.classList.remove('active'); });
            btn.classList.add('active');

            // Hide all tab panels
            document.getElementById('tab-queue').style.display = 'none';
            document.getElementById('tab-orders').style.display = 'none';
            document.getElementById('tab-inventory').style.display = 'none';
            document.getElementById('tab-customers').style.display = 'none';
            document.getElementById('tab-placeholder').style.display = 'none';

            if (name === 'queue') {
                document.getElementById('tab-queue').style.display = 'block';
            } else if (name === 'orders') {
                document.getElementById('tab-orders').style.display = 'block';
            } else if (name === 'inventory') {
                document.getElementById('tab-inventory').style.display = 'block';
            } else if (name === 'customers') {
                document.getElementById('tab-customers').style.display = 'block';
            } else {
                var titles = {
                    users: 'Users Directory — Coming Soon',
                    kb: 'Knowledge Base — Coming Soon',
                    settings: 'Portal Settings — Coming Soon'
                };
                document.getElementById('placeholder-title').textContent = titles[name] || 'Coming Soon';
                document.getElementById('tab-placeholder').style.display = 'block';
            }
        }
    </script>
</body>
</html>
