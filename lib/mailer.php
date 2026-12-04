<?php
require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

if (!function_exists('doems_send_mail')) {
    function doems_send_mail(string $toEmail, string $toName, string $subject, string $bodyHtml, string $bodyText = ''): array {
        $config = require __DIR__ . '/../config/mail.php';

        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $logIt = function () use ($logDir, $toEmail, $toName, $subject, $bodyText, $bodyHtml) {
            $entry = "[" . date('Y-m-d H:i:s') . "] To: {$toName} <{$toEmail}>\n"
                . "Subject: {$subject}\n"
                . ($bodyText !== '' ? $bodyText : strip_tags($bodyHtml))
                . "\n" . str_repeat('-', 60) . "\n";
            @file_put_contents($logDir . '/mail.log', $entry, FILE_APPEND);
        };

        if (empty($config['enabled'])) {
            $logIt();
            return ['sent' => false, 'dev_mode' => true, 'error' => null];
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $config['host'];
            $mail->Port = (int)$config['port'];
            $mail->SMTPAuth = true;
            $mail->Username = $config['username'];
            $mail->Password = $config['password'];
            $mail->SMTPSecure = $config['encryption'] === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->CharSet = 'UTF-8';

            $mail->setFrom($config['from_email'], $config['from_name']);
            $mail->addAddress($toEmail, $toName);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $bodyHtml;
            $mail->AltBody = $bodyText !== '' ? $bodyText : strip_tags($bodyHtml);

            $mail->send();
            return ['sent' => true, 'dev_mode' => false, 'error' => null];
        } catch (PHPMailerException $e) {
            $logIt();
            return ['sent' => false, 'dev_mode' => true, 'error' => $mail->ErrorInfo];
        } catch (Throwable $e) {
            $logIt();
            return ['sent' => false, 'dev_mode' => true, 'error' => $e->getMessage()];
        }
    }
}
