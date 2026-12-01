<?php
// Tells the frontend whether someone is logged in, so pages can show or hide the Logout button.
session_start();
header('Content-Type: application/json');
echo json_encode(['loggedIn' => isset($_SESSION['member_id'])]);
