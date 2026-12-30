# Verification Package — CampusConnect Secure REST API

> **Acuan:** Modul Pertemuan 15 Bab 11 & Lampiran B  
> **Lingkungan Uji:** Lokal (`APP_ENV=testing`, PHP 8.3.37, Laravel 13.49.0, PHPUnit 12.5.51, SQLite `:memory:` + `Storage::fake('local')`)  
> **Tanggal Eksekusi:** 2026-12-27

---

## 1. Security Verification Plan
- **Tujuan:** Membuktikan secara objektif dan dapat diulang (*repeatable*) bahwa seluruh kontrol keamanan yang dirancang di [SECURITY_DOCS.md](../SECURITY_DOCS.md) berjalan sesuai *acceptance criteria*.
- **Batasan Pengujian:** Hanya dilakukan pada prototype CampusConnect lokal dengan akun & data dummy (`DatabaseSeeder` / `SecurityTest::setUp()`). Tidak ada pengujian terhadap sistem eksternal atau data nyata.
- **Metode Verifikasi:**
  1. Automated Feature Security Testing via `php artisan test --filter=SecurityTest` (10 test case, 82 assertions).
  2. Live HTTP API Probe pada server lokal (`php artisan serve`).
  3. Manual Code Review pada Repository, Policy, Request, DTO, dan konfigurasi.

---

## 2. Security Test Cases (Format Lampiran B)

| TC ID | Req / Threat ID | Tujuan | Precondition & Test Data (Dummy) | Steps Ringkas | Expected Result | Actual Result | Status | Evidence Ref |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :---: | :--- |
| **TC-01** | SEC-AUTH-01 / TH-01 | Verifikasi login Argon2id & respons tanpa secret. | Akun `mahasiswa.a@campusconnect.ac.id` dengan password hash `$argon2id$`. | `POST /api/auth/login` dengan kredensial valid. | `200 OK`, token diterbitkan, `password` & `remember_token` tidak muncul di JSON. | `200 OK`, hash diawali `$argon2id$`, field sensitif tidak ada di respons. | **Pass** | `EV-01`, `EV-02` |
| **TC-02** | SEC-AUTH-02 / TH-01 | Verifikasi pencabutan token setelah logout. | Mahasiswa A sudah login dan memiliki Bearer token aktif. | 1. `POST /api/auth/logout` dengan token.<br>2. `GET /api/profile` memakai token lama. | Logout `200 OK`; request berikutnya dengan token lama ditolak `401 Unauthorized`. | Token terhapus dari DB dan request berikutnya mendapat `401 Unauthorized`. | **Pass** | `EV-01` |
| **TC-03** | SEC-ACC-01 / TH-03 | Verifikasi anti-BOLA/IDOR pada nilai mahasiswa. | Mahasiswa A & B masing-masing memiliki data nilai. | 1. Mahasiswa A memanggil `GET /api/grades/{id_B}`.<br>2. Memanggil `GET /api/grades`.<br>3. Memanggil `PATCH /api/grades/{id_A}`. | Akses nilai B ditolak `403`; list hanya memuat nilai A; upaya edit nilai ditolak `403`. | Sesuai harapan (`403 Forbidden`, list ter-scope hanya milik A). | **Pass** | `EV-01`, `EV-02` |
| **TC-04** | SEC-ACC-02 / TH-04 | Verifikasi Dosen A tidak dapat mengubah nilai kelas Dosen B. | Dosen A (IF401) mencoba edit nilai di kelas Dosen B (IF402). | Dosen A memanggil `PUT /api/grades/{id_kelas_B}` dengan `score: 95.5`. | Ditolak `403 Forbidden`; nilai di DB tetap `78.00`. | `403 Forbidden`, nilai di DB tidak berubah (`78.00`). | **Pass** | `EV-01` |
| **TC-04B** | SEC-ACC-02 / TH-04 | Verifikasi dosen tidak dapat mengubah nilai saat periode tertutup. | Periode `2025-2` memiliki `is_grade_entry_open = false`. | Dosen A memanggil `PATCH /api/grades/{id_periode_tutup}`. | Ditolak `403 Forbidden`; nilai di DB tidak berubah. | `403 Forbidden`, nilai di DB tetap `80.00`. | **Pass** | `EV-01` |
| **TC-04C** | SEC-LOG-01 / TH-06 | Verifikasi update nilai sah oleh dosen & audit trail bebas secret. | Periode `2026-1` aktif (`is_grade_entry_open = true`); header `X-Correlation-ID` dikirim. | Dosen A memanggil `PATCH /api/grades/{id_A_open}` dengan `score: 92.5`. | `200 OK`; `audit_logs` mencatat `actor_id`, `old_value`, `new_value`, `correlation_id`, tanpa `password`/`token`. | `200 OK`, record `audit_logs` terverifikasi lengkap dan bebas credential/token. | **Pass** | `EV-01` |
| **TC-05** | SEC-API-01 / TH-02 | Verifikasi pencegahan Mass Assignment pada update profil. | Mahasiswa A mengirim `role: "admin"`, `is_admin: true`, `status: "suspended"`. | Mahasiswa A memanggil `PATCH /api/profile` dengan field istimewa; lalu uji ulang dengan `name` & `phone` valid. | Request pertama ditolak `422` & DB tetap `student`; request valid berhasil `200 OK`. | `422 Unprocessable Entity` pada field terlarang; update `name`/`phone` sukses `200 OK`. | **Pass** | `EV-01`, `EV-02` |
| **TC-06** | SEC-XSS-01 | Pengujian rendering aman konten forum. | — | Tidak dijalankan karena modul Forum UI berada di luar scope prototype REST API. | — | Tidak berlaku untuk scope prototype. | **Not Applicable** | `SECURITY_DOCS.md` §2 |
| **TC-07** | SEC-AUTH-02 | Konfigurasi CSRF & Cookie Hardening (`HttpOnly`, `Secure`, `SameSite=lax`). | Konfigurasi `config/session.php` & `.env.example`. | Pemeriksaan konfigurasi atribut cookie sesi. | `http_only=true`, `secure=true`, `same_site=lax`, `serialization=json`. | Terverifikasi pada `config/session.php`. | **Pass** | `EV-03` |
| **TC-08** | SEC-FILE-01 / TH-05 | Verifikasi penolakan upload ekstensi terlarang (`.php`) & penyimpanan UUID privat untuk `.pdf`. | Mahasiswa A mengunggah `shell.php` dan `sertifikat-prestasi.pdf`. | 1. `POST /api/documents` dengan `shell.php`.<br>2. `POST /api/documents` dengan `.pdf` valid. | `.php` ditolak `422`; `.pdf` sukses `201`, tersimpan UUID di disk `local` (bukan `public`). | `.php` ditolak `422`; `.pdf` tersimpan di `local` dengan nama UUID, tidak ada di `public`. | **Pass** | `EV-01` |
| **TC-09** | SEC-ACC-01, SEC-FILE-01 / TH-03 | Verifikasi kontrol akses download dokumen privat. | Mahasiswa A & B memiliki dokumen masing-masing. | 1. Mahasiswa A akses/download dokumen B.<br>2. Owner & Admin download dokumen A. | Akses lintas mahasiswa ditolak `403`; Owner & Admin `200 OK` dengan `X-Content-Type-Options: nosniff`. | Sesuai harapan (`403` untuk mahasiswa lain, `200` untuk owner & admin). | **Pass** | `EV-01` |
| **TC-10** | SEC-SSRF-01 | Pengujian allowlist Document Importer URL. | — | Tidak dijalankan karena fitur outbound URL importer tidak ada di prototype. | — | Tidak berlaku (*Minimize Attack Surface*). | **Not Applicable** | `SECURITY_DOCS.md` §2 |
| **TC-11** | SEC-CFG-01 / TH-08 | Verifikasi penerapan rate limiter di routes API. | Konfigurasi `AppServiceProvider.php` & `routes/api.php`. | Inspeksi route middleware & limiter (`auth`, `api`, `upload`). | Seluruh endpoint memiliki middleware `throttle:*`. | Terverifikasi di `routes/api.php` dan `AppServiceProvider.php`. | **Pass** | `EV-03` |
| **TC-12** | SEC-CFG-01 / TH-07 | Verifikasi penyembunyian stack trace pada error JSON & security headers. | Mahasiswa A mengakses `GET /api/grades/999999`. | Panggil endpoint resource tidak ditemukan. | `404 Not Found` tanpa key `trace`, `exception`, `file`, `line`; ada `correlation_id`. | Respons bersih `404`, tidak ada stack trace, `X-Correlation-ID` terlampir. | **Pass** | `EV-01`, `EV-02` |

---

## 3. Sanitized Evidence

### EV-01 — Output Automated PHPUnit (`php artisan test --filter=SecurityTest`)
```json
{"tool":"phpunit","result":"passed","tests":10,"passed":10,"assertions":82,"duration_ms":10830}
```
Seluruh 10 method pengujian di `tests/Feature/SecurityTest.php` lulus tanpa error (0 failed, 0 skipped).

### EV-02 — Output Live API Probe Tersanitasi (`php artisan serve`)
- **Login Mahasiswa A (`200 OK`):** Token disensor untuk bukti (`1|cc_***REDACTED***`), `data.user` tidak mengandung `password`, `remember_token`, atau `is_admin`.
- **Mass Assignment `PATCH /api/profile` (`422`):**
  ```json
  {"message":"The given data was invalid.","errors":{"role":["The role field cannot be modified."],"is_admin":["The is_admin field cannot be modified."]},"correlation_id":"578a0387-c058-40d0-805f-e9cffd887cd0"}
  ```
- **IDOR `GET /api/grades/2` (`403`):**
  ```json
  {"message":"You are not authorized to view this grade.","correlation_id":"f54e2b26-692d-4af5-befb-9d776a835c95"}
  ```

### EV-03 — Verifikasi Konfigurasi & Route List
- `php artisan route:list --path=api` menampilkan tepat **11 endpoint API** tanpa route debug/development yang terekspos.
- `config/hashing.php`: `driver = argon2id`; `config/session.php`: `secure = true`, `http_only = true`, `same_site = lax`.

---

## 4. Findings & Retest Log

| Finding ID | Severity | Deskripsi Temuan Awal | Root Cause & Perbaikan | Hasil Retest |
| :--- | :---: | :--- | :--- | :---: |
| **FND-01** | Informational | Default Laravel menggunakan `bcrypt` dan `SESSION_SECURE_COOKIE=null` serta belum membatasi `expiration` token Sanctum. | Diubah ke `argon2id` di `config/hashing.php`, `SESSION_SECURE_COOKIE=true` di `config/session.php`, dan `SANCTUM_TOKEN_EXPIRATION=120` di `config/sanctum.php`. | **Pass** (terverifikasi pada `TC-01`, `TC-07`) |
| **FND-02** | Informational | Default `bootstrap/app.php` dapat menampilkan detail exception saat `APP_DEBUG=true`. | Menambahkan custom JSON exception renderer di `bootstrap/app.php` yang selalu mengembalikan pesan tersanitasi + `correlation_id` tanpa `trace`/`file`/`line`. | **Pass** (terverifikasi pada `TC-12`) |
