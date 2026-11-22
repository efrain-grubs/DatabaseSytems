<?php
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['message' => 'Submit the registration form.']);
    exit;
}

function field(string $name): string {
    $value = $_POST[$name] ?? '';
    return is_string($value) ? trim($value) : '';
}

$firstName = field('FirstName');
$lastName = field('LastName');
$email = field('Email');
$phone = field('Phone');
$birthDate = field('DateOfBirth');
$address = field('Address');
$password = $_POST['Password'] ?? '';
$date = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $birthDate)
    ? DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate)
    : false;

if ($firstName === '' || strlen($firstName) > 50 ||
    $lastName === '' || strlen($lastName) > 50 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100 ||
    strlen($phone) > 20 || strlen($address) > 100 ||
    ($birthDate !== '' && (!$date || $date->format('Y-m-d') !== $birthDate)) ||
    !is_string($password) || strlen($password) < 8 || strlen($password) > 72 ||
    str_contains($password, "\0")) {
    http_response_code(422);
    echo json_encode(['message' => 'Check the form fields and password length.']);
    exit;
}

try {
    $db = require __DIR__ . '/db.php';
    $query = $db->prepare(
        'INSERT INTO MEMBER (FirstName, LastName, Email, Phone, DateOfBirth, Address, Password, JoinDate)
         VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_DATE)'
    );
    $query->execute([
        $firstName, $lastName, $email, $phone === '' ? null : $phone,
        $birthDate === '' ? null : $birthDate, $address === '' ? null : $address,
        password_hash($password, PASSWORD_BCRYPT)
    ]);
    http_response_code(201);
    echo json_encode(['message' => 'Registration successful. You can now log in.']);
} catch (PDOException $error) {
    if (($error->errorInfo[1] ?? null) === 1062) {
        http_response_code(409);
        echo json_encode(['message' => 'That email is already registered.']);
        exit;
    }

    http_response_code(500);
    echo json_encode(['message' => 'Could not complete registration.']);
}
