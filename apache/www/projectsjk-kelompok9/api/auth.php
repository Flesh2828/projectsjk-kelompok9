<?php
/**
 * API Autentikasi & RBAC (F01)
 * Mode demo 1-klik / switch_role telah dihapus. Seluruh login wajib menggunakan password_verify().
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($action === 'switch') {
    http_response_code(403);
    echo json_encode([
        'error' => 'Fitur ganti peran demo telah dinonaktifkan. Silakan login menggunakan username dan password.'
    ]);
    exit;
}

if ($action === 'login' || ($method === 'POST' && empty($action))) {
    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Metode request tidak diizinkan. Gunakan POST.']);
        exit;
    }

    $inputRaw = file_get_contents('php://input');
    $body = json_decode($inputRaw, true);
    if (!is_array($body)) {
        $body = $_POST;
    }

    $username = trim((string)($body['username'] ?? ''));
    $password = (string)($body['password'] ?? '');

    if ($username === '' || $password === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Username dan password wajib diisi.']);
        exit;
    }

    $user = login_user($username, $password);
    if (!$user) {
        http_response_code(401);
        echo json_encode(['error' => 'Username atau password salah, atau akun tidak aktif.']);
        exit;
    }

    echo json_encode([
        'message' => 'Login berhasil',
        'user' => $user,
        'redirect' => get_role_home_page((string)$user['role'])
    ]);
    exit;
}

if ($action === 'logout') {
    logout_user();
    echo json_encode(['message' => 'Logout berhasil']);
    exit;
}

// Default GET: info sesi aktif (tanpa auto-login demo)
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode([
        'authenticated' => false,
        'user' => null
    ]);
    exit;
}

echo json_encode([
    'authenticated' => true,
    'user' => current_user()
]);
