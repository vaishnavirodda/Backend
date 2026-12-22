<?php
// api/auth/register.php
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

$username = trim($input['username'] ?? '');
$email    = strtolower(trim($input['email'] ?? ''));
$password = $input['password'] ?? '';

// Validation
if (empty($username) || empty($email) || empty($password)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'All fields are required']);
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid email address']);
    exit;
}
if (strlen($password) < 6) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Password must be at least 6 characters']);
    exit;
}

$db = Database::getConnection();

// Check duplicate email / username
$stmt = $db->prepare('SELECT user_id FROM users WHERE email = ? OR username = ?');
$stmt->execute([$email, $username]);
if ($stmt->fetch()) {
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'Email or username already in use']);
    exit;
}

$passwordHash = password_hash($password, PASSWORD_BCRYPT);
$authToken    = bin2hex(random_bytes(32));

$stmt = $db->prepare(
    'INSERT INTO users (username, email, password_hash, auth_token, last_login) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)'
);
$stmt->execute([$username, $email, $passwordHash, $authToken]);
$userId = $db->lastInsertId();

echo json_encode([
    'success' => true,
    'data' => [
        'user_id'    => (int)$userId,
        'username'   => $username,
        'email'      => $email,
        'auth_token' => $authToken,
    ]
]);
