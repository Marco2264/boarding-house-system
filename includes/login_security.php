<?php
require_once __DIR__.'/security.php';

function authenticateLogin(PDO $pdo, string $username, string $password): array {
    $validUsername = preg_match('/^[A-Za-z0-9_.-]{3,50}$/D', $username) === 1;
    $usernameKey = $validUsername ? strtolower($username) : '';
    $validPassword = $password !== '' && strlen($password) <= 72 && !str_contains($password, "\0");
    $keys = ['ip'=>securityIp()];
    if ($validUsername) $keys['username'] = $usernameKey;

    $pdo->beginTransaction();
    try {
        $state = [];
        $ensure = $pdo->prepare('INSERT INTO login_limits (scope, scope_key) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE scope_key=scope_key');
        $read = $pdo->prepare('SELECT failures, reset_after, last_failure, locked_until FROM login_limits
            WHERE scope=? AND scope_key=? FOR UPDATE');
        // Always lock IP first, then username, so parallel sessions share the same counters.
        foreach ($keys as $scope=>$key) {
            $ensure->execute([$scope,$key]);
            $read->execute([$scope,$key]);
            $state[$scope] = $read->fetch();
        }
        $now = time();
        $retry = max(0, max(array_column($state, 'locked_until')) - $now);
        if ($retry > 0) {
            $pdo->commit();
            return ['user'=>null, 'retry'=>$retry, 'attempts'=>5];
        }

        $query = $pdo->prepare('SELECT id, name, username, role, status, password FROM users WHERE username=? LIMIT 1');
        $query->execute([$validUsername ? $username : '']);
        $user = $validUsername ? $query->fetch() : false;
        $hash = $user['password'] ?? '';
        $hashInfo = password_get_info($hash);
        $supported = $hashInfo['algoName'] !== 'unknown';
        $verified = password_verify($validPassword ? $password : 'invalid', $supported ? $hash : LOGIN_DUMMY_HASH);
        if ($hashInfo['algoName'] === 'bcrypt' && ($hashInfo['options']['cost'] ?? 0) < PASSWORD_COST) {
            password_verify('invalid', LOGIN_DUMMY_HASH);
        }
        $success = $validUsername && $validPassword && $supported && $verified && $user['status'] === 'active';
        if ($success && password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost'=>PASSWORD_COST])) {
            // Conditional update avoids overwriting a password changed concurrently.
            $update = $pdo->prepare('UPDATE users SET password=? WHERE id=? AND password=? AND status=?');
            $update->execute([appPasswordHash($password), $user['id'], $hash, 'active']);
            $success = $update->rowCount() === 1;
        }

        $record = $pdo->prepare('INSERT INTO login_attempts (username, ip_address, user_agent, success) VALUES (?,?,?,?)');
        $record->execute([$usernameKey, $keys['ip'], securityUserAgent(), (int)$success]);
        $attemptId = $pdo->lastInsertId();
        $attempts = 0;
        if ($success) {
            $reset = $pdo->prepare('UPDATE login_limits SET failures=0, last_failure=0, locked_until=0, reset_after=?
                WHERE scope=? AND scope_key=?');
            foreach ($keys as $scope=>$key) $reset->execute([$attemptId,$scope,$key]);
        } else {
            $update = $pdo->prepare('UPDATE login_limits SET failures=?, last_failure=?, locked_until=? WHERE scope=? AND scope_key=?');
            foreach ($keys as $scope=>$key) {
                $counter = $state[$scope];
                $failures = $now - (int)$counter['last_failure'] >= 86400 ? 1 : (int)$counter['failures'] + 1;
                $recentQuery = $scope === 'ip'
                    ? 'SELECT COUNT(*) FROM login_attempts WHERE ip_address=? AND success=0 AND attempted_at >= FROM_UNIXTIME(?) AND id>?'
                    : 'SELECT COUNT(*) FROM login_attempts WHERE username=? AND success=0 AND attempted_at >= FROM_UNIXTIME(?) AND id>?';
                $recent = $pdo->prepare($recentQuery);
                $recent->execute([$key,$now-900,$counter['reset_after']]);
                $recentFailures = (int)$recent->fetchColumn();
                $attempts = max($attempts, $recentFailures);
                $duration = match (true) {
                    $failures >= 15 => 86400,
                    $failures >= 10 => 3600,
                    $recentFailures >= 5 => 900,
                    default => 0,
                };
                $retry = max($retry, $duration);
                $update->execute([$failures,$now,$duration ? $now+$duration : 0,$scope,$key]);
            }
        }
        $pdo->commit();
        if ($retry) securityEvent('login_lockout', ['username'=>$usernameKey, 'retry_seconds'=>$retry]);
        return ['user'=>$success ? $user : null, 'retry'=>$retry, 'attempts'=>$retry ? 5 : min(5, $attempts)];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
