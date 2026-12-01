<?php
// Router for PHP's built-in server:
//   php -S localhost:8000 backend/router.php
// API requests go to the matching backend script; everything else is served from frontend/.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$endpoints = ['login', 'logout', 'session', 'register', 'membership', 'appointments', 'workouts', 'payments', 'admin'];
foreach ($endpoints as $endpoint) {
    if ($path === "/backend/$endpoint.php") {
        require __DIR__ . "/$endpoint.php";
        return true;
    }
}

$frontend = realpath(__DIR__ . '/../frontend');
$file = realpath($frontend . rawurldecode($path === '/' ? '/index.html' : $path));
$types = ['html' => 'text/html; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8'];
$extension = strtolower(pathinfo((string) $file, PATHINFO_EXTENSION));
if ($file && str_starts_with($file, $frontend . DIRECTORY_SEPARATOR) && is_file($file) && isset($types[$extension])) {
    // Serve the file directly so the app works no matter which folder the server is started from.
    header('Content-Type: ' . $types[$extension]);
    readfile($file);
    return true;
}

http_response_code(404);
echo 'Not found';
return true;
