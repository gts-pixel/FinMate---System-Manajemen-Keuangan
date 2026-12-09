<?php
require_once __DIR__ . '/../includes/session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan.']);
    exit;
}

$left = random_int(2, 12);
$right = random_int(1, 9);
$operation = random_int(0, 1) === 0 ? '+' : '-';

if ($operation === '-' && $right > $left) {
    [$left, $right] = [$right, $left];
}

$answer = $operation === '+' ? $left + $right : $left - $right;
$_SESSION['login_captcha_answer'] = (string) $answer;
$_SESSION['login_captcha_expires'] = time() + 300;

echo json_encode([
    'success' => true,
    'question' => "Berapa {$left} {$operation} {$right}?",
]);
