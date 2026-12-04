<?php

if (!function_exists('doems_normalize_name')) {
    function doems_normalize_name(string $name): string {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    }
}

if (!function_exists('doems_normalize_email')) {
    function doems_normalize_email(string $email): string {
        return strtolower(trim($email));
    }
}

if (!function_exists('doems_client_ip')) {
    function doems_client_ip(): string {
        return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }
}

if (!function_exists('doems_activation_blocked')) {
    function doems_activation_blocked(PDO $pdo): bool {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM activation_attempts WHERE ip = :ip AND attempted_at > (NOW() - INTERVAL 15 MINUTE)");
            $stmt->execute(['ip' => doems_client_ip()]);
            return (int)$stmt->fetchColumn() >= 10;
        } catch (PDOException $e) {
            return false;
        }
    }
}

if (!function_exists('doems_record_failed_activation')) {
    function doems_record_failed_activation(PDO $pdo): void {
        try {
            $pdo->prepare("INSERT INTO activation_attempts (ip) VALUES (:ip)")->execute(['ip' => doems_client_ip()]);
            $pdo->exec("DELETE FROM activation_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");
        } catch (PDOException $e) {
        }
    }
}

if (!function_exists('doems_find_roster_match')) {
    function doems_find_roster_match(PDO $pdo, string $studentId, string $name, string $email): ?array {
        $studentId = trim($studentId);
        $email = doems_normalize_email($email);
        if ($studentId === '' || trim($name) === '' || $email === '') {
            return null;
        }

        $stmt = $pdo->prepare("SELECT id, student_id, name, email FROM eligible_students WHERE student_id = :sid LIMIT 1");
        $stmt->execute(['sid' => $studentId]);
        $row = $stmt->fetch();
        if (!$row || empty($row['email'])) {
            return null;
        }

        $nameOk  = hash_equals(doems_normalize_name((string)$row['name']), doems_normalize_name($name));
        $emailOk = hash_equals(doems_normalize_email((string)$row['email']), $email);
        return ($nameOk && $emailOk) ? $row : null;
    }
}

if (!function_exists('doems_ensure_voter_account')) {
    function doems_ensure_voter_account(PDO $pdo, array $roster): array {
        $stmt = $pdo->prepare("SELECT id, student_id, name, email, password FROM voters WHERE student_id = :sid LIMIT 1");
        $stmt->execute(['sid' => $roster['student_id']]);
        $voter = $stmt->fetch();

        if (!$voter) {
            $pdo->prepare("INSERT INTO voters (student_id, name, email, password) VALUES (:sid, :name, :email, NULL)")
                ->execute(['sid' => $roster['student_id'], 'name' => $roster['name'], 'email' => $roster['email']]);
            $stmt->execute(['sid' => $roster['student_id']]);
            return $stmt->fetch();
        }

        if (doems_normalize_email((string)$voter['email']) !== doems_normalize_email((string)$roster['email'])) {
            $pdo->prepare("UPDATE voters SET email = :email WHERE id = :id")
                ->execute(['email' => $roster['email'], 'id' => $voter['id']]);
            $voter['email'] = $roster['email'];
        }
        return $voter;
    }
}

if (!function_exists('doems_password_error')) {
    function doems_password_error(string $password): ?string {
        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Password must include at least one letter and one number.';
        }
        return null;
    }
}
