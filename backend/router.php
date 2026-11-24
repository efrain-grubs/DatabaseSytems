<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/backend/login.php') {
    require __DIR__ . '/login.php';
    return true;
}

if ($path === '/backend/register.php') {
    require __DIR__ . '/register.php';
    return true;
}

if ($path === '/backend/membership.php') {
    require __DIR__ . '/membership.php';
    return true;
}

if ($path === '/backend/appointments.php') {
    require __DIR__ . '/appointments.php';
    return true;
}

if ($path === '/backend/workouts.php') {
    require __DIR__ . '/workouts.php';
    return true;
}

if ($path === '/backend/payments.php') {
    require __DIR__ . '/payments.php';
    return true;
}

if ($path === '/backend/admin.php') {
    require __DIR__ . '/admin.php';
    return true;
}

$frontend = realpath(__DIR__ . '/../frontend');
$file = realpath($frontend . rawurldecode($path === '/' ? '/index.html' : $path));
if ($file && str_starts_with($file, $frontend . DIRECTORY_SEPARATOR) && is_file($file)) {
    return false;
}

http_response_code(404);
return true;
