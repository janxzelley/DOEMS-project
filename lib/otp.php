<?php
require_once __DIR__ . '/mailer.php';

if (!function_exists('doems_generate_otp')) {
    function doems_generate_otp(): string {
        return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('doems_otp_table_for')) {
    function doems_otp_table_for(string $type): string {
        return $type === 'admin' ? 'admins' : 'voters';
    }
}

if (!function_exists('doems_issue_otp')) {
    function doems_issue_otp(PDO $pdo, string $type, int $id, string $email, string $name, string $purpose = 'login'): array {
        $table = doems_otp_table_for($type);
        $code = doems_generate_otp();
        $expires = date('Y-m-d H:i:s', time() + 5 * 60);

        $stmt = $pdo->prepare("UPDATE {$table} SET otp_code = :code, otp_expires_at = :exp, otp_attempts = 0 WHERE id = :id");
        $stmt->execute(['code' => $code, 'exp' => $expires, 'id' => $id]);

        $firstName = htmlspecialchars(explode(' ', trim($name))[0] ?: $name);
        $isActivation = $purpose === 'activate';
        $isReset = $purpose === 'reset';
        $subject = $isActivation ? "Your DOEMS verification code: {$code}" : ($isReset ? "Your DOEMS password reset code: {$code}" : "Your DOEMS login code: {$code}");
        $purposeLine = $isActivation ? 'verify your Gmail and activate your DOEMS voter account' : ($isReset ? 'reset your DOEMS password' : 'finish logging in to DOEMS');
        $bodyHtml = <<<HTML
            <div style="font-family:Arial,sans-serif;max-width:420px;margin:0 auto;padding:24px;color:#1a2b47">
                <h2 style="color:#0B315B;margin:0 0 12px">Hi {$firstName},</h2>
                <p style="margin:0 0 20px">Use this code to {$purposeLine}. It expires in 5 minutes.</p>
                <div style="font-size:32px;font-weight:800;letter-spacing:6px;background:#eef2f9;color:#0B315B;padding:16px 20px;border-radius:10px;text-align:center;margin:0 0 20px">{$code}</div>
                <p style="margin:0;font-size:13px;color:#7c8698">If this wasn't you, you can safely ignore this email — nothing will change.</p>
            </div>
        HTML;
        $bodyText = "Hi {$firstName},\n\nYour DOEMS code is: {$code}\nUse it to {$purposeLine}. It expires in 5 minutes.\n\nIf this wasn't you, you can ignore this email.";

        $result = doems_send_mail($email, $name, $subject, $bodyHtml, $bodyText);
        $result['code'] = $code;
        return $result;
    }
}

if (!function_exists('doems_verify_otp')) {
    function doems_verify_otp(PDO $pdo, string $type, int $id, string $submittedCode): string {
        $table = doems_otp_table_for($type);
        $stmt = $pdo->prepare("SELECT otp_code, otp_expires_at, otp_attempts FROM {$table} WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        if (!$row || !$row['otp_code']) {
            return 'expired';
        }
        if ((int)$row['otp_attempts'] >= 5) {
            return 'too_many';
        }
        if (strtotime($row['otp_expires_at']) < time()) {
            return 'expired';
        }

        if (!hash_equals((string)$row['otp_code'], $submittedCode)) {
            $pdo->prepare("UPDATE {$table} SET otp_attempts = otp_attempts + 1 WHERE id = :id")->execute(['id' => $id]);
            return 'wrong';
        }

        $pdo->prepare("UPDATE {$table} SET otp_code = NULL, otp_expires_at = NULL, otp_attempts = 0 WHERE id = :id")->execute(['id' => $id]);
        return 'ok';
    }
}

if (!function_exists('doems_mask_email')) {
    function doems_mask_email(string $email): string {
        if (!str_contains($email, '@')) return $email;
        [$local, $domain] = explode('@', $email, 2);
        $visible = min(2, strlen($local));
        return substr($local, 0, $visible) . str_repeat('*', max(1, strlen($local) - $visible)) . '@' . $domain;
    }
}
