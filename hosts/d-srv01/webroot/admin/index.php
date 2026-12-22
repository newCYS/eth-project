<?php
session_start();

$valid_user = "admin";
$valid_pass = "OblivionControl#2026";
$error = "";

if (isset($_POST['login'])) {
    $user = $_POST['username'] ?? '';
    $pass = $_POST['password'] ?? '';

    if ($user === $valid_user && $pass === $valid_pass) {
        $_SESSION['admin_auth'] = true;
        $_SESSION['user'] = $user;
        header("Location: dashboard.php");
        exit;
    } else {
        $error = "Authentication failed: Invalid operator credentials.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Oblivion IT Service Desk — Operator Gateway</title>
    <style>
        :root {
            --bg: #090a0f;
            --card: #13141f;
            --border: #2b2e44;
            --accent: #e11d48;
            --text: #f1f5f9;
        }
        body {
            background: var(--bg);
            color: var(--text);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
            margin: 0;
        }
        .login-box {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 32px;
            width: 360px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.5);
        }
        h2 { margin-top: 0; font-size: 1.3rem; letter-spacing: 0.05em; color: #fff; }
        .form-group { margin-bottom: 16px; }
        label { display: block; margin-bottom: 6px; font-size: 0.85rem; color: #94a3b8; }
        input[type="text"], input[type="password"] {
            width: 100%;
            padding: 10px;
            background: #0d0e15;
            border: 1px solid var(--border);
            border-radius: 4px;
            color: #fff;
            box-sizing: border-box;
        }
        input[type="submit"] {
            width: 100%;
            padding: 10px;
            background: var(--accent);
            border: none;
            border-radius: 4px;
            color: #fff;
            font-weight: 600;
            cursor: pointer;
            margin-top: 8px;
        }
        .error { color: #f43f5e; font-size: 0.85rem; margin-bottom: 12px; }
        .footer { font-size: 0.75rem; color: #64748b; margin-top: 20px; text-align: center; }
    </style>
</head>
<body>
    <div class="login-box">
        <h2>IT SERVICE DESK</h2>
        <div style="font-size: 0.8rem; color: #64748b; margin-bottom: 20px;">D-SRV01 HELPDESK OPERATOR PORTAL</div>
        <?php if ($error): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <form method="POST" action="">
            <div class="form-group">
                <label for="username">Operator ID</label>
                <input type="text" id="username" name="username" required autofocus>
            </div>
            <div class="form-group">
                <label for="password">Security Keyphrase</label>
                <input type="password" id="password" name="password" required>
            </div>
            <input type="submit" name="login" value="Sign In to Queue">
        </form>
        <div class="footer">Oblivion Corp Internal Ticketing Subsystem</div>
    </div>
</body>
</html>
