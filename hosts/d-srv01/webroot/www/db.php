<?php
// OBLIVION CORP — Store Database Connection Provider

function get_db(): PDO {
    static $db = null;
    if ($db === null) {
        $dbPath = '/var/www/data/store.db';
        if (!file_exists($dbPath)) {
            // Fallback for local testing if path differs
            $dbPath = __DIR__ . '/../../data/store.db';
        }
        $db = new PDO('sqlite:' . $dbPath);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $db->exec('PRAGMA foreign_keys = ON;');
    }
    return $db;
}
