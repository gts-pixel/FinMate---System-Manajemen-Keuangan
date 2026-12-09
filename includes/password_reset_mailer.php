<?php

use PHPMailer\PHPMailer\PHPMailer;

function sendPasswordResetEmail(string $recipient, string $resetUrl): void
{
    $config = require __DIR__ . '/../config/mail.php';
    $autoloadPath = __DIR__ . '/../vendor/autoload.php';

    if (!is_file($autoloadPath)) {
        throw new RuntimeException('Composer dependencies are missing. Run composer install.');
    }
    if (
        $config['host'] === '' ||
        $config['username'] === '' ||
        $config['password'] === '' ||
        $config['from_address'] === '' ||
        !filter_var($config['from_address'], FILTER_VALIDATE_EMAIL) ||
        !ctype_digit($config['port']) ||
        (int) $config['port'] < 1 ||
        (int) $config['port'] > 65535
    ) {
        throw new RuntimeException('Gmail SMTP configuration is incomplete or invalid.');
    }

    require_once $autoloadPath;

    $mailer = new PHPMailer(true);
    $mailer->isSMTP();
    $mailer->Host = $config['host'];
    $mailer->SMTPAuth = true;
    $mailer->Username = $config['username'];
    $mailer->Password = $config['password'];
    $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mailer->Port = (int) $config['port'];
    $mailer->CharSet = PHPMailer::CHARSET_UTF8;
    $mailer->setFrom($config['from_address'], $config['from_name']);
    $mailer->addAddress($recipient);
    $mailer->isHTML(true);
    $mailer->Subject = 'Atur ulang password FinMate';
    $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mailer->Body = '<p>Kami menerima permintaan untuk mengatur ulang password akun FinMate Anda.</p>'
        . '<p><a href="' . $safeUrl . '">Atur ulang password</a></p>'
        . '<p>Tautan berlaku selama satu jam dan hanya dapat digunakan sekali. '
        . 'Jika Anda tidak meminta pengaturan ulang, abaikan email ini.</p>';
    $mailer->AltBody = "Atur ulang password FinMate:\r\n{$resetUrl}\r\n\r\n"
        . "Tautan berlaku selama satu jam dan hanya dapat digunakan sekali. "
        . "Jika Anda tidak meminta pengaturan ulang, abaikan email ini.";
    $mailer->send();
}
