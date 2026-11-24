<?php
session_start();
header('Content-Type: application/json');

function membershipResponse(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

$memberId = $_SESSION['member_id'] ?? null;
if (!$memberId) {
    membershipResponse(401, ['message' => 'Log in to manage your membership.']);
}

$token = $_SESSION['membership_token'] ??= bin2hex(random_bytes(32));
$method = $_SERVER['REQUEST_METHOD'];
try {
    $db = require __DIR__ . '/db.php';
    if ($method === 'GET') {
        $plans = $db->query('SELECT PlanId, PlanName, MonthlyPrice, DurationMonths
            FROM MEMBERSHIP_PLAN ORDER BY MonthlyPrice, PlanId')->fetchAll(PDO::FETCH_ASSOC);
        $query = $db->prepare('SELECT MembershipId, MemberId, PlanName, StartDate, EndDate, AutoRenew,
                CASE WHEN Status = "Active" AND EndDate < CURRENT_DATE THEN "Expired" ELSE Status END AS Status
            FROM MEMBERSHIP JOIN MEMBERSHIP_PLAN USING (PlanId)
            WHERE MemberId = ? ORDER BY MembershipId DESC');
        $query->execute([$memberId]);
        membershipResponse(200, ['plans' => $plans, 'memberships' => $query->fetchAll(PDO::FETCH_ASSOC), 'token' => $token]);
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        membershipResponse(405, ['message' => 'Method unavailable.']);
    }
    if (!hash_equals($token, $_SERVER['HTTP_X_MEMBERSHIP_TOKEN'] ?? '')) {
        membershipResponse(403, ['message' => 'Reload the page and try again.']);
    }

    $action = $_POST['Action'] ?? '';
    if (!in_array($action, ['Subscribe', 'Upgrade', 'Renew', 'Cancel'], true)) {
        membershipResponse(422, ['message' => 'Select a membership action.']);
    }
    $autoRenew = isset($_POST['AutoRenew']) ? 1 : 0;
    $db->beginTransaction();
    // Serialize membership changes for this member, including the first subscription.
    $lock = $db->prepare('SELECT MemberId FROM MEMBER WHERE MemberId = ? FOR UPDATE');
    $lock->execute([$memberId]);
    if (!$lock->fetchColumn()) {
        $db->rollBack();
        membershipResponse(401, ['message' => 'Log in again to manage your membership.']);
    }

    $current = $db->prepare('SELECT MembershipId, MonthlyPrice, DurationMonths, EndDate >= CURRENT_DATE AS IsCurrent
        FROM MEMBERSHIP JOIN MEMBERSHIP_PLAN USING (PlanId)
        WHERE MemberId = ? AND Status = "Active"
        ORDER BY IsCurrent DESC, EndDate DESC, MembershipId DESC LIMIT 1');
    $current->execute([$memberId]);
    $membership = $current->fetch(PDO::FETCH_ASSOC);

    if ($action === 'Subscribe' || $action === 'Upgrade') {
        $planQuery = $db->prepare('SELECT PlanId, MonthlyPrice, DurationMonths FROM MEMBERSHIP_PLAN WHERE PlanId = ?');
        $planQuery->execute([filter_var($_POST['PlanId'] ?? '', FILTER_VALIDATE_INT) ?: 0]);
        $plan = $planQuery->fetch(PDO::FETCH_ASSOC);
        if (!$plan || $plan['DurationMonths'] < 1) {
            $db->rollBack();
            membershipResponse(422, ['message' => 'Select an available plan.']);
        }
    }

    $isCurrent = $membership && $membership['IsCurrent'];
    $error = match ($action) {
        'Subscribe' => $isCurrent ? 'You already have an active membership.' : null,
        'Upgrade' => !$isCurrent || $plan['MonthlyPrice'] <= $membership['MonthlyPrice']
            ? 'Choose a higher-priced plan while your membership is active.' : null,
        'Renew' => !$membership ? 'Subscribe before renewing.' : null,
        'Cancel' => !$isCurrent ? 'You have no active membership to cancel.' : null,
    };
    if ($error) {
        $db->rollBack();
        membershipResponse(409, ['message' => $error]);
    }

    switch ($action) {
        case 'Subscribe':
            $query = $db->prepare('INSERT INTO MEMBERSHIP (MemberId, PlanId, StartDate, EndDate, Status, AutoRenew)
                VALUES (?, ?, CURRENT_DATE, TIMESTAMPADD(MONTH, ?, CURRENT_DATE), "Active", ?)');
            $query->execute([$memberId, $plan['PlanId'], $plan['DurationMonths'], $autoRenew]);
            $message = 'Subscribed.';
            break;
        case 'Upgrade':
            $query = $db->prepare('UPDATE MEMBERSHIP SET PlanId = ?, AutoRenew = ? WHERE MembershipId = ?');
            $query->execute([$plan['PlanId'], $autoRenew, $membership['MembershipId']]);
            $message = 'Membership upgraded.';
            break;
        case 'Renew':
            $query = $db->prepare('UPDATE MEMBERSHIP
                SET EndDate = TIMESTAMPADD(MONTH, ?, GREATEST(CURRENT_DATE, COALESCE(EndDate, CURRENT_DATE))), AutoRenew = ?
                WHERE MembershipId = ?');
            $query->execute([$membership['DurationMonths'], $autoRenew, $membership['MembershipId']]);
            $message = 'Membership renewed.';
            break;
        case 'Cancel':
            $query = $db->prepare('UPDATE MEMBERSHIP SET Status = "Cancelled", AutoRenew = 0 WHERE MembershipId = ?');
            $query->execute([$membership['MembershipId']]);
            $message = 'Membership cancelled.';
            break;
    }
    $db->commit();
    membershipResponse(200, ['message' => $message]);
} catch (PDOException $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log($error->getMessage());
    membershipResponse(500, ['message' => 'Could not update or load your membership.']);
}
