# Dokumen Arsitektur & Threat Modeling Keamanan — CampusConnect API

> **Mata Kuliah:** Web Security Lanjut (Pertemuan 15 & Persiapan UAS Pertemuan 16)  
> **Sistem:** CampusConnect Backend REST API (Laravel 13 + Sanctum + PostgreSQL/MySQL)  
> **Standar Acuan:** OWASP ASVS 5.0.0, OWASP WSTG v4.2, OWASP API Security Top 10 (2023), NIST SP 800-218 (SSDF v1.1)  
> **Versi Dokumen:** 2.0 (Lengkap sesuai Paket Deliverable Modul Pertemuan 15)

---

## 1. Project Brief: Scope, Stakeholder, Asumsi, Aset & Klasifikasi Data

### 1.1 Tujuan & Stakeholder
**CampusConnect** adalah prototype backend REST API layanan akademik yang dirancang menggunakan prinsip *Security by Design* dan *Defense in Depth* untuk melindungi data profil, nilai akademik, dan dokumen privat mahasiswa.

| Aktor / Stakeholder | Kebutuhan Utama | Batas Kewenangan |
| :--- | :--- | :--- |
| **Mahasiswa** | Login/logout, melihat & memperbarui profil (`name`, `phone`), melihat nilai sendiri, mengunggah & mengunduh dokumen sendiri. | Dilarang membaca/mengubah nilai atau dokumen mahasiswa lain; dilarang mengubah `role`, `is_admin`, `status`, atau nilai. |
| **Dosen** | Login/logout, melihat & memperbarui nilai mahasiswa pada mata kuliah yang diampu saat periode input nilai aktif. | Dilarang melihat/mengubah nilai kelas dosen lain; dilarang mengubah nilai saat periode input ditutup (`is_grade_entry_open = false`). |
| **Administrator** | Mengawasi data akademik dan mengunduh dokumen untuk keperluan verifikasi administratif. | Akun istimewa dipisahkan (`role = admin`, `is_admin = true`), seluruh akses tercatat pada `audit_logs`. |

### 1.2 Ruang Lingkup (Scope), Asumsi & Batasan Proyek
- **Termasuk Scope (In-Scope):** Prototype backend REST API CampusConnect lokal/staging untuk 4 alur bisnis prioritas (Auth & Profil, Data Akademik & Nilai, Dokumen Akademik Privat, Audit Logging & DB), basis data dummy, konfigurasi keamanan framework, serta pengujian verifikasi otomatis (`SecurityTest.php`).
- **Di Luar Scope (Out-of-Scope):** Frontend SPA/mobile, modul Forum Diskusi, modul Document Importer eksternal (SSRF), infrastruktur jaringan/cloud produksi, pengujian penetrasi target eksternal, serta data mahasiswa nyata.
- **Asumsi:** Di lingkungan produksi, API dijalankan di belakang reverse proxy (Nginx/Cloudflare) yang menegakkan TLS 1.3 (HTTPS) dan manajemen secret eksternal.

### 1.3 Daftar Aset & Klasifikasi Data

| ID Aset | Nama Aset | Lokasi / Tabel | Klasifikasi Data | Aturan Penanganan |
| :--- | :--- | :--- | :--- | :--- |
| **AST-01** | Kredensial Pengguna (Password Hash Argon2id) | `users.password` | **Sangat Terbatas** | Hash `argon2id`, tidak pernah ditampilkan di response/log. |
| **AST-02** | Token API Sanctum, Session ID & `APP_KEY` | `personal_access_tokens`, `sessions`, `.env` | **Sangat Terbatas** | Token ter-hash SHA-256, expiry 120 menit, `.env` tidak masuk repo. |
| **AST-03** | Data Nilai Akademik Mahasiswa | `grades` (`score`, `letter_grade`, `notes`) | **Rahasia** | Isolasi via scoped query + `GradePolicy` + audit trail setiap mutasi. |
| **AST-04** | Dokumen Akademik Privat (KRS, Transkrip, Sertifikat) | `documents` + `storage/app/private/documents/` | **Rahasia** | Disimpan di private disk `local` dengan UUID; download wajib via `DocumentPolicy`. |
| **AST-05** | Data Profil & Atribut Hak Akses Pengguna | `users` (`name`, `email`, `phone`, `role`, `is_admin`, `status`) | **Rahasia** | Strict allowlist DTO (`ProfileUpdateDTO`) & `UserResource`. |
| **AST-06** | Log Audit Aktivitas Keamanan | `audit_logs` | **Internal** | Append-only, memuat `correlation_id`, bebas credential/token. |
| **AST-07** | Data Mata Kuliah & Periode Akademik | `courses`, `academic_periods` | **Internal** | Mengatur kepemilikan kelas dan status buka/tutup periode nilai. |
| **AST-08** | Endpoint Health Check | `/up` | **Publik** | Tidak mengandung PII maupun informasi sensitif internal. |

---

## 2. Security Requirements

| Requirement ID | Pernyataan Kebutuhan Keamanan | Kriteria Penerimaan Ringkas | Status Scope |
| :--- | :--- | :--- | :---: |
| **SEC-AUTH-01** | Password pengguna disimpan menggunakan algoritma hashing khusus password (`argon2id`). | Tidak ada plaintext password di DB; hash diawali `$argon2id$`. | In-Scope |
| **SEC-AUTH-02** | Logout mencabut token Sanctum dan menginvalidasi/meregenerasi session ID bila berbasis sesi. | Request menggunakan token lama setelah logout ditolak `401 Unauthorized`. | In-Scope |
| **SEC-ACC-01** | Mahasiswa hanya dapat membaca data nilai dan dokumen miliknya sendiri (anti-BOLA/IDOR). | Mahasiswa A yang meminta nilai/dokumen Mahasiswa B ditolak `403 Forbidden`. | In-Scope |
| **SEC-ACC-02** | Dosen hanya dapat mengubah nilai pada mata kuliah yang diampu dan saat periode input nilai aktif. | Perubahan di luar kelas sendiri atau saat `is_grade_entry_open = false` ditolak `403 Forbidden`. | In-Scope |
| **SEC-API-01** | Endpoint profil menggunakan Request DTO allowlist (`name`, `phone`) dan Response DTO (`UserResource`). | Field `role`, `is_admin`, `status` ditolak `422`; `password` & `remember_token` tidak muncul di JSON. | In-Scope |
| **SEC-IN-01** | Seluruh akses basis data menggunakan Eloquent / parameterized query. | Tidak ada string concatenation SQL pada repository/service/controller. | In-Scope |
| **SEC-FILE-01** | Upload memvalidasi ekstensi, MIME type (`fileinfo`), dan ukuran ≤ 2 MB; file disimpan dengan UUID di private disk `local` dan diunduh lewat Policy. | File `.php` ditolak `422`; file valid tidak berada di `public/`; download lintas user ditolak `403`. | In-Scope |
| **SEC-LOG-01** | Setiap perubahan nilai, login/logout, update profil, dan akses dokumen menghasilkan audit event dengan `correlation_id` tanpa credential/token. | Record `audit_logs` lengkap (`actor_id`, `action`, `object_type`, `object_id`, `old_value`, `new_value`, `correlation_id`, `created_at`) dan bebas secret. | In-Scope |
| **SEC-CFG-01** | API menerapkan rate limiting (`throttle`), security headers, dan menyembunyikan stack trace pada error JSON. | Error `404/403/422/500` tidak memuat `trace`, `file`, `line`, atau detail SQL; header `X-Content-Type-Options: nosniff` aktif. | In-Scope |
| **SEC-XSS-01** | Konten teks forum dirender aman tanpa eksekusi HTML aktif. | *Not Applicable* — modul Forum UI berada di luar scope prototype REST API ini. | Not Applicable |
| **SEC-SSRF-01** | Fitur Document Importer URL membatasi tujuan dengan allowlist & egress control. | *Not Applicable* — fitur outbound URL importer tidak diimplementasikan pada prototype untuk meminimalkan *attack surface*. | Not Applicable |

---

## 3. Architecture Package: Context Diagram, DFD & Trust Boundaries

### 3.1 System Context Diagram

```mermaid
flowchart TB
    STD["Mahasiswa (Web / Mobile Client)"]
    LEC["Dosen (Web / Mobile Client)"]
    ADM["Administrator Akademik"]
    SYS["CampusConnect Secure REST API (Laravel 13 + Sanctum)"]
    DB[("PostgreSQL / MySQL Database")]
    STG[("Private Local File Storage")]

    STD -- "Login, Profil, Lihat Nilai, Upload/Download Dokumen (HTTPS/JSON)" --> SYS
    LEC -- "Login, Lihat & Update Nilai Kelas Diampu (HTTPS/JSON)" --> SYS
    ADM -- "Audit & Download Dokumen Berwenang (HTTPS/JSON)" --> SYS
    SYS -- "Eloquent Parameterized SQL" --> DB
    SYS -- "Private UUID File I/O" --> STG
```

### 3.2 Data Flow Diagram (DFD Level 1) & Trust Boundaries

```mermaid
flowchart LR
    subgraph TB1["TB1: Untrusted Network (Client Zone)"]
        U_STD["Mahasiswa (Client)"]
        U_LEC["Dosen (Client)"]
        U_ADM["Admin Akademik (Client)"]
    end

    subgraph TB2["TB2: Application Zone (Laravel REST API)"]
        MW["1.0 Middleware (Throttle, SecurityHeaders, Correlation-ID, auth:sanctum)"]
        REQ["2.0 Form Requests + DTO Allowlist (Login, UpdateProfile, UpdateGrade, UploadDocument)"]
        PEP["3.0 Controllers / PEP (Auth, Profile, Grade, Document)"]
        PDP["4.0 Policies / PDP (GradePolicy, DocumentPolicy)"]
        SVC["5.0 Services (Auth, Profile, Grade, Document, AuditLogger)"]
        REPO["6.0 Scoped Query Repositories (Eloquent Parameterized)"]
    end

    subgraph TB3["TB3: Protected Data & Storage Zone"]
        DB[("D1: PostgreSQL / MySQL (users, courses, academic_periods, grades, documents, audit_logs)")]
        FS[("D2: Private Local Storage (storage/app/private/documents/UUID)")]
    end

    U_STD -- "HTTPS + Bearer Token" --> MW
    U_LEC -- "HTTPS + Bearer Token" --> MW
    U_ADM -- "HTTPS + Bearer Token" --> MW

    MW --> REQ
    REQ --> PEP
    PEP -- "Gate::authorize()" --> PDP
    PEP --> SVC
    SVC --> REPO
    SVC -- "Append-only Sanitized Audit" --> DB
    REPO -- "Parameterized Queries" --> DB
    SVC -- "UUID Stream Read/Write" --> FS
```

**Penjelasan Trust Boundaries:**
- **TB1 → TB2:** Seluruh request eksternal dianggap *untrusted*; wajib melewati `throttle`, `auth:sanctum`, validasi `FormRequest`, dan pemetaan eksplisit ke `readonly DTO`.
- **TB2 → TB3:** Hanya diakses oleh `Repository` (scoped Eloquent query) dan `DocumentService` (`Storage::disk('local')` di luar webroot `public/`).

---

## 4. Threat Register (Format Lampiran A — STRIDE + Risk Rating)

Skala risiko mengikuti **Modul Pertemuan 15 (Bab 6.3)** dengan `Likelihood (L: 1–5)` × `Impact (I: 1–5)`:
- **1–4:** Rendah | **5–9:** Sedang | **10–16:** Tinggi | **17–25:** Kritis

| Threat ID | Aset / Komponen | Skenario Ancaman | STRIDE | L | I | Skor (L×I) | Kategori | Respons / Kontrol Mitigasi | Owner | Status |
| :--- | :--- | :--- | :--- | :---: | :---: | :---: | :---: | :--- | :--- | :---: |
| **TH-01** | AST-01, AST-02 / `AuthController` | Brute-force login atau pemakaian ulang token setelah logout. | Spoofing | 4 | 5 | **20** | Kritis | Mitigate: `throttle:auth` (5/m), hash `argon2id`, Sanctum token expiry 120m, revoke token & invalidate session saat logout. | Security Lead | Mitigated |
| **TH-02** | AST-05 / `ProfileController` | Mass Assignment (`role: admin`, `is_admin: true`, `status: suspended`) pada `PATCH /api/profile`. | Elevation of Privilege | 4 | 5 | **20** | Kritis | Mitigate: `UpdateProfileRequest` (`prohibited`), `ProfileUpdateDTO` (allowlist `name`, `phone`), `User::$fillable`. | App Developer | Mitigated |
| **TH-03** | AST-03, AST-04 / `GradeController`, `DocumentController` | BOLA/IDOR: Mahasiswa A mengakses nilai atau mengunduh dokumen milik Mahasiswa B. | Information Disclosure | 5 | 4 | **20** | Kritis | Mitigate: Defense-in-Depth via Scoped Query (`GradeRepository`, `DocumentRepository`) + PEP/PDP (`GradePolicy`, `DocumentPolicy`). | Architect / Dev | Mitigated |
| **TH-04** | AST-03 / `GradeController` | Dosen A mengubah nilai kelas Dosen B atau mengubah nilai saat periode input tertutup. | Tampering | 4 | 5 | **20** | Kritis | Mitigate: `GradePolicy::update()` memverifikasi peran dosen, `course.lecturer_id === auth()->id()`, dan `period.is_grade_entry_open === true`. | App Developer | Mitigated |
| **TH-05** | AST-04 / `DocumentController` | Unrestricted File Upload (`.php`/polyglot) atau direct URL guessing ke berkas privat. | Tampering / EoP | 3 | 5 | **15** | Tinggi | Mitigate: Validasi ekstensi + real MIME (`fileinfo`) + maks 2 MB; simpan UUID di private disk `local`; download via Policy + `nosniff`. | App Developer | Mitigated |
| **TH-06** | AST-03, AST-06 / `AuditLogger` | Repudiation perubahan nilai atau kebocoran password/token ke tabel `audit_logs`. | Repudiation | 3 | 4 | **12** | Tinggi | Mitigate: `AuditLogger` mencatat mutasi dalam DB transaction beserta `correlation_id`, dengan sanitasi rekursif key sensitif. | Security Lead | Mitigated |
| **TH-07** | AST-01, AST-02 / Exception Handler & Resources | Kebocoran `password`/`remember_token` pada JSON atau stack trace & SQL error saat exception. | Information Disclosure | 3 | 4 | **12** | Tinggi | Mitigate: `UserResource` & `DocumentResource` allowlist + custom JSON exception renderer di `bootstrap/app.php`. | App Developer | Mitigated |
| **TH-08** | AST-04, AST-07 / API Routes | Flooding API atau upload berulang untuk menghabiskan CPU/storage server. | Denial of Service | 3 | 3 | **9** | Sedang | Mitigate: Named rate limiter `throttle:api` (60/m), `throttle:upload` (10/m), dan batas ukuran file 2 MB. | Security Lead | Mitigated |

---

## 5. Security Control & Traceability Matrix

| Requirement ID | Threat ID | Komponen / Kontrol | Test Case | Evidence | Status |
| :--- | :--- | :--- | :--- | :--- | :---: |
| **SEC-AUTH-01, SEC-AUTH-02** | TH-01 | `AuthController`, `AuthService`, `config/hashing.php`, `config/sanctum.php`, `throttle:auth` | `TC-01`, `TC-02` | `SecurityTest::test_login_uses_argon2id_user_resource_hides_secrets_and_logout_revokes_token` | **Pass** |
| **SEC-API-01** | TH-02, TH-07 | `UpdateProfileRequest`, `ProfileUpdateDTO`, `User::$fillable`, `UserResource` | `TC-05` | `SecurityTest::test_mass_assignment_of_privileged_fields_on_profile_update_is_rejected` | **Pass** |
| **SEC-ACC-01** | TH-03 | `GradeController`, `GradePolicy::view`, `GradeRepository::listScopedForUser` | `TC-03` | `SecurityTest::test_student_a_cannot_access_student_b_grades` | **Pass** |
| **SEC-ACC-02** | TH-04 | `GradeController::update`, `GradePolicy::update`, `UpdateGradeRequest`, `GradeUpdateDTO` | `TC-04`, `TC-04B` | `SecurityTest::test_lecturer_a_cannot_update_grade_in_lecturer_b_course`, `test_lecturer_cannot_update_grade_when_academic_period_is_closed` | **Pass** |
| **SEC-LOG-01** | TH-06 | `AuditLogger`, `GradeService::updateGrade`, `SecurityHeadersMiddleware` | `TC-04C` | `SecurityTest::test_lecturer_can_update_own_course_grade_when_period_open_and_audit_log_is_recorded_without_secrets` | **Pass** |
| **SEC-FILE-01** | TH-05, TH-03 | `UploadDocumentRequest`, `DocumentService`, `DocumentPolicy`, disk `local` | `TC-08`, `TC-09` | `SecurityTest::test_upload_disallowed_file_extension_php_is_rejected`, `test_valid_document_upload_stored_with_uuid_on_private_local_disk_and_downloadable_by_owner_and_admin`, `test_student_a_cannot_access_or_download_student_b_documents` | **Pass** |
| **SEC-CFG-01** | TH-07, TH-08 | `bootstrap/app.php`, `SecurityHeadersMiddleware`, `AppServiceProvider` rate limiters | `TC-11`, `TC-12` | `SecurityTest::test_api_error_response_hides_stack_trace` + verifikasi header & `route:list` | **Pass** |
| **SEC-IN-01** | TH-03, TH-04 | Seluruh Repository & Model (Eloquent ORM / parameterized bindings) | Code Review | Audit seluruh file `app/Repositories/*.php` (0 raw SQL concatenation) | **Pass** |
| **SEC-XSS-01** | — | Forum UI tidak ada dalam prototype REST API | `TC-06` | Di luar scope prototype (didokumentasikan di `01-verification-package.md`) | **Not Applicable** |
| **SEC-SSRF-01** | — | Document Importer URL tidak ada dalam prototype | `TC-10` | Di luar scope prototype untuk *Minimize Attack Surface* | **Not Applicable** |

---

## 6. Architecture Decision Records (Format Lampiran C)

### ADR-001 — Pemilihan Autentikasi dengan Laravel Sanctum & Hardened Session Cookie
| Elemen | Isian |
| :--- | :--- |
| **ADR ID / Judul** | ADR-001 / Pemilihan Laravel Sanctum Bearer Token + Hardened Session Cookie + Argon2id |
| **Status** | Accepted |
| **Konteks dan masalah** | CampusConnect melayani klien web dan mobile via REST API. Diperlukan mekanisme autentikasi yang mendukung pencabutan sesi instan saat logout, proteksi brute-force, serta penyimpanan password yang tahan terhadap serangan GPU/ASIC. |
| **Ancaman / requirement terkait** | TH-01 / SEC-AUTH-01, SEC-AUTH-02 |
| **Alternatif yang dipertimbangkan** | (1) Stateless JWT murni (`tymon/jwt-auth`): ditolak karena tidak mendukung pencabutan token instan tanpa mekanisme blacklist tambahan. (2) Basic Auth: ditolak karena mengirim kredensial pada setiap request. |
| **Keputusan** | Menggunakan **Laravel Sanctum** dengan personal access token ber-prefix `cc_`, masa berlaku 120 menit (`SANCTUM_TOKEN_EXPIRATION`), hashing password **Argon2id**, serta konfigurasi cookie sesi yang dikeraskan (`HttpOnly=true`, `Secure=true`, `SameSite=lax`, `encrypt=true`) bila dipakai klien stateful SPA. |
| **Konsekuensi positif/negatif** | (+) Pencabutan token saat logout berlaku instan dan token di DB disimpan ter-hash SHA-256. (−) Setiap request terautentikasi memerlukan satu lookup ringan pada tabel `personal_access_tokens`. |
| **Risiko sisa dan kontrol** | MFA untuk akun admin belum diaktifkan pada prototype (dicatat di `02-risk-acceptance-and-residual-risk.md` sebagai risiko sisa dengan rencana implementasi TOTP sebelum produksi). |
| **Owner / tanggal review** | Security Lead / 2026-12-27 |

### ADR-002 — Penyimpanan Dokumen Akademik di Private Local Storage dengan Nama UUID
| Elemen | Isian |
| :--- | :--- |
| **ADR ID / Judul** | ADR-002 / Private File Storage Berbasis UUID di Disk `local` (di luar `public/`) |
| **Status** | Accepted |
| **Konteks dan masalah** | Mahasiswa mengunggah dokumen rahasia (`pdf`, `jpg`, `png`). Penyimpanan di direktori publik atau memakai nama file asli rentan terhadap *direct URL guessing*, *path traversal*, dan eksekusi skrip. |
| **Ancaman / requirement terkait** | TH-03, TH-05 / SEC-FILE-01 |
| **Alternatif yang dipertimbangkan** | (1) Disk `public` (`storage/app/public` via symlink): ditolak karena file dapat diakses langsung via URL tanpa pemeriksaan otorisasi. (2) Amazon S3 presigned URL: belum diperlukan untuk prototype lokal, namun arsitektur Flysystem Laravel memudahkan migrasi ke S3 privat di produksi. |
| **Keputusan** | Seluruh berkas divalidasi ekstensi + real MIME type (`fileinfo`) + maks 2 MB, diberi nama ulang **UUID v4**, disimpan di disk **`local`** (`storage/app/private/documents/`), dan hanya dapat diunduh melalui `GET /api/documents/{document}/download` yang melewati `DocumentPolicy` dengan header `X-Content-Type-Options: nosniff`. |
| **Konsekuensi positif/negatif** | (+) Memutus akses langsung dari web server dan memastikan *complete mediation* pada setiap download. (−) Streaming file melalui PHP menambah sedikit beban I/O dibanding static web server. |
| **Risiko sisa dan kontrol** | Pemindaian antivirus/malware (mis. ClamAV) belum terpasang pada prototype; dimitigasi sementara oleh validasi MIME/ekstensi ketat dan `nosniff`, serta dicatat di dokumen Risiko Sisa. |
| **Owner / tanggal review** | Architect & App Developer / 2026-12-27 |

### ADR-003 — Otorisasi Berlapis menggunakan Policy (PEP/PDP) dan Scoped Query Repository
| Elemen | Isian |
| :--- | :--- |
| **ADR ID / Judul** | ADR-003 / Defense-in-Depth Authorization dengan Policy (PEP/PDP) & Scoped Query Repository |
| **Status** | Accepted |
| **Konteks dan masalah** | Kerentanan BOLA/IDOR (OWASP API1:2023) kerap terjadi apabila pemeriksaan kepemilikan objek hanya dilakukan di satu titik atau terlupa pada endpoint daftar (*collection*). |
| **Ancaman / requirement terkait** | TH-03, TH-04 / SEC-ACC-01, SEC-ACC-02, SEC-IN-01 |
| **Alternatif yang dipertimbangkan** | (1) Pengecekan role hanya di Middleware route: ditolak karena tidak dapat memeriksa kepemilikan objek (`student_id`, `course.lecturer_id`) maupun kondisi bisnis (`is_grade_entry_open`). (2) Inline `if` di Controller: ditolak karena rawan inkonsistensi dan sulit diuji. |
| **Keputusan** | Memisahkan **PEP** di Controller (`Gate::authorize`), **PDP** di `GradePolicy` & `DocumentPolicy`, serta **Scoped Query** di `GradeRepository` & `DocumentRepository` menggunakan Eloquent parameterized query. |
| **Konsekuensi positif/negatif** | (+) Aturan akses terpusat, konsisten, dan mudah diuji secara otomatis; kegagalan satu lapisan tetap dibatasi lapisan lainnya. (−) Jumlah kelas bertambah karena pemisahan layer Controller–Request–DTO–Policy–Service–Repository. |
| **Risiko sisa dan kontrol** | Endpoint baru di masa depan wajib didaftarkan Policy-nya (*secure by default* melalui review PR & penambahan test case di `SecurityTest.php`). |
| **Owner / tanggal review** | Architect / 2026-12-27 |
