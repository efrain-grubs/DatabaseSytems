<?php
session_start();
header('Content-Type: application/json');

function paymentResponse(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

$memberId = $_SESSION['member_id'] ?? null;
if (!$memberId) {
    paymentResponse(401, ['message' => 'Log in to view or record test payments.']);
}

$token = $_SESSION['payment_token'] ??= bin2hex(random_bytes(32));
try {
    $db = require __DIR__ . '/db.php';
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $memberships = $db->prepare('SELECT MembershipId, PlanName FROM MEMBERSHIP
            JOIN MEMBERSHIP_PLAN USING (PlanId) WHERE MemberId = ? ORDER BY MembershipId DESC');
        $memberships->execute([$memberId]);
        $history = $db->prepare('SELECT TransactionId, MembershipId, Amount, TransactionDate, PaymentMethod, PaymentStatus
            FROM `TRANSACTION` JOIN MEMBERSHIP USING (MembershipId)
            WHERE MemberId = ? ORDER BY TransactionDate DESC, TransactionId DESC');
        $history->execute([$memberId]);
        paymentResponse(200, ['memberships' => $memberships->fetchAll(PDO::FETCH_ASSOC),
            'transactions' => $history->fetchAll(PDO::FETCH_ASSOC), 'token' => $token]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: GET, POST');
        paymentResponse(405, ['message' => 'Method unavailable.']);
    }
    if (!hash_equals($token, $_SERVER['HTTP_X_PAYMENT_TOKEN'] ?? '')) {
        paymentResponse(403, ['message' => 'Reload the page and try again.']);
    }

    $membershipId = filter_var($_POST['MembershipId'] ?? '', FILTER_VALIDATE_INT);
    $amount = $_POST['Amount'] ?? '';
    $method = $_POST['PaymentMethod'] ?? '';
    if (!$membershipId || !is_string($amount) || !preg_match('/^[0-9]{1,6}(?:\.[0-9]{1,2})?$/D', $amount) ||
        $amount <= 0 || !in_array($method, ['Credit Card', 'Debit Card', 'Bank Transfer'], true)) {
        paymentResponse(422, ['message' => 'Choose a membership and payment method, and enter an amount between $0.01 and $999,999.99.']);
    }

    $insert = $db->prepare("INSERT INTO `TRANSACTION` (MembershipId, Amount, TransactionDate, PaymentMethod, PaymentStatus)
        SELECT MembershipId, ?, CURRENT_DATE, ?, 'Simulated' FROM MEMBERSHIP WHERE MembershipId = ? AND MemberId = ?");
    $insert->execute([$amount, $method, $membershipId, $memberId]);
    if (!$insert->rowCount()) {
        paymentResponse(422, ['message' => 'Choose one of your memberships.']);
    }
    paymentResponse(201, ['message' => 'Test payment recorded.']);
} catch (PDOException $error) {
    error_log($error->getMessage());
    paymentResponse(500, ['message' => 'Could not load or record payments.']);
}
