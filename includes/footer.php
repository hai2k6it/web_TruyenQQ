</main>
<?php
$footerEscape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$newsletterNotice = $_SESSION['newsletter_notice'] ?? null;
unset($_SESSION['newsletter_notice']);
?>
<footer class="smartbook-footer mt-5">
    <div class="container py-4 py-lg-5">
        <section id="newsletter" class="newsletter-panel mb-5">
            <div class="row align-items-center g-4">
                <div class="col-lg-4">
                    <div class="newsletter-mark"><i class="fa-regular fa-envelope"></i></div>
                    <h2 class="h4 mb-2">Đăng ký nhận bản tin</h2>
                    <p class="mb-0">Nhận thông tin sách mới, truyện mới và ưu đãi từ SmartBook.</p>
                </div>
                <div class="col-lg-8">
                    <?php if (is_array($newsletterNotice)): ?><div class="alert alert-<?= $footerEscape($newsletterNotice['type'] ?? 'info') ?> py-2"><?= $footerEscape($newsletterNotice['message'] ?? '') ?></div><?php endif; ?>
                    <form class="newsletter-form" method="post" action="<?= $footerEscape($appBasePath ?? '') ?>/newsletter.php">
                        <input type="hidden" name="csrf_token" value="<?= $footerEscape($_SESSION['csrf_token'] ?? '') ?>">
                        <label class="visually-hidden" for="newsletterName">Họ tên</label>
                        <input class="form-control" id="newsletterName" name="fullname" maxlength="100" placeholder="Tên của bạn" required>
                        <label class="visually-hidden" for="newsletterEmail">Email</label>
                        <input class="form-control" id="newsletterEmail" name="email" type="email" maxlength="100" placeholder="Địa chỉ email" required>
                        <label class="visually-hidden" for="newsletterInterest">Chủ đề nhận tin</label>
                        <select class="form-select" id="newsletterInterest" name="interest">
                            <option value="all">Tất cả</option>
                            <option value="books">Sách</option>
                            <option value="manga">Truyện tranh</option>
                        </select>
                        <button class="btn btn-primary" type="submit">Đăng ký</button>
                    </form>
                </div>
            </div>
        </section>

        <div class="row g-4 footer-links">
            <div class="col-6 col-lg-3">
                <h3>Hỗ trợ khách hàng</h3>
                <p>Hỗ trợ đơn hàng và tài khoản SmartBook.</p>
                <a href="mailto:support@smartbook.local">support@smartbook.local</a>
                <p class="mt-2 mb-0">Đăng nhập để xem trạng thái đơn hàng.</p>
            </div>
            <div class="col-6 col-lg-3">
                <h3>Trợ giúp</h3>
                <a href="<?= $footerEscape($appBasePath ?? '') ?>/index.php">Hướng dẫn mua hàng</a>
                <a href="<?= $footerEscape($appBasePath ?? '') ?>/cart.php">Giỏ hàng</a>
                <a href="<?= $footerEscape($appBasePath ?? '') ?>/checkout.php">Thanh toán</a>
                <a href="<?= $footerEscape($appBasePath ?? '') ?>/my_orders.php">Theo dõi đơn hàng</a>
            </div>
            <div class="col-6 col-lg-3">
                <h3>Tài khoản của bạn</h3>
                <a href="<?= $footerEscape($appBasePath ?? '') ?>/login.php">Đăng nhập</a>
                <a href="<?= $footerEscape($appBasePath ?? '') ?>/register.php">Tạo tài khoản</a>
                <a href="<?= $footerEscape($appBasePath ?? '') ?>/my_orders.php">Lịch sử đơn hàng</a>
                <a href="<?= $footerEscape($appBasePath ?? '') ?>/cart.php">Sản phẩm trong giỏ</a>
            </div>
            <div class="col-6 col-lg-3">
                <h3>SMARTBOOK</h3>
                <p>Sách công nghệ, truyện tranh và tiểu thuyết cho mọi độc giả.</p>
                <div class="footer-socials" aria-label="Mạng xã hội">
                    <a href="https://www.facebook.com/hoanghai.leduong?locale=vi_VN" target="_blank" rel="noopener noreferrer" aria-label="Facebook của Lê Dương Hoàng Hải"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="https://www.instagram.com/leduonghoanghai/" target="_blank" rel="noopener noreferrer" aria-label="Instagram của Lê Dương Hoàng Hải"><i class="fa-brands fa-instagram"></i></a>
                    <a href="https://www.tiktok.com/@leduonghoanghai?is_from_webapp=1&amp;sender_device=pc" target="_blank" rel="noopener noreferrer" aria-label="TikTok của Lê Dương Hoàng Hải"><i class="fa-brands fa-tiktok"></i></a>
                </div>
            </div>
        </div>
        <div class="footer-bottom mt-4 pt-3">
            <div><strong>Thanh toán demo:</strong> <span class="payment-chip">COD</span><span class="payment-chip">Chuyển khoản</span></div>
            <div>SmartBook · Website học tập</div>
        </div>
    </div>
</footer>
<?php if (strpos(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/admin/') === false): ?>
<aside class="ai-chat-widget" data-endpoint="<?= $footerEscape($appBasePath ?? '') ?>/ai_chat.php" data-csrf="<?= $footerEscape($_SESSION['csrf_token'] ?? '') ?>" aria-label="Tư vấn truyện cùng Okarun">
    <section class="ai-chat-panel" hidden aria-label="Chat với Okarun">
        <header class="ai-chat-header">
            <img src="<?= $footerEscape($appBasePath ?? '') ?>/assets/images/okarun-chibi.png" alt="Okarun chibi">
            <div><strong>Trò chuyện với Okarun</strong><small>Tìm sách, hỏi đáp và trò chuyện</small></div>
            <button class="ai-chat-close" type="button" aria-label="Đóng chat">×</button>
        </header>
        <div class="ai-chat-messages" aria-live="polite">
            <div class="ai-message ai-message-assistant">Chào bạn! Mình là Okarun. Bạn có thể nhờ mình tìm sách hoặc hỏi về chủ đề bạn đang quan tâm.</div>
        </div>
        <form class="ai-chat-form">
            <label class="visually-hidden" for="smartbookAiMessage">Tin nhắn</label>
            <input class="ai-chat-input" id="smartbookAiMessage" maxlength="1200" placeholder="Nhập câu hỏi của bạn..." required>
            <button type="submit" aria-label="Gửi tin nhắn"><i class="fa-solid fa-paper-plane"></i></button>
        </form>
    </section>
    <button class="ai-chat-launcher" type="button" aria-expanded="false" aria-label="Mở tư vấn truyện cùng Okarun">
        <img src="<?= $footerEscape($appBasePath ?? '') ?>/assets/images/okarun-chibi.png" alt="">
        <span class="ai-chat-online-dot"></span>
    </button>
</aside>
<?php endif; ?>
<a class="back-to-top" href="#top" aria-label="Lên đầu trang"><i class="fa-solid fa-arrow-up"></i></a>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= htmlspecialchars($appBasePath ?? '', ENT_QUOTES, 'UTF-8') ?>/assets/js/page-transition.js"></script>
<script src="<?= htmlspecialchars($appBasePath ?? '', ENT_QUOTES, 'UTF-8') ?>/assets/js/theme.js" defer></script>
<?php if (strpos(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/admin/') === false): ?><script src="<?= htmlspecialchars($appBasePath ?? '', ENT_QUOTES, 'UTF-8') ?>/assets/js/ai-chat.js?v=conversation-1" defer></script><?php endif; ?>
</body>
</html>
