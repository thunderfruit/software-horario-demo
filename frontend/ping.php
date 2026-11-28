<?php
// Keeps the session alive (called by the "Seguir conectado" button); sending the request touches the session cookie.
require_once __DIR__ . '/layout.php';
header('Content-Type: application/json');
echo json_encode(['ok' => currentUser() !== null]);
