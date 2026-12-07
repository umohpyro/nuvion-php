<?php

// Router for `php -S` in StreamTransportTest: echoes the request, or answers 422 on /fail.
header('Content-Type: application/json');
header('X-Request-Id: req_echo');

if ($_SERVER['REQUEST_URI'] === '/fail') {
    http_response_code(422);
    echo json_encode(['type' => 'error_validation_error', 'message' => 'Validation failed']);
    return true;
}

http_response_code(201);
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'body' => file_get_contents('php://input'),
]);
return true;
