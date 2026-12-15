<?php
declare(strict_types=1);

define('SMARTBOOK_BIDV_ACCOUNT', trim((string) getenv('SMARTBOOK_BANK_ACCOUNT')));
define('SMARTBOOK_BIDV_ACCOUNT_NAME', trim((string) getenv('SMARTBOOK_BANK_NAME')));

function sepay_checkout_account(): ?string
{
    $account = strtoupper(trim((string) getenv('SMARTBOOK_SEPAY_VA')));
    $secret = (string) getenv('SEPAY_WEBHOOK_SECRET');
    return strlen($secret) >= 32 && preg_match('/^96247[A-Z0-9]{1,14}$/D', $account) === 1 ? $account : null;
}

function sepay_valid_signature(string $body, string $timestamp, string $signature, string $secret, int $now): bool
{
    return preg_match('/^[1-9][0-9]{0,10}$/D', $timestamp) === 1
        && abs($now - (int) $timestamp) <= 300
        && hash_equals('sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret), $signature);
}

function sepay_reconcile(PDO $pdo, array $event): string
{
    $account = $event['subAccount'] ?? null;
    $content = $event['content'] ?? null;
    $amount = $event['transferAmount'] ?? null;
    $transactionId = $event['id'] ?? null;

    if (($event['transferType'] ?? null) !== 'in' || ($event['gateway'] ?? null) !== 'BIDV'
        || ($event['accountNumber'] ?? null) !== SMARTBOOK_BIDV_ACCOUNT
        || !is_string($account) || preg_match('/^96247[A-Z0-9]{1,14}$/D', $account) !== 1
        || !is_int($amount) || $amount < 1 || !is_int($transactionId) || $transactionId < 1
        || !is_string($content) || preg_match_all('/\bSMARTBOOK[ \t]*([1-9][0-9]{0,9})\b/i', $content, $codes) !== 1
        || (int) $codes[1][0] > 2147483647) {
        return 'ignored';
    }

    try {
        $pdo->beginTransaction();
        $duplicate = $pdo->prepare('SELECT order_id FROM orders WHERE sepay_transaction_id = :transaction_id LIMIT 1');
        $duplicate->execute([':transaction_id' => $transactionId]);
        if ($duplicate->fetchColumn() !== false) {
            $pdo->rollBack();
            return 'unmatched_or_duplicate';
        }
        $statement = $pdo->prepare("UPDATE orders
            SET bank_paid_at = CURRENT_TIMESTAMP, sepay_transaction_id = :transaction_id, status = 'processing'
            WHERE order_id = :order_id AND payment_method = 'bank_transfer' AND status IN ('pending', 'processing')
                AND sepay_virtual_account = :account AND total_amount = :amount AND bank_paid_at IS NULL");
        $statement->execute([
            ':transaction_id' => $transactionId,
            ':order_id' => (int) $codes[1][0],
            ':account' => $account,
            ':amount' => $amount,
        ]);
        $matched = $statement->rowCount() === 1;
        $pdo->commit();
        return $matched ? 'paid' : 'unmatched_or_duplicate';
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($exception->getCode() === '23505') return 'unmatched_or_duplicate';
        throw $exception;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function sepay_vietqr_payload(string $account, int $amount, string $reference): string
{
    // NAPAS QRIBFTTA beneficiary, VND transfer amount, and transfer description.
    $field = static fn (string $tag, string $value): string => $tag . sprintf('%02d', strlen($value)) . $value;
    $beneficiary = $field('00', '970418') . $field('01', $account);
    $merchant = $field('00', 'A000000727') . $field('01', $beneficiary) . $field('02', 'QRIBFTTA');
    $payload = '000201010212' . $field('38', $merchant) . '5303704' . $field('54', (string) $amount)
        . '5802VN' . $field('62', $field('08', $reference)) . '6304';

    // CRC-16/CCITT-FALSE covers the CRC tag and length as well.
    $crc = 0xFFFF;
    foreach (str_split($payload) as $character) {
        $crc ^= ord($character) << 8;
        for ($bit = 0; $bit < 8; $bit++) {
            $crc = (($crc << 1) ^ (($crc & 0x8000) !== 0 ? 0x1021 : 0)) & 0xFFFF;
        }
    }
    return $payload . sprintf('%04X', $crc);
}
