<?php
declare(strict_types=1);

$transferNote = 'SmartBook ' . $orderId;
$qrPayload = sepay_vietqr_payload($sepayAccount, $amount, $transferNote);
?>
<div class="border rounded p-3 my-3">
    <img class="img-fluid rounded bg-white mb-2" data-sepay-qr="<?= $escape($qrPayload) ?>" width="240" alt="Mã QR chuyển khoản đơn <?= $orderId ?>" hidden>
    <p class="small mb-2">Quét mã bằng ứng dụng ngân hàng hoặc chuyển khoản theo thông tin bên dưới.</p>
    <dl class="small mb-2">
        <dt>Ngân hàng</dt><dd>BIDV</dd>
        <dt>Số tài khoản thanh toán (VA)</dt><dd><?= $escape($sepayAccount) ?></dd>
        <dt>Chủ tài khoản</dt><dd><?= $escape(SMARTBOOK_BIDV_ACCOUNT_NAME) ?></dd>
        <dt>Số tiền</dt><dd><?= number_format($amount, 0, ',', '.') ?> đ</dd>
        <dt>Nội dung chuyển khoản</dt><dd><?= $escape($transferNote) ?></dd>
    </dl>
    <p class="small mb-0">SmartBook cập nhật thanh toán sau khi nhận được giao dịch khớp.</p>
</div>
<?php if (empty($sepayQrScriptsLoaded)): ?>
    <script defer src="assets/js/vendor/qrcode-generator/qrcode.js"></script>
    <script defer src="assets/js/sepay-qr.js"></script>
    <?php $sepayQrScriptsLoaded = true; ?>
<?php endif; ?>
