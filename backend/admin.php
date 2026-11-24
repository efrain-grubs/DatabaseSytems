<?php
session_start();
header('Content-Type: application/json');

function adminResponse(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function adminField(string $name, int $limit, bool $required = true): ?string
{
    $value = $_POST[$name] ?? '';
    if (!is_string($value)) {
        adminResponse(422, ['message' => 'Check the form fields.']);
    }
    $value = trim($value);
    if (mb_strlen($value, 'UTF-8') > $limit || ($required && $value === '')) {
        adminResponse(422, ['message' => 'Check the form fields and their lengths.']);
    }
    return $value === '' ? null : $value;
}

$memberId = $_SESSION['member_id'] ?? null;
if (!$memberId) {
    adminResponse(401, ['message' => 'Log in with an administrator account.']);
}

try {
    $db = require __DIR__ . '/db.php';
    $role = $db->prepare('SELECT IsAdmin FROM MEMBER WHERE MemberId = ?');
    $role->execute([$memberId]);
    if (!$role->fetchColumn()) {
        adminResponse(403, ['message' => 'Administrator access is required.']);
    }

    $token = $_SESSION['admin_token'] ??= bin2hex(random_bytes(32));
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $equipment = $db->query('SELECT EquipmentId, EquipmentName, EquipmentType, Status
            FROM EQUIPMENT JOIN EQUIPMENT_MODEL USING (EquipmentName) ORDER BY EquipmentId');
        adminResponse(200, ['equipment' => $equipment->fetchAll(PDO::FETCH_ASSOC), 'token' => $token]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: GET, POST');
        adminResponse(405, ['message' => 'Method unavailable.']);
    }
    if (!hash_equals($token, $_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '')) {
        adminResponse(403, ['message' => 'Reload the page and try again.']);
    }

    if (($_POST['Action'] ?? '') === 'AddTrainer') {
        $email = adminField('Email', 100);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            adminResponse(422, ['message' => 'Enter a valid trainer email.']);
        }
        $insert = $db->prepare('INSERT INTO TRAINER (FirstName, LastName, Email, Phone, Specialization)
            VALUES (?, ?, ?, ?, ?)');
        $insert->execute([adminField('FirstName', 50), adminField('LastName', 50), $email,
            adminField('Phone', 20, false), adminField('Specialization', 100, false)]);
        adminResponse(201, ['message' => 'Trainer added.']);
    }
    if (($_POST['Action'] ?? '') !== 'AddEquipment') {
        adminResponse(422, ['message' => 'Choose an admin action.']);
    }

    $name = adminField('EquipmentName', 50);
    $type = adminField('EquipmentType', 50);
    $status = $_POST['Status'] ?? '';
    if (!in_array($status, ['Available', 'In Use', 'Under Maintenance'], true)) {
        adminResponse(422, ['message' => 'Choose a valid equipment status.']);
    }

    $db->beginTransaction();
    $model = $db->prepare('INSERT INTO EQUIPMENT_MODEL (EquipmentName, EquipmentType) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE EquipmentName = EquipmentName');
    $model->execute([$name, $type]);
    $existing = $db->prepare('SELECT 1 FROM EQUIPMENT_MODEL WHERE EquipmentName = ? AND EquipmentType = ?');
    $existing->execute([$name, $type]);
    if (!$existing->fetchColumn()) {
        $db->rollBack();
        adminResponse(409, ['message' => 'That equipment model already has a different type.']);
    }
    $insert = $db->prepare('INSERT INTO EQUIPMENT (EquipmentName, Status) VALUES (?, ?)');
    $insert->execute([$name, $status]);
    $db->commit();
    adminResponse(201, ['message' => 'Equipment added.']);
} catch (PDOException $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log($error->getMessage());
    adminResponse(500, ['message' => 'Could not complete the admin request.']);
}
