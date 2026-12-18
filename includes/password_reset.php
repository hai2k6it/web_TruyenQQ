<?php
declare(strict_types=1);

function resetMailSettings(): ?array
{
    $from = trim((string) getenv('SMARTBOOK_RESET_EMAIL_FROM'));
    $publicUrl = rtrim(trim((string) getenv('SMARTBOOK_PUBLIC_URL')), '/');
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)
        || !filter_var($publicUrl, FILTER_VALIDATE_URL) || parse_url($publicUrl, PHP_URL_SCHEME) !== 'https'
        || !function_exists('curl_init')) {
        return null;
    }

    $provider = strtolower(trim((string) getenv('SMARTBOOK_RESET_EMAIL_PROVIDER'))) ?: 'resend';
    $settings = ['provider' => $provider, 'from' => $from, 'url' => $publicUrl];
    if ($provider === 'gmail') {
        $oauth = [
            'client_id' => trim((string) getenv('GMAIL_CLIENT_ID')),
            'client_secret' => trim((string) getenv('GMAIL_CLIENT_SECRET')),
            'refresh_token' => trim((string) getenv('GMAIL_REFRESH_TOKEN')),
        ];
        return in_array('', $oauth, true) ? null : $settings + $oauth;
    }
    $apiKey = trim((string) getenv('RESEND_API_KEY'));
    return $provider === 'resend' && $apiKey !== '' ? $settings + ['key' => $apiKey] : null;
}

function resetAccountFingerprint(string $email, string $passwordHash): string
{
    return hash('sha256', strtolower($email) . "\0" . $passwordHash);
}

function resetWithinRateLimit(PDO $pdo, string $client): bool
{
    $statement = $pdo->prepare("INSERT INTO password_reset_limits AS limits (client_hash, window_started_at, requests)
        VALUES (:client, CURRENT_TIMESTAMP, 1)
        ON CONFLICT (client_hash) DO UPDATE
        SET window_started_at = CASE WHEN limits.window_started_at < CURRENT_TIMESTAMP - INTERVAL '15 minutes'
            THEN CURRENT_TIMESTAMP ELSE limits.window_started_at END,
            requests = CASE WHEN limits.window_started_at < CURRENT_TIMESTAMP - INTERVAL '15 minutes'
            THEN 1 ELSE limits.requests + 1 END
        WHERE limits.window_started_at < CURRENT_TIMESTAMP - INTERVAL '15 minutes' OR limits.requests < 20
        RETURNING requests");
    $statement->execute([':client' => hash('sha256', $client)]);
    return $statement->fetchColumn() !== false;
}

function resetMailPost(string $url, string $body, array $headers, string $stage): ?array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 8,
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $result = is_string($response) ? json_decode($response, true) : null;
    if ($status < 200 || $status >= 300 || !is_array($result)) {
        error_log("SmartBook password reset: $stage failed (HTTP $status).");
        return null;
    }
    return $result;
}

function resetSendViaGmail(array $mail, string $recipient, string $subject, string $message): bool
{
    $oauth = resetMailPost(
        'https://oauth2.googleapis.com/token',
        http_build_query([
            'grant_type' => 'refresh_token',
            'client_id' => $mail['client_id'],
            'client_secret' => $mail['client_secret'],
            'refresh_token' => $mail['refresh_token'],
        ]),
        ['Content-Type: application/x-www-form-urlencoded'],
        'Gmail authorization'
    );
    $accessToken = $oauth['access_token'] ?? null;
    if (!is_string($accessToken) || $accessToken === '' || preg_match('/[\r\n]/', $accessToken)) {
        return false;
    }

    $mime = implode("\r\n", [
        'Date: ' . gmdate('D, d M Y H:i:s O'),
        'From: SmartBook <' . $mail['from'] . '>',
        'To: <' . $recipient . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        chunk_split(base64_encode($message), 76, "\r\n"),
    ]);
    $sent = resetMailPost(
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
        json_encode(['raw' => rtrim(strtr(base64_encode($mime), '+/', '-_'), '=')], JSON_THROW_ON_ERROR),
        ['Authorization: Bearer ' . $accessToken, 'Content-Type: application/json'],
        'Gmail delivery'
    );
    return is_string($sent['id'] ?? null) && $sent['id'] !== '';
}

function resetSendLink(array $mail, string $recipient, string $token): bool
{
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $link = $mail['url'] . '/reset-password.php#' . $token;
    $subject = 'Đặt lại mật khẩu SmartBook';
    $message = "Bạn vừa yêu cầu đặt lại mật khẩu SmartBook. Mở liên kết sau trong 20 phút:\n$link\n\nNếu bạn không yêu cầu, hãy bỏ qua email này.";
    if ($mail['provider'] === 'gmail') {
        return resetSendViaGmail($mail, $recipient, $subject, $message);
    }
    $sent = resetMailPost(
        'https://api.resend.com/emails',
        json_encode([
            'from' => 'SmartBook <' . $mail['from'] . '>',
            'to' => [$recipient],
            'subject' => $subject,
            'text' => $message,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ['Authorization: Bearer ' . $mail['key'], 'Content-Type: application/json'],
        'Resend delivery'
    );
    return is_string($sent['id'] ?? null) && $sent['id'] !== '';
}

function requestPasswordReset(PDO $pdo, array $mail, string $email, string $client): void
{
    if (!resetWithinRateLimit($pdo, $client)) {
        return;
    }
    if (random_int(1, 50) === 1) {
        $pdo->exec("DELETE FROM password_reset_limits WHERE window_started_at < CURRENT_TIMESTAMP - INTERVAL '1 day'");
        $pdo->exec('DELETE FROM password_reset_tokens WHERE expires_at < CURRENT_TIMESTAMP');
    }

    $lookup = $pdo->prepare('SELECT user_id, email, "password" FROM users WHERE LOWER(email) = :email AND is_active');
    $lookup->execute([':email' => $email]);
    $user = $lookup->fetch();
    if (!$user) {
        return;
    }
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $issued = $pdo->prepare("INSERT INTO password_reset_tokens AS existing_token (user_id, token_hash, account_fingerprint, requested_at, expires_at)
        VALUES (:user, :token, :fingerprint, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP + INTERVAL '20 minutes')
        ON CONFLICT (user_id) DO UPDATE SET token_hash = EXCLUDED.token_hash,
            account_fingerprint = EXCLUDED.account_fingerprint, requested_at = EXCLUDED.requested_at, expires_at = EXCLUDED.expires_at
        WHERE existing_token.requested_at < CURRENT_TIMESTAMP - INTERVAL '2 minutes'
        RETURNING user_id");
    $issued->execute([
        ':user' => $user['user_id'],
        ':token' => $hash,
        ':fingerprint' => resetAccountFingerprint($user['email'], $user['password']),
    ]);
    if ($issued->fetchColumn() === false) {
        return;
    }
    $issued->closeCursor();
    if (!resetSendLink($mail, $user['email'], $token)) {
        $remove = $pdo->prepare('DELETE FROM password_reset_tokens WHERE token_hash = :token');
        $remove->execute([':token' => $hash]);
    }
}

function completePasswordReset(PDO $pdo, string $token, string $newPassword): bool
{
    $pdo->beginTransaction();
    try {
        $lookup = $pdo->prepare('SELECT r.user_id, r.account_fingerprint, u.email, u."password"
            FROM password_reset_tokens r JOIN users u ON u.user_id = r.user_id
            WHERE r.token_hash = :token AND r.expires_at > CURRENT_TIMESTAMP AND u.is_active FOR UPDATE OF r, u');
        $hash = hash('sha256', $token);
        $lookup->execute([':token' => $hash]);
        $user = $lookup->fetch();
        if (!$user || !hash_equals($user['account_fingerprint'], resetAccountFingerprint($user['email'], $user['password']))) {
            $pdo->rollBack();
            return false;
        }
        $update = $pdo->prepare('UPDATE users SET "password" = :password WHERE user_id = :id');
        $update->execute([':password' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => $user['user_id']]);
        $remove = $pdo->prepare('DELETE FROM password_reset_tokens WHERE token_hash = :token');
        $remove->execute([':token' => $hash]);
        $pdo->commit();
        return true;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
