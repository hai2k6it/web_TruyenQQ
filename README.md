# SmartBook

Website bán sách và truyện tranh viết bằng PHP, PostgreSQL, Bootstrap và Python. Các trang PHP ở thư mục gốc chuyển tiếp đến phần xử lý trong `pages/`.

## Yêu cầu

- PHP 8.1 trở lên, Apache và phần mở rộng `pdo_pgsql`.
- PostgreSQL 15 trở lên. Supabase Free là lựa chọn cloud miễn phí cho đồ án.
- Python 3 với `scikit-learn` để bật gợi ý sản phẩm thay thế.

## Cấu hình kết nối

`includes/db.php` đọc cấu hình từ biến môi trường:

| Biến | Mặc định |
| --- | --- |
| `SMART_BOOKSTORE_DB_DRIVER` | `pgsql` |
| `SMART_BOOKSTORE_DB_HOST` | Host PostgreSQL/Supabase |
| `SMART_BOOKSTORE_DB_PORT` | `5432` |
| `SMART_BOOKSTORE_DB_SSLMODE` | `require` |
| `SMART_BOOKSTORE_DB_NAME` | `smart_bookstore` |
| `SMART_BOOKSTORE_DB_USER` | Tài khoản database |
| `SMART_BOOKSTORE_DB_PASSWORD` | Mật khẩu database |
| `SMARTBOOK_BANK_ID` | Mã ngân hàng VietQR (ví dụ: `VCB`) |
| `SMARTBOOK_BANK_ACCOUNT` | Số tài khoản nhận tiền |
| `SMARTBOOK_BANK_NAME` | Tên chủ tài khoản |

Lấy thông tin kết nối PostgreSQL trong Supabase bằng nút **Connect** ở đầu trang project, chọn **Session pooler**. Session pooler dùng IPv4, cổng `5432` và hỗ trợ prepared statements, phù hợp với Render Free. Điền đúng host và username được cấp trong connection string; username thường có dạng `postgres.<project-ref>`. Không lưu mật khẩu database vào Git. [Hướng dẫn kết nối Supabase](https://supabase.com/docs/guides/database/connecting-to-postgres)

## Khởi chạy

1. Tạo database/project PostgreSQL trên Supabase và bật `pdo_pgsql` trong PHP.
2. Trong Supabase **SQL Editor**, chạy toàn bộ `database/schema_postgres.sql` để tạo các bảng, chỉ mục và bật RLS (ứng dụng dùng kết nối máy chủ, không dùng API công khai).
3. Đặt kết nối theo biến trong `.env.example`. Với XAMPP, đặt biến vào cấu hình Apache hoặc file ini bên ngoài thư mục web.
4. Mở `http://localhost/web_TruyenQQ/`.

Các file `migrate_*.php` cũ dành cho SQL Server; không chạy chúng trên PostgreSQL. Để nhập database đang có từ SQL Server sang Supabase, đặt thông tin nguồn/đích bằng biến môi trường, sao lưu database trước, rồi chạy công cụ sao chép một lần:

   ```powershell
   $env:SMARTBOOK_ALLOW_DATABASE_COPY = 'YES'
   C:\xampp\php\php.exe database\copy_sqlserver_to_postgres.php
   ```

   Công cụ chỉ sao chép khi các bảng đích còn trống; nó chuyển tài khoản, mã băm mật khẩu, sách, đơn hàng, đánh giá, nhật ký và đăng ký nhận tin; vai trò cũ `admin` được đổi thành `owner`. Trước khi chạy, đặt `SMARTBOOK_SOURCE_DB_SERVER`, `SMARTBOOK_SOURCE_DB_NAME`, `SMARTBOOK_SOURCE_DB_USER`, `SMARTBOOK_SOURCE_DB_PASSWORD` cho SQL Server nguồn và các biến PostgreSQL ở `.env.example` cho đích. Công cụ bỏ qua bảng phụ chưa tồn tại và dùng mặc định cho các cột mới chưa có trong SQL Server. Ảnh đại diện lưu thành tệp cần chuyển riêng. Không gửi các mật khẩu này trong chat hoặc commit vào Git.

## Triển khai lên Render

1. Tạo Supabase project, chạy `database/schema_postgres.sql`, rồi nhập dữ liệu nếu có từ SQL Server bằng công cụ ở phần trên.
2. Trong Render, chọn **New → Blueprint**, kết nối repo `hai2k6it/web_TruyenQQ` và chọn nhánh có `render.yaml`. Blueprint tạo web service Docker dùng PHP PDO PostgreSQL.
3. Mở **Environment** của Render và đặt `SMART_BOOKSTORE_DB_HOST`, `SMART_BOOKSTORE_DB_NAME`, `SMART_BOOKSTORE_DB_USER`, `SMART_BOOKSTORE_DB_PASSWORD` theo thông tin Supabase. Giữ `SMART_BOOKSTORE_DB_DRIVER=pgsql`, `SMART_BOOKSTORE_DB_PORT=5432`, `SMART_BOOKSTORE_DB_SSLMODE=require`.
4. Sau khi triển khai, `/health.php` trả HTTP 200 khi ứng dụng truy cập được bảng sách và thể loại. Gợi ý sản phẩm bằng Python lấy dữ liệu từ PHP qua stdin; không cần ODBC hay quyền kết nối database riêng của Python. Nếu cần chatbot OpenAI, cấu hình thêm `SMARTBOOK_AI_PROVIDER=openai` và `OPENAI_API_KEY` trong Render.

Render Free tạm ngủ sau 15 phút không có truy cập và tự khởi động khi có lượt mới. Supabase Free có thể tạm dừng project sau một tuần ít hoạt động; giới hạn database hiện tại là 500 MB. Dữ liệu phiên đăng nhập và ảnh đại diện lưu trong container có thể mất khi dịch vụ khởi động lại. SMTP qua Gmail bị chặn trên gói Free. [Giới hạn Render Free](https://render.com/docs/free) · [Giới hạn Supabase Free](https://supabase.com/docs/guides/platform/billing-on-supabase)

## Tính năng giao diện và QR chuyển khoản

- Nút mặt trăng/mặt trời trên thanh đầu trang đổi giao diện; lựa chọn được lưu trên trình duyệt.
- Trang tài khoản cho phép tải ảnh JPG, PNG hoặc WebP tối đa 3 MB.
- Sau khi đặt đơn chuyển khoản, trang xác nhận tạo mã VietQR theo cấu hình `SMARTBOOK_BANK_ID`, `SMARTBOOK_BANK_ACCOUNT` và `SMARTBOOK_BANK_NAME` trong môi trường Apache. Khách nhập số tiền và nội dung `SmartBook <mã đơn>` theo thông tin trên trang. Hãy cấu hình tài khoản nhận tiền của bạn trước khi bật thanh toán chuyển khoản.
- Khi cấu hình SePay, đơn chuyển khoản mới dùng QR tài khoản ảo BIDV và được đối soát tự động. Đơn đã tạo bằng QR tài khoản chính tiếp tục được kiểm tra thủ công.

## Xác nhận chuyển khoản từ thông báo BIDV

Cho phép BIDV SmartBanking gửi thông báo biến động số dư trên điện thoại. Khi nhận thông báo tiền vào, đối chiếu số tiền và nội dung `SmartBook <mã đơn>` trong lịch sử giao dịch. Chủ cửa hàng hoặc Quản lý mở **Quản trị → Đơn hàng** rồi bấm **Xác nhận đã nhận tiền**. SmartBook ghi nhận người xác nhận trong nhật ký và hiển thị **Đã thanh toán** cho khách. [Hướng dẫn bật thông báo của BIDV](https://omni.bidv.com.vn/static/bidv/hdsd/pages/vi/cai-dat/bien-dong-so-du/dang-ky-dich-vu.html)

## Nhận email khi khách báo chuyển khoản

Trong **Đơn hàng của tôi**, khách bấm **Tôi đã chuyển khoản**. Yêu cầu xuất hiện trong trang quản trị ngay. Khi Gmail SMTP đã cấu hình, SmartBook gửi thêm email chứa mã đơn, số tiền và nội dung cần đối chiếu. Yêu cầu chỉ là thông báo từ khách. Chủ cửa hàng hoặc Quản lý đối chiếu ngân hàng rồi xác nhận.

Các cột thông báo thanh toán đã có trong `database/schema_postgres.sql`; bật cURL trong PHP. Tạo mật khẩu ứng dụng cho Gmail gửi thư và đặt cấu hình dưới đây ở `C:\xampp\smartbook-mail.ini` ngoài thư mục `htdocs`, hoặc dùng biến môi trường cùng tên. `SMARTBOOK_PUBLIC_URL` có thể để trống khi chạy cục bộ. [Hướng dẫn mật khẩu ứng dụng của Google](https://support.google.com/accounts/answer/185833?hl=vi)

```ini
SMARTBOOK_PAYMENT_MAIL_FROM = "gmail-gui@example.com"
SMARTBOOK_PAYMENT_MAIL_TO = "email-nhan@example.com"
SMARTBOOK_PAYMENT_MAIL_APP_PASSWORD = ""
SMARTBOOK_PUBLIC_URL = ""
```

## Bật đối soát chuyển khoản qua SePay

1. Liên kết tài khoản BIDV cá nhân với SePay và tạo tài khoản ảo (VA) cho cửa hàng. Kết nối API BIDV cá nhân gửi thông báo giao dịch qua VA. [Hướng dẫn liên kết BIDV](https://docs.sepay.vn/ket-noi-bidv.html)
2. Tạo webhook SePay cho sự kiện **Có tiền vào** trên VA đó. Chọn định dạng JSON, xác thực HMAC-SHA256 và bật gửi lại khi máy chủ báo lỗi. URL webhook là địa chỉ HTTPS công khai của `sepay_webhook.php`. Nếu triển khai trong thư mục `web_TruyenQQ`, URL có dạng `https://ten-mien-cua-ban/web_TruyenQQ/sepay_webhook.php`. [Hướng dẫn tạo webhook](https://docs.sepay.vn/tich-hop-webhooks.html)
3. Các cột SePay đã có trong `database/schema_postgres.sql`. Đặt `SMARTBOOK_SEPAY_VA` thành số VA và `SEPAY_WEBHOOK_SECRET` thành khóa ký HMAC dùng chung với webhook, tối thiểu 32 ký tự. Lưu khóa trong cấu hình máy chủ ngoài thư mục web. Khi thiếu cấu hình, đơn mới dùng QR đối soát thủ công.
4. Thử một đơn trên môi trường kiểm thử. Khi giao dịch tiền vào khớp VA của đơn, số tiền và nội dung `SmartBook <mã đơn>`, đơn hiển thị **Đã thanh toán** và chuyển sang **Đang xử lý**. Nếu sai nội dung, sai số tiền, thanh toán sau khi hủy đơn hoặc có khoản chuyển thêm, quản trị viên đối chiếu thủ công trong lịch sử SePay. Việc hủy đơn trong SmartBook không hoàn tiền ngân hàng.

Các script migration yêu cầu kết nối database hoạt động và được thiết kế để bổ sung schema cho các bảng hiện có. Hãy tạo database cơ sở trước khi chạy.

## Gợi ý sản phẩm bằng AI

Web lấy dữ liệu qua kết nối PDO sẵn có và gửi danh mục cho Python để xếp hạng. Từ thư mục dự án, tạo môi trường Python riêng và cài scikit-learn:

```powershell
py -3 -m venv ai_module/.venv
ai_module/.venv/Scripts/python.exe -m pip install scikit-learn
```

Có thể đặt biến `SMART_BOOKSTORE_PYTHON` để Apache dùng một trình Python khác đã có scikit-learn. Web gửi dữ liệu danh mục cho `recommend.py` qua stdin; Python không cần driver database. Nếu web không nhận được kết quả xếp hạng, trang hiển thị nhóm sản phẩm còn hàng cùng danh mục.

## Cấu trúc chính

- `pages/danh-muc/`: trang chủ, tìm kiếm, bộ lọc và chi tiết sản phẩm.
- `pages/tai-khoan/`: đăng ký, đăng nhập, đăng xuất và hồ sơ.
- `pages/mua-hang/`: giỏ hàng, thanh toán và lịch sử đơn hàng.
- `pages/ho-tro/`: chat tư vấn Okarun và đăng ký bản tin.
- Các file PHP ở thư mục gốc giữ địa chỉ truy cập của website và chuyển tiếp đến nhóm xử lý tương ứng.
- `admin/`: dashboard và quản lý sản phẩm, danh mục, đơn hàng, người dùng, đánh giá.
- `includes/`: kết nối database, session, giao diện dùng chung và xác thực quản trị.
- `database/`: migration và công cụ nhập dữ liệu.
- `ai_module/`: thuật toán gợi ý dựa trên TF-IDF và cosine similarity.
- `assets/`: CSS, JavaScript và ảnh bìa.

## Trò chuyện với Okarun

Okarun tìm sách đang bán và còn hàng từ danh mục SmartBook. Với câu hỏi kiến thức, học tập, lập trình hoặc trò chuyện, có thể chạy Qwen3-1.7B trên máy qua llama.cpp hoặc cấu hình OpenAI Responses API.

### Chạy miễn phí trên máy

Trên máy đã thiết lập, mở `C:\xampp\smartbook-ai\Bat-Okarun.cmd` sau khi khởi động lại Windows. Giữ cửa sổ này mở khi dùng chatbot.

Nếu thiết lập trên một máy XAMPP khác, dùng [llama.cpp cho Windows](https://github.com/ggml-org/llama.cpp/releases/tag/b12921) và [Qwen3-1.7B Q4_K_M](https://huggingface.co/ggml-org/Qwen3-1.7B-GGUF). Lưu mô hình ngoài thư mục web. Tạo một mã ngẫu nhiên riêng trong `C:\xampp\smartbook-ai\local-token.txt`, sau đó dùng mã này cho máy chủ trên loopback:

```powershell
llama-server.exe --model Qwen3-1.7B-Q4_K_M.gguf --alias qwen3-1.7b --host 127.0.0.1 --port 17843 --api-key-file C:\xampp\smartbook-ai\local-token.txt --ctx-size 8192 --parallel 1 --reasoning off --no-ui
```

Trong `C:\xampp\smartbook-ai.ini`, đặt `SMARTBOOK_AI_PROVIDER = "local"`. PHP cần bật cURL. Câu hỏi tổng quát và tối đa tám tin nhắn gần nhất được xử lý trên máy. Danh mục SmartBook vẫn phục vụ lượt tìm sách khi tắt llama.cpp.

### Dùng OpenAI Responses API

Đặt `SMARTBOOK_AI_PROVIDER = "openai"` và khóa OpenAI API trong môi trường của Apache, hoặc trong tệp `C:\xampp\smartbook-ai.ini` nằm ngoài thư mục `htdocs`:

```ini
SMARTBOOK_AI_PROVIDER = "openai"
OPENAI_API_KEY = "THAY_BANG_KHOA_CUA_BAN"
SMARTBOOK_AI_MODEL = "gpt-4.1-mini"
```

Tạo khóa trong [trang API Keys của OpenAI](https://platform.openai.com/api-keys). Không lưu khóa vào Git, mã PHP hay JavaScript. Tệp INI được đọc khi gửi tin nhắn. Nếu dùng biến môi trường, khởi động lại Apache sau khi thay đổi. Có thể đặt `SMARTBOOK_AI_CONFIG` thành đường dẫn khác nằm ngoài thư mục web. PHP cần bật cURL để gọi API.

Khi gửi đến OpenAI, hệ thống đính kèm tối đa tám tin nhắn gần nhất. Chỉ lượt tìm sách mới gửi dữ liệu sản phẩm công khai liên quan. Không có khóa API thì tính năng tìm sách trong kho vẫn hoạt động.

### PayOS

Để bật PayOS, đặt `PAYOS_CLIENT_ID`, `PAYOS_API_KEY`, `PAYOS_CHECKSUM_KEY` và `SMARTBOOK_PUBLIC_URL` (địa chỉ HTTPS của ứng dụng) trong biến môi trường. Với database đã tạo trước khi tích hợp PayOS, chạy `database/migrate_payos.sql` trong Supabase SQL Editor hoặc chạy `php database/migrate_payos.php` từ PHP CLI đã cấu hình. Sau đó đăng ký `https://<host>/payos_webhook.php` trên PayOS. Webhook xác thực chữ ký, mã đơn, số tiền và mã giao dịch trước khi ghi nhận thanh toán.

### Đặt lại mật khẩu

Chạy `database/migrate_password_reset.sql` sau khi tạo bảng tài khoản. Trên Render có thể đặt `SMARTBOOK_INSTALL_PASSWORD_RESET=1` cho một lần triển khai. Đặt `SMARTBOOK_PUBLIC_URL` là địa chỉ HTTPS của SmartBook. Mở **Đăng nhập → Quên mật khẩu?** để yêu cầu liên kết có hiệu lực trong 20 phút.

- **Gmail API:** Bật Gmail API trong Google Cloud và tạo ứng dụng OAuth. Chỉ cấp phạm vi `https://www.googleapis.com/auth/gmail.send` cho tài khoản Gmail dùng để gửi. Đặt `SMARTBOOK_RESET_EMAIL_PROVIDER=gmail`, `SMARTBOOK_RESET_EMAIL_FROM` là Gmail đã cấp quyền và thêm `GMAIL_CLIENT_ID`, `GMAIL_CLIENT_SECRET`, `GMAIL_REFRESH_TOKEN` trong Render Environment. Khi lấy refresh token qua [Google OAuth Playground](https://developers.google.com/oauthplayground/), dùng thông tin OAuth của chính ứng dụng và thêm `https://developers.google.com/oauthplayground` vào danh sách redirect URI của Web application. Refresh token của ứng dụng External ở trạng thái Testing thường hết hạn sau 7 ngày.
- **Resend:** Đặt `SMARTBOOK_RESET_EMAIL_PROVIDER=resend`, `RESEND_API_KEY` và `SMARTBOOK_RESET_EMAIL_FROM` là địa chỉ thuộc tên miền đã xác minh trên Resend.
