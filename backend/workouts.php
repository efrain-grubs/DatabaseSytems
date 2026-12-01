<?php
session_start();
header('Content-Type: application/json');

function workoutResponse(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

$memberId = $_SESSION['member_id'] ?? null;
if (!$memberId) {
    workoutResponse(401, ['message' => 'Log in to view or create workout plans.']);
}

$token = $_SESSION['workout_token'] ??= bin2hex(random_bytes(32));
try {
    $db = require __DIR__ . '/db.php';
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $trainers = $db->query('SELECT TrainerId, FirstName, LastName FROM TRAINER ORDER BY LastName, FirstName, TrainerId');
        $plans = $db->prepare('SELECT WorkoutPlanId, PlanName, Description, Goal, CreatedDate, FirstName, LastName
            FROM WORKOUT_PLAN LEFT JOIN TRAINER USING (TrainerId)
            WHERE MemberId = ? ORDER BY CreatedDate DESC, WorkoutPlanId DESC');
        $plans->execute([$memberId]);
        workoutResponse(200, ['trainers' => $trainers->fetchAll(PDO::FETCH_ASSOC),
            'plans' => $plans->fetchAll(PDO::FETCH_ASSOC), 'token' => $token]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: GET, POST');
        workoutResponse(405, ['message' => 'Method unavailable.']);
    }
    if (!hash_equals($token, $_SERVER['HTTP_X_WORKOUT_TOKEN'] ?? '')) {
        workoutResponse(403, ['message' => 'Reload the page and try again.']);
    }

    if (($_POST['Action'] ?? '') === 'Delete') {
        $planId = filter_var($_POST['WorkoutPlanId'] ?? '', FILTER_VALIDATE_INT);
        if (!$planId) {
            workoutResponse(422, ['message' => 'Choose a workout plan to delete.']);
        }
        // MemberId in the WHERE clause stops members from deleting other members' plans.
        $delete = $db->prepare('DELETE FROM WORKOUT_PLAN WHERE WorkoutPlanId = ? AND MemberId = ?');
        $delete->execute([$planId, $memberId]);
        if (!$delete->rowCount()) {
            workoutResponse(404, ['message' => 'That workout plan was not found.']);
        }
        workoutResponse(200, ['message' => 'Workout plan deleted.']);
    }

    $fields = [];
    foreach (['PlanName' => 50, 'Description' => 100, 'Goal' => 100] as $name => $limit) {
        $value = $_POST[$name] ?? '';
        if (!is_string($value)) {
            workoutResponse(422, ['message' => 'Enter valid workout plan details.']);
        }
        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') > $limit || ($name === 'PlanName' && $value === '')) {
            workoutResponse(422, ['message' => 'Enter a plan name and check the field lengths.']);
        }
        $fields[$name] = $value === '' ? null : $value;
    }
    $trainer = $_POST['TrainerId'] ?? '';
    $trainerId = $trainer === '' ? null : filter_var($trainer, FILTER_VALIDATE_INT);
    if ($trainerId === false) {
        workoutResponse(422, ['message' => 'Choose an available trainer.']);
    }

    $insert = $db->prepare('INSERT INTO WORKOUT_PLAN (MemberId, TrainerId, PlanName, Description, Goal, CreatedDate)
        VALUES (?, ?, ?, ?, ?, CURRENT_DATE)');
    $insert->execute([$memberId, $trainerId, $fields['PlanName'], $fields['Description'], $fields['Goal']]);
    workoutResponse(201, ['message' => 'Workout plan created.']);
} catch (PDOException $error) {
    if (($error->errorInfo[1] ?? null) === 1452) {
        workoutResponse(422, ['message' => 'Choose an available trainer and check that your member account is active.']);
    }
    error_log($error->getMessage());
    workoutResponse(500, ['message' => 'Could not load or create workout plans.']);
}
