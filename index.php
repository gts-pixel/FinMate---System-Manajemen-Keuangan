<?php
require_once __DIR__ . '/includes/session.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: beranda.php');
    exit;
}

header('Location: pages/LoginPage.html');
exit;
