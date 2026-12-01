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
        // Reports: summary queries using GROUP BY with aggregate functions.
        $revenue = $db->query('SELECT p.PlanName, COUNT(DISTINCT m.MembershipId) AS Memberships,
                COUNT(t.TransactionId) AS Payments, COALESCE(SUM(t.Amount), 0) AS Revenue
            FROM MEMBERSHIP_PLAN p
            LEFT JOIN MEMBERSHIP m ON m.PlanId = p.PlanId
            LEFT JOIN `TRANSACTION` t ON t.MembershipId = m.MembershipId
            GROUP BY p.PlanId, p.PlanName
            ORDER BY Revenue DESC, p.PlanName');
        $trainerLoad = $db->query("SELECT tr.FirstName, tr.LastName, tr.Specialization,
                COUNT(a.AppointmentId) AS Appointments,
                COALESCE(SUM(a.Status = 'Scheduled'), 0) AS Scheduled
            FROM TRAINER tr
            LEFT JOIN TRAINER_APPOINTMENT a ON a.TrainerId = tr.TrainerId
            GROUP BY tr.TrainerId, tr.FirstName, tr.LastName, tr.Specialization
            ORDER BY Appointments DESC, tr.LastName, tr.FirstName");
        $equipmentStatus = $db->query('SELECT Status, COUNT(*) AS Total
            FROM EQUIPMENT GROUP BY Status ORDER BY Total DESC, Status');
        adminResponse(200, [
            'equipment' => $equipment->fetchAll(PDO::FETCH_ASSOC),
            'reports' => [
                'revenue' => $revenue->fetchAll(PDO::FETCH_ASSOC),
                'trainers' => $trainerLoad->fetchAll(PDO::FETCH_ASSOC),
                'equipmentStatus' => $equipmentStatus->fetchAll(PDO::FETCH_ASSOC),
            ],
            'token' => $token,
        ]);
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
    $statuses = ['Available', 'In Use', 'Under Maintenance'];
    if (in_array($_POST['Action'] ?? '', ['UpdateEquipmentStatus', 'DeleteEquipment'], true)) {
        $equipmentId = filter_var($_POST['EquipmentId'] ?? '', FILTER_VALIDATE_INT);
        if (!$equipmentId) {
            adminResponse(422, ['message' => 'Choose a piece of equipment.']);
        }
        if ($_POST['Action'] === 'DeleteEquipment') {
            $delete = $db->prepare('DELETE FROM EQUIPMENT WHERE EquipmentId = ?');
            $delete->execute([$equipmentId]);
            if (!$delete->rowCount()) {
                adminResponse(404, ['message' => 'That equipment was not found.']);
            }
            adminResponse(200, ['message' => 'Equipment deleted.']);
        }
        $status = $_POST['Status'] ?? '';
        if (!in_array($status, $statuses, true)) {
            adminResponse(422, ['message' => 'Choose a valid equipment status.']);
        }
        $find = $db->prepare('SELECT 1 FROM EQUIPMENT WHERE EquipmentId = ?');
        $find->execute([$equipmentId]);
        if (!$find->fetchColumn()) {
            adminResponse(404, ['message' => 'That equipment was not found.']);
        }
        $update = $db->prepare('UPDATE EQUIPMENT SET Status = ? WHERE EquipmentId = ?');
        $update->execute([$status, $equipmentId]);
        adminResponse(200, ['message' => 'Equipment status updated.']);
    }
    if (($_POST['Action'] ?? '') !== 'AddEquipment') {
        adminResponse(422, ['message' => 'Choose an admin action.']);
    }

    $name = adminField('EquipmentName', 50);
    $type = adminField('EquipmentType', 50);
    $status = $_POST['Status'] ?? '';
    if (!in_array($status, $statuses, true)) {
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
    if (($error->errorInfo[1] ?? null) === 1451) {
        adminResponse(409, ['message' => 'That equipment has usage history, so it cannot be deleted. Mark it Under Maintenance instead.']);
    }
    error_log($error->getMessage());
    adminResponse(500, ['message' => 'Could not complete the admin request.']);
}
