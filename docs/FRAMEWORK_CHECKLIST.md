# BÁO CÁO KIỂM TRA FRAMEWORK

> Đặt file này ở thư mục gốc dự án (ví dụ `docs/FRAMEWORK_CHECKLIST.md`).
> Mỗi lần hoàn thành một hạng mục, đánh dấu `[v]`, ghi ngày và ghi chú.
> Rà soát lại toàn bộ file trước mỗi lần release.

---

## 0. Thông tin dự án

| Mục | Giá trị |
|---|---|
| Tên dự án | VLight |
| Phiên bản framework | 0.26.12-day13 (`App::VERSION`) |
| PHP tối thiểu | 8.0 (composer.json) — dev deps (PHPUnit) đòi PHP ≥ 8.4.1 |
| CSDL | MySQL (pdo_mysql, mysqli) / SQLite (pdo_sqlite, sqlite3) |
| Người phụ trách | |
| Ngày rà soát gần nhất | 2026-12-13 |

### Quy ước

- **Mức ưu tiên**
  - **P0**: bắt buộc, thiếu thì không chạy được hoặc không an toàn
  - **P1**: cần có trước khi đưa lên production
  - **P2**: nên có, nâng cao chất lượng
- **Trạng thái**: `[ ]` chưa làm · `[x]` đang làm (ghi vào cột ghi chú) · `[o]` kiểm tra · `[v]` đạt
- Một hạng mục chỉ được đánh `[v]` khi **tất cả tiêu chí kiểm tra** bên dưới nó đều đạt.

---

## 1. Lõi (Core)

### 1.1 Front controller và Autoload — P0
- [v] Mọi request đi qua một file duy nhất (`public/index.php`) — `.htaccess` + Nginx `try_files`
- [x] Thư mục `public/` là document root; code, config, storage nằm ngoài web root — `app/`, `src/`, `temp/` ở ngoài; nhưng `public/logs/`, `public/cache/view/compiled/`, `public/conf/` nằm trong web root; `LOG_FILE=./logs/app.log` (tương đối) khi chạy web sẽ ghi vào `public/logs/`
- [ ] Autoloader PSR-4 tự viết (không phụ thuộc Composer) — đang dùng Composer autoload

**Tiêu chí kiểm tra**
- Truy cập trực tiếp `/app/`, `/config/`, `/storage/`, `/.env` → trả 403/404 — đạt (`/.env` → 404)
- Tạo class mới đúng namespace → tự load, không cần `require` — đạt (qua Composer)

### 1.2 Router — P0
- [v] Hỗ trợ GET, POST, PUT, PATCH, DELETE (method spoofing qua `_method`)
- [x] Tham số động `/tin-tuc/{slug}`, ràng buộc regex `{id:\d+}` — tham số động có; ràng buộc regex bị bỏ qua (mọi `{...}` thành `[^/]+`)
- [v] Nhóm route (prefix, middleware chung)
- [v] Đặt tên route và sinh URL từ tên: `route('news.show', ['slug' => 'abc'])` — tham số thay theo thứ tự, không theo tên
- [x] Trả 404 khi không khớp, 405 khi sai method — 404 đạt; 405/400 được `throw Exception` nên Handler ghi đè thành 500
- [ ] Cache bảng route khi chạy production

**Tiêu chí kiểm tra**
- URL có/không có dấu `/` cuối xử lý nhất quán (redirect 301 về một dạng) — chưa đạt: cả hai dạng cùng trả 200, không redirect
- Route `/admin/*` không lọt ra ngoài khi chưa đăng nhập — chưa đạt: `/user/*` (CRUD) không có middleware auth

### 1.3 Request / Response — P0
- [x] Object Request bọc query, body, JSON body, header, cookie, file, IP thật (sau proxy tin cậy) — thiếu file và IP/trusted proxy; Router không truyền Request (`$request` luôn null trừ khi khai báo kiểu)
- [ ] Object Response: HTML, JSON, redirect, download, status code, header — chưa có class Response
- [ ] Helper `back()` kèm dữ liệu cũ (`old()`) và lỗi validation — `old()` đọc `$GLOBALS['old']` (không ai ghi), không có `back()`

**Tiêu chí kiểm tra**
- Gửi JSON với `Content-Type: application/json` → đọc được bằng `$request->input()` — đạt
- Không controller nào gọi trực tiếp `$_GET`, `$_POST`, `echo`, `header()` — chưa đạt (`UserController`, `Controller::render`, `SitemapController`, `web.php`)

### 1.4 Middleware — P0
- [x] Chuỗi middleware chạy trước và sau controller — chỉ chạy trước
- [x] Middleware toàn cục, theo nhóm và theo route — nhóm/route đạt; `addMiddleware()` toàn cục không dùng được vì `Router::run()` tạo instance mới
- [ ] Có sẵn: Auth, Guest, CSRF, RateLimit, MaintenanceMode — chỉ có middleware mẫu `needed` ở `app/`; maintenance là hàm riêng, không phải middleware

**Tiêu chí kiểm tra**
- Middleware có thể dừng chuỗi và trả response sớm — đạt
- Thứ tự chạy đúng như khai báo — đạt

### 1.5 Container / DI — P1
- [ ] Đăng ký và resolve service (`bind`, `singleton`) — `$container` của Router không có API đăng ký
- [v] Tự inject dependency vào constructor controller — autowiring đệ quy qua Reflection

### 1.6 Config và môi trường — P0
- [x] Đọc `.env` (parser tự viết), có `.env.example` trong repo — dùng package `datahihi1/tiny-env`; file mẫu tên `.env.test` thay vì `.env.example`
- [v] `.env` nằm trong `.gitignore`
- [x] Phân biệt `APP_ENV=local|staging|production`, `APP_DEBUG` — dùng `APP_ENVIRONMENT`; `APP_DEBUG` thực tế không có tác dụng (xem 1.7)
- [ ] Cache config khi production

**Tiêu chí kiểm tra**
- Clone dự án mới + copy `.env.example` → chạy được sau khi điền thông số DB — chưa xác minh; `vendor/` hiện hỏng (rector thiếu file) khi chạy bằng PHP 8.4+

### 1.7 Xử lý lỗi — P0
- [x] Bắt mọi exception/error/fatal (`set_exception_handler`, `register_shutdown_function`) — có; nhưng handler production `exit(1)` với mọi lỗi kể cả notice/deprecation (set_error_handler không tôn trọng `error_reporting(0)`)
- [x] Debug: hiện stack trace; production: trang lỗi thân thiện, không lộ đường dẫn hay SQL — `APP_DEBUG=false` bị bỏ qua: môi trường khác production luôn hiện trace + SQL; lỗi xảy ra trước `bootWeb()` lộ trace kể cả ở production
- [v] Trang lỗi riêng cho 403, 404, 419 (CSRF hết hạn), 429, 500, 503 — `default_pages.php`, hỗ trợ view `errors/{code}`
- [x] Mọi lỗi được ghi log — fatal trong shutdown handler production không được ghi log

**Tiêu chí kiểm tra**
- Đặt `APP_DEBUG=false`, cố tình gây lỗi → không lộ thông tin nội bộ — **chưa đạt** (đã thử: `/user/list` lộ `SQLSTATE[HY000] [2002]...`)

---

## 2. Dữ liệu

### 2.1 Database layer — P0
- [x] PDO wrapper, hỗ trợ nhiều driver (MySQL, SQLite, PostgreSQL) — MySQL/SQLite; chưa có PostgreSQL
- [x] 100% truy vấn dùng prepared statement — giá trị được bind; tên cột/bảng và toán tử `where()` nối thẳng vào SQL, không whitelist
- [x] Transaction (`beginTransaction`, `commit`, `rollBack`, closure helper) — có ở adapter, không có closure helper, không lộ ra qua `DB`/`Model`
- [ ] Charset `utf8mb4`, collation hỗ trợ tiếng Việt — DSN MySQL không khai báo charset

**Tiêu chí kiểm tra**
- Tìm trong code: không có nối chuỗi biến người dùng vào SQL — chưa đạt (identifier/operator)
- Lưu và đọc lại chuỗi tiếng Việt có dấu và emoji → không lỗi font — chưa xác minh

### 2.2 Query builder — P1
- [x] `select`, `where`, `orWhere`, `whereIn`, `join`, `orderBy`, `limit`, `groupBy` — chỉ có `select`, `where`, `orWhere`
- [x] `insert`, `update`, `delete`, `count`, `exists` — thiếu `count`, `exists`
- [ ] Phân trang trả về dữ liệu và thông tin trang

### 2.3 Model / ORM nhẹ — P1
- [x] CRUD cơ bản, `fillable` / `guarded` chống mass assignment — CRUD có; `$fillable` khai báo nhưng không được kiểm tra ở đâu
- [ ] Quan hệ: hasOne, hasMany, belongsTo, belongsToMany
- [x] Timestamps tự động, soft delete — có trait; bản ghi đã soft delete vẫn được trả về khi `select`

### 2.4 Migration và Seed — P1
- [ ] Bảng lưu lịch sử migration
- [ ] Lệnh `migrate`, `migrate:rollback`, `migrate:fresh`, `db:seed`

**Tiêu chí kiểm tra**
- CSDL trống + `migrate` + `db:seed` → có đủ dữ liệu mẫu và tài khoản admin — chưa đạt

### 2.5 Validation — P0
- [x] Rule khai báo: required, email, min, max, numeric, unique, exists, confirmed, file, mimes, size, regex — thiếu unique, exists, confirmed, regex
- [x] Thông báo lỗi tiếng Việt, tùy chỉnh được theo field — tùy chỉnh theo `field.rule` được; mặc định tiếng Anh
- [ ] Validate xong trả dữ liệu đã lọc (chỉ các field đã khai báo)

---

## 3. Bảo mật

### 3.1 Xác thực (Auth) — P0
- [ ] Đăng nhập, đăng xuất, ghi nhớ đăng nhập (token, không lưu mật khẩu) — trait `Authenticatable` gọi `save()` không tồn tại
- [ ] Quên mật khẩu: token một lần, có hạn dùng
- [x] `password_hash` / `password_verify`, tự rehash khi thuật toán đổi — có hash/verify, chưa có `password_needs_rehash`
- [ ] Khóa tạm sau N lần đăng nhập sai

**Tiêu chí kiểm tra**
- Token reset dùng lần 2 → bị từ chối — chưa có
- Sau khi đăng nhập, session ID được tạo lại (`session_regenerate_id`) — có `Session::regenerate()` nhưng chưa có luồng login

### 3.2 Phân quyền — P0
- [ ] Role và permission (bảng `roles`, `permissions`, bảng nối)
- [ ] Kiểm tra quyền trong controller, middleware và view (`can('post.edit')`)

**Tiêu chí kiểm tra**
- User thường gọi trực tiếp URL admin hoặc API sửa dữ liệu → 403 — chưa đạt

### 3.3 Chống tấn công phổ biến — P0
- [ ] **CSRF**: token cho mọi form POST/PUT/DELETE — có `csrf_field()`/`csrf_verify()` nhưng không middleware nào kiểm tra; form `user1/*` không gửi token
- [ ] **XSS**: view tự escape; xuất HTML thô phải khai báo rõ — engine mặc định là PHP thuần, không auto-escape
- [x] **SQL injection**: xem mục 2.1
- [ ] **Session**: cookie `HttpOnly`, `Secure`, `SameSite=Lax` — `session.use_cookies=0` + `header_remove('Set-Cookie')` ⇒ không có cookie session, session/flash/CSRF không giữ được giữa các request (đã thử)
- [x] **Header bảo mật**: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, CSP cơ bản, HSTS khi có HTTPS — code có nhưng không được gửi: `env('APP_HEADERS_SECURITY')` trả bool `true` ≠ chuỗi `'true'` (đã thử); HSTS gửi cả khi không HTTPS; CORS phản chiếu mọi Origin kèm `Allow-Credentials: true`
- [ ] **Rate limit**: login, form liên hệ, API
- [ ] **Open redirect**: chỉ redirect về domain nội bộ — `redirect($url)` nhận URL bất kỳ; `route()`/`getBaseUrl()` tin `X-Forwarded-Host` không qua proxy tin cậy

**Tiêu chí kiểm tra**
- Gửi form không có token → 419 — chưa đạt
- Nhập `<script>alert(1)</script>` vào mọi ô → hiển thị dạng text — view `user1/*` có escape thủ công; flash in vào `<script>` bằng `json_encode` không có `JSON_HEX_TAG`

### 3.4 Upload file an toàn — P0
- [x] Kiểm tra MIME thật (`finfo`), không chỉ dựa vào đuôi file — `image`/`mimetypes` dùng `mime_content_type`; rule `mimes` chỉ xét đuôi; `image` chấp nhận SVG
- [ ] Đổi tên file ngẫu nhiên, giới hạn dung lượng — chưa có helper upload
- [v] Thư mục upload chặn thực thi PHP (`.htaccess` / cấu hình Nginx) — `public/source/.htaccess`, `.user.ini`, Nginx `location ^~ /source/`
- [ ] Ảnh: tạo thumbnail, xóa metadata EXIF

**Tiêu chí kiểm tra**
- Upload `shell.php` đổi tên thành `shell.jpg` → bị từ chối hoặc không thực thi được — chưa xác minh

---

## 4. Hiển thị và nội dung

### 4.1 Template engine — P0
- [ ] Layout, section, partial/component — PHP thuần có `View::include`; layout/section chỉ khi bật BladeOne/Twig
- [ ] Auto-escape mặc định
- [x] Cache template đã biên dịch — chỉ khi bật BladeOne (`temp/cache/view/compiled/`)

### 4.2 Đa ngôn ngữ (i18n) — P1
- [ ] File ngôn ngữ `lang/vi`, `lang/en`; helper `__('key')`
- [ ] Chuyển ngôn ngữ qua URL (`/en/...`) hoặc session
- [ ] Định dạng ngày, số, tiền tệ theo locale

### 4.3 SEO — P1
- [ ] Meta title, description, canonical theo từng trang
- [ ] Open Graph và Twitter Card
- [ ] Sinh slug tiếng Việt không dấu tự động
- [x] `sitemap.xml` tự động, `robots.txt` — có `/site-map` nhưng gồm cả route không công khai (`/env`, `/mail`, `/user/list`…), dùng Host header; chưa có `robots.txt`
- [ ] Schema.org (Organization, Article, BreadcrumbList)
- [ ] Quản lý redirect 301 khi đổi URL

**Tiêu chí kiểm tra**
- Không có hai trang cùng title hoặc cùng canonical — chưa đạt (`View::render` gán title mặc định)
- `sitemap.xml` hợp lệ, chỉ chứa trang công khai — chưa đạt

### 4.4 Asset — P2
- [ ] Versioning chống cache (`app.css?v=hash`)
- [ ] Gộp, nén CSS/JS khi build
- [ ] Ảnh lazy-load, hỗ trợ WebP

---

## 5. Vận hành

### 5.1 Cache — P1
- [ ] Driver file (mặc định), có thể mở rộng sang Redis/APCu — chỉ có Redis, Memcached
- [x] `get`, `set`, `remember`, `forget`, TTL — có trong driver Redis/Memcached, chưa có facade chung
- [ ] Cache toàn trang cho trang công khai, tự xóa khi nội dung đổi

### 5.2 Mail — P1
- [v] Gửi SMTP tự viết (TLS/SSL, AUTH), không cần thư viện ngoài
- [v] Mail theo template HTML và bản text — multipart/alternative
- [v] Driver `log` khi dev (ghi mail ra file thay vì gửi)

**Tiêu chí kiểm tra**
- Form liên hệ gửi mail thành công đến hộp thư thật trên staging — chưa xác minh

### 5.3 Queue và Cron — P2
- [ ] Queue dùng bảng CSDL, có retry và lưu job lỗi
- [ ] Bộ lập lịch: một dòng cron gọi `schedule:run` mỗi phút

### 5.4 CLI — P1
- [x] `add:controller`, `add:model`, `add:migration`, `add:middleware` — thiếu `add:migration`
- [ ] `migrate`, `db:seed`, `cache:clear`, `route:list`, `down` / `up` (bảo trì)
- [x] `test` chạy toàn bộ test suite — có lệnh; hiện không chạy được (PHPUnit cần PHP ≥ 8.4, `vendor/rector` thiếu file)
- [x] `help` liệt kê lệnh và mô tả — `list` chỉ hiện các lệnh đăng ký trước nó (thiếu `add:*`, `test`, lệnh của app)
- [v] Tự động load file `app/Router/command/command.php` để đăng ký lệnh mới

### 5.5 Logging — P0
- [x] Log theo ngày, theo mức (debug, info, warning, error, critical) — `Log` đạt; log của error handler (`temp/logs/app.log`) là một file, không theo ngày/mức
- [x] Tự xóa log cũ sau N ngày — `Log` đạt (`LOG_RETENTION_DAYS`); log error handler không được dọn
- [v] Không ghi mật khẩu, token, số thẻ vào log — `Log` redact key nhạy cảm + mask số thẻ (Luhn); trace của Handler không ghi args

---

## 6. Module nghiệp vụ - Thử nghiệm nội bộ

### 6.1 Admin panel / CMS — P1
- [ ] Dashboard tổng quan
- [ ] Trang tĩnh (Giới thiệu, Liên hệ…), Tin tức và danh mục
- [ ] Banner/slider, menu kéo thả
- [ ] Trình soạn thảo WYSIWYG có lọc HTML

### 6.2 Media manager — P1
- [ ] Upload nhiều file, thư mục, tìm kiếm, chọn ảnh khi soạn bài

### 6.3 Form và liên hệ — P1
- [ ] Lưu liên hệ vào CSDL, gửi mail thông báo cho admin — `/mail` demo là form gửi mail tự do (không auth/CSRF) — cần gỡ
- [ ] Chống spam: honeypot, rate limit, có thể bật captcha

### 6.4 Người dùng và hệ thống — P1
- [ ] Quản lý user, role, permission trong admin — chỉ có CRUD `users` demo
- [ ] Audit log: ai làm gì, lúc nào, dữ liệu trước và sau
- [ ] Trang cài đặt: tên công ty, logo, hotline, mạng xã hội, mã tracking

---

## 7. Chất lượng và triển khai

### 7.1 Kiểm thử — P1
- [x] Bộ test tối thiểu cho router, validation, auth, query builder — có test router/middleware, command, handler; thiếu validation, auth, query builder
- [x] Script chạy test bằng một lệnh — `php vli test`; hiện lỗi môi trường (xem 5.4)

### 7.2 Hiệu năng — P2
- [ ] Bật OPcache
- [ ] Trang chủ phản hồi < 200 ms (không tính mạng) khi có cache
- [ ] Không có truy vấn N+1 ở trang danh sách

### 7.3 Triển khai — P1
- [v] Tài liệu cài đặt (README): yêu cầu hệ thống, các bước cài
- [v] Cấu hình mẫu Apache (`.htaccess`) và Nginx
- [ ] Script backup CSDL và thư mục upload
- [ ] Checklist trước release: `APP_DEBUG=false`, HTTPS, cache config/route, quyền thư mục `storage/`

---

## 8. Tổng hợp tiến độ

| Nhóm                        | Tổng mục | Đã xong | Ghi chú |
|-----------------------------|----------|---------|---------|
| 1. Lõi                      | 7        | 0       | 1.7 chưa đạt tiêu chí; 1.3, 1.4 thiếu Response/CSRF/RateLimit |
| 2. Dữ liệu                  | 5        | 0       | Chưa có migration, utf8mb4, whitelist identifier |
| 3. Bảo mật                  | 4        | 0       | Session cookie, CSRF, header bảo mật không hoạt động |
| 4. Hiển thị và nội dung     | 4        | 0       | Không auto-escape, chưa có i18n/SEO |
| 5. Vận hành                 | 5        | 0       | 5.2 Mail gần đạt (chờ test staging) |
| 6. Module nghiệp vụ         | 4        | 0       | Chưa bắt đầu |
| 7. Chất lượng và triển khai | 3        | 0       | Test suite không chạy được |
| **Tổng**                    | **32**   | **0**   | |

**Điều kiện lên production:** toàn bộ mục **P0** và **P1** đã `[v]`.

---

## 9. Nhật ký rà soát

| Ngày | Người rà soát | Phiên bản | Kết quả / Việc còn tồn |
|---|---|---|---|
| 2026-12-13 | Claude (rà soát mã + chạy thử `php -S`) | 0.26.12-day13 | 0/32 mục đạt. Khẩn: mật khẩu ứng dụng Gmail hard-code trong `app/Router/web/web.php` (đã push lên `origin/main`); route `/env` lộ toàn bộ `.env`; `/mail` là form gửi mail mở. P0: session không có cookie, CSRF không kiểm tra, header bảo mật không gửi, `APP_DEBUG` bị bỏ qua, 405 → 500 |
| | | | |
| | | | |
