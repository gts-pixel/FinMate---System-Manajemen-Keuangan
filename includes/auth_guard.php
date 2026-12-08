<?php

require_once __DIR__ . '/csrf.php';

if (empty($_SESSION['user_id'])) {
    header('Location: pages/LoginPage.html');
    exit;
}
