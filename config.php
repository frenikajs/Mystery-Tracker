<?php
// ─── Error reporting (disable in production) ──────────────────────────────
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// America/Chicago, like every other Frenika Devon app (none was set before, 2026-10-18).
date_default_timezone_set('America/Chicago');

require_once __DIR__ . '/configs/db.php';

// ADMIN_PASSWORD is defined in configs/db.php (untracked, kept out of version
// control). This fallback only applies if that file didn't set one.
if (!defined('ADMIN_PASSWORD')) {
    define('ADMIN_PASSWORD', 'change-me');
}

define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_WEB', 'uploads/');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    try {
        if (DB_MODE === 'sqlite') {
            $dir = dirname(SQLITE_FILE);
            if (!is_dir($dir)) mkdir($dir, 0755, true);

            $pdo = new PDO('sqlite:' . SQLITE_FILE, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            // Enable foreign key enforcement and WAL mode for SQLite
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA journal_mode = WAL');

            initSQLite($pdo);

        } else {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        }
    } catch (PDOException $e) {
        die('<p style="color:red;font-family:sans-serif;padding:2rem;">Database error: '
            . htmlspecialchars($e->getMessage()) . '</p>');
    }

    return $pdo;
}

// Creates tables the first time the SQLite file is opened
function initSQLite(PDO $pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS ' . TBL_MYSTERY . ' (
        ' . COL_M_ID     . ' INTEGER PRIMARY KEY AUTOINCREMENT,
        ' . COL_M_NAME   . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_M_DESC   . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_M_CODE   . ' TEXT    NOT NULL UNIQUE,
        ' . COL_M_PCLUES . ' INTEGER NOT NULL DEFAULT 0
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS ' . TBL_CLUES . ' (
        ' . COL_C_ID           . ' INTEGER PRIMARY KEY AUTOINCREMENT,
        ' . COL_C_ACCESS       . ' TEXT    NOT NULL UNIQUE,
        ' . COL_C_MYSTERY_ID   . ' INTEGER NOT NULL,
        ' . COL_C_ORDER        . ' INTEGER NOT NULL DEFAULT 0,
        ' . COL_C_TEXT         . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_C_FILE         . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_C_INSTRUCTIONS . ' TEXT    NOT NULL DEFAULT \'\',
        FOREIGN KEY (' . COL_C_MYSTERY_ID . ') REFERENCES ' . TBL_MYSTERY . '(' . COL_M_ID . ')
            ON UPDATE CASCADE ON DELETE CASCADE
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS ' . TBL_SOLUTIONS . ' (
        ' . COL_S_ID           . ' INTEGER PRIMARY KEY AUTOINCREMENT,
        ' . COL_S_MYSTERY_ID   . ' INTEGER NOT NULL UNIQUE,
        ' . COL_S_ACCESS       . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_S_TEXT         . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_S_FILE         . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_S_INSTRUCTIONS . ' TEXT    NOT NULL DEFAULT \'\',
        FOREIGN KEY (' . COL_S_MYSTERY_ID . ') REFERENCES ' . TBL_MYSTERY . '(' . COL_M_ID . ')
            ON UPDATE CASCADE ON DELETE CASCADE
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS ' . TBL_HINTS . ' (
        ' . COL_H_ID         . ' INTEGER PRIMARY KEY AUTOINCREMENT,
        ' . COL_H_CLUE_ID    . ' INTEGER NOT NULL,
        ' . COL_H_MYSTERY_ID . ' INTEGER NOT NULL,
        ' . COL_H_FILE       . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_H_TEXT       . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_H_ORDER      . ' INTEGER NOT NULL DEFAULT 0,
        FOREIGN KEY (' . COL_H_CLUE_ID . ') REFERENCES ' . TBL_CLUES . '(' . COL_C_ID . ')
            ON UPDATE CASCADE ON DELETE CASCADE
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS ' . TBL_ATTRIBUTES . ' (
        ' . COL_A_ID         . ' INTEGER PRIMARY KEY AUTOINCREMENT,
        ' . COL_A_MYSTERY_ID . ' INTEGER NOT NULL,
        ' . COL_A_CSS        . ' VARCHAR(25) NOT NULL DEFAULT \'\',
        ' . COL_A_VALUE      . ' VARCHAR(10) NOT NULL DEFAULT \'\',
        FOREIGN KEY (' . COL_A_MYSTERY_ID . ') REFERENCES ' . TBL_MYSTERY . '(' . COL_M_ID . ')
            ON UPDATE CASCADE ON DELETE CASCADE
    )');

    $pdo->exec('CREATE TABLE IF NOT EXISTS ' . TBL_INTRODUCTIONS . ' (
        ' . COL_I_ID           . ' INTEGER PRIMARY KEY AUTOINCREMENT,
        ' . COL_I_MYSTERY_ID   . ' INTEGER NOT NULL UNIQUE,
        ' . COL_I_ACCESS       . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_I_TEXT         . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_I_FILE         . ' TEXT    NOT NULL DEFAULT \'\',
        ' . COL_I_INSTRUCTIONS . ' TEXT    NOT NULL DEFAULT \'\',
        FOREIGN KEY (' . COL_I_MYSTERY_ID . ') REFERENCES ' . TBL_MYSTERY . '(' . COL_M_ID . ')
            ON UPDATE CASCADE ON DELETE CASCADE
    )');
}
