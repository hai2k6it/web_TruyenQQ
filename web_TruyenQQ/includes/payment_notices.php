<?php
declare(strict_types=1);

function payment_notice_settings(): ?array
{
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $path = $documentRoot !== false ? dirname($documentRoot) . '/smartbook-mail.ini' : '';
    $file = $path !== '' && is_file($path) ? (@parse_ini_file($path, false, INI_SCANNER_RAW) ?: []) : [];
    $setting = static fn (string $name): string => trim((string) (getenv($name) ?: ($file[$name] ?? '')));
    $from = $setting('SMARTBOOK_PAYMENT_MAIL_FROM');
    $to = $setting('SMARTBOOK_PAYMENT_MAIL_TO');
    $appPassword = str_replace(' ', '', $setting('SMARTBOOK_PAYMENT_MAIL_APP_PASSWORD'));
    if (!function_exists('curl_init') || !filter_var($from, FILTER_VALIDATE_EMAIL)
        || !filter_var($to, FILTER_VALIDATE_EMAIL) || $appPassword === '') {
        return null;
    }

    $publicUrl = $setting('SMARTBOOK_PUBLIC_URL');
    $adminUrl = filter_var($publicUrl, FILTER_VALIDATE_URL) && str_starts_with($publicUrl, 'https://')
        ? rtrim($publicUrl, '/') . '/admin/orders.php' : '';
    return ['from' => $from, 'to' => $to, 'app_password' => $appPassword, 'admin_url' => $adminUrl];
}

function payment_notice_message(array $settings, int $orderId, int $amount): string
{
    $subject = 'SmartBook: Cần đối chiếu chuyển khoản đơn #' . $orderId;
    $body = "Khách báo đã chuyển khoản cho đơn #$orderId.\r\n"
        . 'Số tiền cần đối chiếu: ' . number_format($amount, 0, ',', '.') . " đ\r\n"
        . "Nội dung chuyển khoản: SmartBook $orderId\r\n\r\n"
        . "Kiểm tra giao dịch tiền vào trong ứng dụng ngân hàng trước khi bấm Xác nhận đã nhận tiền.\r\n"
        . ($settings['admin_url'] !== '' ? $settings['admin_url'] . '#order-' . $orderId . "\r\n" : "Mở SmartBook > Quản trị > Đơn hàng.\r\n");

    return implode("\r\n", [
        'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
        'From: SmartBook <' . $settings['from'] . '>',
        'To: <' . $settings['to'] . '>',
        'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n", 9),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        chunk_split(base64_encode($body), 76, "\r\n"),
    ]);
}

function send_payment_notice(array $settings, int $orderId, int $amount): bool
{
    $message = payment_notice_message($settings, $orderId, $amount);
    $offset = 0;
    $curl = curl_init('smtps://smtp.gmail.com:465');
    curl_setopt_array($curl, [
        CURLOPT_USERNAME => $settings['from'],
        CURLOPT_PASSWORD => $settings['app_password'],
        CURLOPT_MAIL_FROM => '<' . $settings['from'] . '>',
        CURLOPT_MAIL_RCPT => ['<' . $settings['to'] . '>'],
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_UPLOAD => true,
        CURLOPT_INFILESIZE => strlen($message),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_READFUNCTION => static function ($handle, $stream, int $length) use ($message, &$offset): string {
            $chunk = substr($message, $offset, $length);
            $offset += strlen($chunk);
            return $chunk;
        },
    ]);
    $result = curl_exec($curl);
    $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($result === false || $code !== 250) {
        error_log('SmartBook payment email failed for order #' . $orderId . ' (cURL ' . curl_errno($curl) . ', SMTP ' . $code . ').');
        return false;
    }
    return true;
}

function record_transfer_notice(PDO $pdo, int $orderId, int $userId, ?array $mailSettings): void
{
    $report = $pdo->prepare("UPDATE dbo.orders
        SET transfer_reported_at = COALESCE(transfer_reported_at, SYSUTCDATETIME())
        OUTPUT INSERTED.total_amount
        WHERE order_id = :order_id AND user_id = :user_id AND payment_method = 'bank_transfer'
            AND status IN ('pending', 'processing') AND bank_paid_at IS NULL");
    $report->execute([':order_id' => $orderId, ':user_id' => $userId]);
    $amount = $report->fetchColumn();
    $report->closeCursor();
    if ($amount === false) {
        throw new DomainException('Đơn hàng này không còn chờ xác nhận chuyển khoản.');
    }
    if ($mailSettings === null) {
        return;
    }

    $claim = $pdo->prepare("UPDATE dbo.orders SET transfer_email_attempt_at = SYSUTCDATETIME()
        WHERE order_id = :order_id AND transfer_email_sent_at IS NULL AND bank_paid_at IS NULL
            AND status IN ('pending', 'processing')
            AND (transfer_email_attempt_at IS NULL OR transfer_email_attempt_at <= DATEADD(SECOND, -60, SYSUTCDATETIME()))");
    $claim->execute([':order_id' => $orderId]);
    if ($claim->rowCount() !== 1 || !send_payment_notice($mailSettings, $orderId, (int) $amount)) {
        return;
    }

    $sent = $pdo->prepare('UPDATE dbo.orders SET transfer_email_sent_at = SYSUTCDATETIME() WHERE order_id = :order_id');
    $sent->execute([':order_id' => $orderId]);
}
