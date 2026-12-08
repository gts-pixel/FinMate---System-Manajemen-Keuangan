<?php

require_once __DIR__ . '/session.php';

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="_csrf_token" value="' .
        htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrfRequestIsValid(): bool
{
    $submittedToken = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    return is_string($submittedToken)
        && $submittedToken !== ''
        && hash_equals(csrfToken(), $submittedToken);
}

function requireValidCsrfRequest(bool $jsonResponse = false): void
{
    if (csrfRequestIsValid()) {
        return;
    }

    http_response_code(403);
    if ($jsonResponse) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.']);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>Permintaan ditolak</title>' .
            '<p>Formulir kedaluwarsa atau tidak valid. Kembali ke halaman sebelumnya dan muat ulang sebelum mencoba lagi.</p></html>';
    }
    exit;
}
