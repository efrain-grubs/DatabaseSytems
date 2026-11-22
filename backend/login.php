<?php
session_start();
header('Content-Type: application/json');

$db = require __DIR__ . '/db.php';

$query = $db->prepare('SELECT MemberId, Password FROM MEMBER WHERE Email = ?');
$query->execute([$_POST['Email'] ?? '']);
$member = $query->fetch(PDO::FETCH_ASSOC);

if (!$member || !password_verify($_POST['Password'] ?? '', $member['Password'])) {
    http_response_code(401);
    echo json_encode(['message' => 'Invalid email or password.']);
    exit;
}

session_regenerate_id(true);
$_SESSION['member_id'] = $member['MemberId'];
echo json_encode(['message' => 'Login successful.']);
