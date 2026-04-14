<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db_connect.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$token = $_GET['token'] ?? '';

if (empty($token)) {
    setFlash('Invalid verification link.', 'danger');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// 1. Find user by token
$stmt = $pdo->prepare('SELECT id, token_expiry FROM users WHERE email_token = :token AND is_email_verified = 0 LIMIT 1');
$stmt->execute([':token' => $token]);
$user = $stmt->fetch();

if (!$user) {
    setFlash('Invalid or already used verification link.', 'warning');
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// 2. Check Expiry
$expiry = strtotime($user['token_expiry']);
if (time() > $expiry) {
    setFlash('Verification link has expired. Please sign up again.', 'danger');
    header('Location: ' . BASE_URL . '/signup.php');
    exit;
}

// 3. Activate Account
$stmt = $pdo->prepare('UPDATE users SET is_email_verified = 1, email_token = NULL, token_expiry = NULL WHERE id = :id');
$stmt->execute([':id' => $user['id']]);

setFlash('Email verified successfully! You can now log in.', 'success');
header('Location: ' . BASE_URL . '/login.php');
exit;

require_once __DIR__ . '/includes/header.php';
?>
