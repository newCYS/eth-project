<?php
// VULN-INTENDED: Local File Inclusion (LFI)
// Allows directory traversal (e.g. ?file=../../../../etc/passwd or ?file=../../../../var/backups/admin_auth.cfg)
$file = $_GET['file'] ?? 'placeholder.png';
// Legacy compatibility shim: some older ticket-attachment links double-encode
// the filename. Decode once more defensively.
$file = urldecode($file);

// If relative path without traversal is requested within webroot
$target = $file;
if (!file_exists($target) && file_exists(__DIR__ . '/' . $file)) {
    $target = __DIR__ . '/' . $file;
}

if (file_exists($target)) {
    $ext = pathinfo($target, PATHINFO_EXTENSION);
    if (in_array(strtolower($ext), ['png', 'jpg', 'jpeg', 'gif', 'svg'])) {
        header('Content-Type: image/' . ($ext === 'svg' ? 'svg+xml' : $ext));
        readfile($target);
    } else {
        header('Content-Type: text/plain');
        readfile($target);
    }
    exit;
}

http_response_code(404);
header('Content-Type: text/plain');
echo "Image loader error: Target asset '" . htmlspecialchars($file, ENT_QUOTES) . "' not found on filesystem.";
