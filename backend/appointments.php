<?php
session_start();
header('Content-Type: application/json');

function appointmentResponse(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

$memberId = $_SESSION['member_id'] ?? null;
if (!$memberId) {
    appointmentResponse(401, ['message' => 'Log in to view or book appointments.']);
}

$token = $_SESSION['appointment_token'] ??= bin2hex(random_bytes(32));
$method = $_SERVER['REQUEST_METHOD'];
try {
    $db = require __DIR__ . '/db.php';
    if ($method === 'GET') {
        $trainers = $db->query('SELECT TrainerId, FirstName, LastName FROM TRAINER ORDER BY LastName, FirstName, TrainerId');
        $appointments = $db->prepare('SELECT AppointmentId, FirstName, LastName, AppointmentDate, StartTime, EndTime, Status
            FROM TRAINER_APPOINTMENT JOIN TRAINER USING (TrainerId)
            WHERE MemberId = ? ORDER BY AppointmentDate DESC, StartTime DESC, AppointmentId DESC');
        $appointments->execute([$memberId]);
        appointmentResponse(200, ['trainers' => $trainers->fetchAll(PDO::FETCH_ASSOC),
            'appointments' => $appointments->fetchAll(PDO::FETCH_ASSOC), 'token' => $token]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        appointmentResponse(405, ['message' => 'Method unavailable.']);
    }
    if (!hash_equals($token, $_SERVER['HTTP_X_APPOINTMENT_TOKEN'] ?? '')) {
        appointmentResponse(403, ['message' => 'Reload the page and try again.']);
    }

    if (($_POST['Action'] ?? '') === 'Delete') {
        $appointmentId = filter_var($_POST['AppointmentId'] ?? '', FILTER_VALIDATE_INT);
        if (!$appointmentId) {
            appointmentResponse(422, ['message' => 'Choose an appointment to delete.']);
        }
        // MemberId in the WHERE clause stops members from deleting other members' appointments.
        $delete = $db->prepare('DELETE FROM TRAINER_APPOINTMENT WHERE AppointmentId = ? AND MemberId = ?');
        $delete->execute([$appointmentId, $memberId]);
        if (!$delete->rowCount()) {
            appointmentResponse(404, ['message' => 'That appointment was not found.']);
        }
        appointmentResponse(200, ['message' => 'Appointment deleted.']);
    }

    $trainerId = filter_var($_POST['TrainerId'] ?? '', FILTER_VALIDATE_INT);
    $date = $_POST['AppointmentDate'] ?? '';
    $start = $_POST['StartTime'] ?? '';
    $end = $_POST['EndTime'] ?? '';
    $timePattern = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
    if (!$trainerId || !is_string($date) || !is_string($start) || !is_string($end) ||
        !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts) ||
        !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ||
        !preg_match($timePattern, $start) || !preg_match($timePattern, $end) || $start >= $end) {
        appointmentResponse(422, ['message' => 'Choose a trainer, a valid date, and an end time after the start time.']);
    }
    $future = $db->prepare('SELECT TIMESTAMP(?, ?) > CURRENT_TIMESTAMP');
    $future->execute([$date, $start]);
    if (!$future->fetchColumn()) {
        appointmentResponse(422, ['message' => 'Choose an appointment time in the future.']);
    }

    $db->beginTransaction();
    // Lock both participants before checking for overlapping bookings.
    $member = $db->prepare('SELECT MemberId FROM MEMBER WHERE MemberId = ? FOR UPDATE');
    $member->execute([$memberId]);
    if (!$member->fetchColumn()) {
        $db->rollBack();
        appointmentResponse(401, ['message' => 'Log in again to book an appointment.']);
    }
    $trainer = $db->prepare('SELECT TrainerId FROM TRAINER WHERE TrainerId = ? FOR UPDATE');
    $trainer->execute([$trainerId]);
    if (!$trainer->fetchColumn()) {
        $db->rollBack();
        appointmentResponse(422, ['message' => 'Choose an available trainer.']);
    }
    $overlap = $db->prepare("SELECT 1 FROM TRAINER_APPOINTMENT WHERE Status = 'Scheduled'
        AND AppointmentDate = ? AND StartTime < ? AND EndTime > ? AND (TrainerId = ? OR MemberId = ?) LIMIT 1");
    $overlap->execute([$date, $end, $start, $trainerId, $memberId]);
    if ($overlap->fetchColumn()) {
        $db->rollBack();
        appointmentResponse(409, ['message' => 'You or the trainer already have an appointment during that time.']);
    }

    $insert = $db->prepare("INSERT INTO TRAINER_APPOINTMENT (MemberId, TrainerId, AppointmentDate, StartTime, EndTime, Status)
        VALUES (?, ?, ?, ?, ?, 'Scheduled')");
    $insert->execute([$memberId, $trainerId, $date, $start, $end]);
    $db->commit();
    appointmentResponse(201, ['message' => 'Appointment booked.']);
} catch (PDOException $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log($error->getMessage());
    appointmentResponse(500, ['message' => 'Could not load or book appointments.']);
}
