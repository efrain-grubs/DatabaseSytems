<?php
return new PDO(
    'mysql:host=localhost;dbname=gym_db;charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        // Use real server-side prepared statements: SQL and values are sent to MySQL separately.
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);
