<?php
return new PDO(
    'mysql:host=localhost;dbname=gym_db;charset=utf8mb4',
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''
);
