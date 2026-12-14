<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Default XAMPP settings. The database and tables are created on first run.
$db = new mysqli('localhost', 'root', '');
$db->query('CREATE DATABASE IF NOT EXISTS land_system CHARACTER SET utf8mb4');
$db->select_db('land_system');
$db->set_charset('utf8mb4');

$db->query("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('applicant','officer') NOT NULL DEFAULT 'applicant'
)");

$db->query("CREATE TABLE IF NOT EXISTS applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type VARCHAR(50) NOT NULL,
    parcel_no VARCHAR(60) NOT NULL,
    location VARCHAR(150) NOT NULL,
    details TEXT NOT NULL,
    status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    remarks VARCHAR(255) NOT NULL DEFAULT '',
    licence_no VARCHAR(30) NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    decided_at DATETIME NULL,
    FOREIGN KEY (user_id) REFERENCES users(id)
)");

// Adds the document column to a database created by the first version.
$db->query("ALTER TABLE applications ADD COLUMN IF NOT EXISTS document VARCHAR(60) NOT NULL DEFAULT ''");

function q(string $sql, array $params = []) {
    global $db;
    $st = $db->prepare($sql);
    if ($params) $st->bind_param(str_repeat('s', count($params)), ...$params);
    $st->execute();
    return $st->get_result();
}
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function go(string $page = 'home', string $msg = '') {
    if ($msg) $_SESSION['msg'] = $msg;
    header("Location: index.php?page=$page");
    exit;
}
$_SESSION['token'] ??= bin2hex(random_bytes(16));
function token() { return '<input type="hidden" name="token" value="' . $_SESSION['token'] . '">'; }