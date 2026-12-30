# LAPORAN ARSITEKTUR KEAMANAN & PROTOTYPE APLIKASI WEB CAMPUSCONNECT

---

## 1. Identitas Proyek

| Komponen | Keterangan |
| :--- | :--- |
| **Judul Proyek** | Laporan Arsitektur Keamanan & Prototype Aplikasi Web CampusConnect |
| **Mata Kuliah** | Web Security Lanjut (Pertemuan 15 — Persiapan UAS Pertemuan 16) |
| **Nama Mahasiswa** | `[Isi Nama Lengkap Anda]` |
| **NIM** | `[Isi NIM Anda]` |
| **Kelompok / Kelas** | `[Isi Nomor Kelompok / Kelas]` |
| **Dosen Pengampu** | `[Isi Nama Dosen Pengampu]` |
| **Stack Teknologi** | Laravel 13 (PHP 8.3), Laravel Sanctum 4, PostgreSQL / MySQL (SQLite `:memory:` untuk pengujian) |
| **Standar Acuan** | OWASP ASVS 5.0.0, OWASP WSTG v4.2, OWASP API Security Top 10 (2023), NIST SP 800-218 (SSDF v1.1) |

### Ringkasan 4 Alur Bisnis Prioritas
Prototype backend REST API **CampusConnect** dirancang menggunakan pendekatan *Security by Design* dan *Defense in Depth* untuk mengimplementasikan empat alur bisnis prioritas:

1. **Autentikasi & Manajemen Profil (`AuthController`, `ProfileController`)** — Login dan logout dengan Laravel Sanctum (token berbatas waktu 120 menit + pencabutan token & invalidasi sesi saat logout), password hashing **Argon2id**, proteksi *Mass Assignment* via `UpdateProfileRequest` & `ProfileUpdateDTO` (allowlist `name` dan `phone`), serta penyaringan respons melalui `UserResource`.
2. **Data Akademik & Penilaian (`GradeController`, `GradePolicy`, `GradeService`)** — Isolasi akses nilai mahasiswa dengan *scoped query* dan *object-level authorization*, pembatasan pengubahan nilai khusus dosen pengampu pada periode aktif (`is_grade_entry_open = true`), serta pencatatan seluruh mutasi ke `audit_logs` melalui `AuditLogger`.
3. **Dokumen Akademik Privat (`DocumentController`, `DocumentPolicy`, `DocumentService`)** — Validasi ketat ekstensi dan real MIME type (`pdf`, `jpg`, `png`, maksimal 2 MB), penyimpanan berkas menggunakan nama **UUID** di private disk `local` (`storage/app/private/`), dan pengunduhan yang seluruhnya melewati pemeriksaan `DocumentPolicy`.
4. **API Hardening & Persistensi Aman** — Pembatasan laju request (*rate limiting*) berbasis `throttle`, penyembunyian *stack trace* pada exception handler JSON, penerapan security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Cache-Control`, `X-Correlation-ID`), serta penggunaan Eloquent/parameterized query sepenuhnya tanpa string concatenation SQL.

---

## 2. Scope, Daftar Aset, dan Klasifikasi Data

### 2.1 Ruang Lingkup (*Scope*) & Batasan Proyek
Penetapan ruang lingkup memastikan pengembangan dan verifikasi keamanan berfokus pada komponen yang dimiliki proyek serta menggunakan data uji yang aman.

| Termasuk Scope (*In-Scope*) | Di Luar Scope (*Out-of-Scope*) |
| :--- | :--- |
| Prototype backend REST API CampusConnect lokal/staging pada 4 alur prioritas. | Aplikasi frontend SPA/mobile, modul Forum Diskusi UI, dan modul Document Importer URL eksternal. |
| Basis data dummy (`users`, `courses`, `academic_periods`, `grades`, `documents`, `audit_logs`) & `DatabaseSeeder`. | Sistem akademik produksi, akun pengguna nyata, dan data pribadi mahasiswa asli. |
| Konfigurasi keamanan Laravel, Sanctum, hashing, rate limiting, exception hardening, dan automated feature tests (`SecurityTest.php`). | Pengujian penetrasi target eksternal, *Denial-of-Service* berskala jaringan, dan konfigurasi infrastruktur cloud produksi. |

### 2.2 Stakeholder & Batas Kewenangan
- **Mahasiswa:** Hanya berwenang mengelola profil sendiri (`name`, `phone`), membaca nilai miliknya sendiri, serta mengunggah/mengunduh dokumen pribadinya.
- **Dosen:** Hanya berwenang melihat dan mengubah nilai mahasiswa pada mata kuliah yang diampu (`course.lecturer_id === auth()->id()`) selama periode input nilai dibuka (`is_grade_entry_open === true`).
- **Administrator:** Berwenang mengawasi data akademik dan mengunduh dokumen untuk kebutuhan administratif; akun dipisahkan melalui `role = admin` dan `is_admin = true`.

### 2.3 Daftar Aset & Klasifikasi Data

| ID Aset | Nama Aset | Lokasi / Tabel | Klasifikasi Data | Aturan Penanganan |
| :--- | :--- | :--- | :--- | :--- |
| **AST-01** | Kredensial Pengguna (Password Hash Argon2id) | `users.password` | **Sangat Terbatas** | Hashing `argon2id` via `Hash::make()`; dilarang tampil di response maupun log. |
| **AST-02** | Token API Sanctum, Session ID, dan `APP_KEY` | `personal_access_tokens`, `sessions`, `.env` | **Sangat Terbatas** | Token disimpan ter-hash SHA-256, expiry 120 menit; `.env` tidak di-commit ke repository. |
| **AST-03** | Data Nilai Akademik Mahasiswa | `grades` (`score`, `letter_grade`, `notes`) | **Rahasia** | Isolasi akses via scoped query + `GradePolicy`; setiap perubahan dicatat di `audit_logs`. |
| **AST-04** | Dokumen Akademik Privat (KRS, Transkrip, Sertifikat) | `documents` + `storage/app/private/documents/` | **Rahasia** | Disimpan di private disk `local` dengan nama UUID; download wajib melewati `DocumentPolicy`. |
| **AST-05** | Data Profil & Atribut Hak Akses Pengguna | `users` (`name`, `email`, `phone`, `role`, `is_admin`, `status`) | **Rahasia** | Pembaruan dibatasi allowlist `ProfileUpdateDTO`; respons disaring `UserResource`. |
| **AST-06** | Log Audit Aktivitas Keamanan | `audit_logs` | **Internal** | Bersifat *append-only*, memuat `correlation_id`, dan disanitasi dari kredensial/token. |
| **AST-07** | Data Mata Kuliah & Periode Akademik | `courses`, `academic_periods` | **Internal** | Mengatur kepemilikan kelas dosen dan status buka/tutup periode input nilai. |
| **AST-08** | Endpoint Health Check | `/up` | **Publik** | Tidak mengandung PII maupun detail internal aplikasi. |

---

## 3. Arsitektur Keamanan & Threat Modeling

### 3.1 Arsitektur Berlapis (*Layered Security Architecture*)
CampusConnect menerapkan arsitektur *monolith modular* dengan pemisahan tanggung jawab keamanan yang jelas di setiap lapisan:

1. **Middleware Layer (`SecurityHeadersMiddleware`, `throttle`, `auth:sanctum`):** Titik masuk pertama yang menegakkan autentikasi token, *rate limiting* (`auth`, `api`, `upload`), pelacakan `X-Correlation-ID`, serta header keamanan HTTP.
2. **Form Request & Request DTO (`app/Http/Requests/`, `app/DTO/`):** Memvalidasi tipe, rentang, format, ekstensi/MIME file, dan memetakan hanya field yang diizinkan ke objek `readonly DTO` agar *Mass Assignment* dicegah sebelum menyentuh logika bisnis.
3. **Controller sebagai Policy Enforcement Point / PEP (`app/Http/Controllers/Api/`):** Mencegat setiap permintaan dan wajib memanggil `Gate::authorize(...)` sebelum memproses resource.
4. **Policy sebagai Policy Decision Point / PDP (`app/Policies/GradePolicy.php`, `DocumentPolicy.php`):** Mengevaluasi kombinasi peran (*RBAC*), kepemilikan objek (*object-level*), dan konteks bisnis (*ABAC*, seperti status periode input nilai).
5. **Service Layer (`app/Services/`):** Menjalankan aturan bisnis di dalam transaksi basis data (`DB::transaction`) dan memanggil `AuditLogger` untuk merekam jejak audit yang telah disanitasi.
6. **Repository / Scoped Query (`app/Repositories/`):** Membatasi cakupan query langsung pada lapisan akses data menggunakan Eloquent parameterized query (`where('student_id', ...)` / `where('user_id', ...)`).
7. **Response DTO / API Resource (`app/Http/Resources/`):** Menjamin hanya atribut yang aman yang diserialisasi ke JSON.
8. **Database & Private Storage:** PostgreSQL/MySQL untuk data relasional dan disk `local` (`storage/app/private/`) di luar direktori `public/` untuk penyimpanan file rahasia.

### 3.2 Diagram DFD & Trust Boundaries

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
- **TB1 → TB2 (Client ke API Application):** Seluruh input dianggap tidak tepercaya (*untrusted*), sehingga wajib melewati pembatasan laju (`throttle`), verifikasi identitas (`auth:sanctum`), validasi ketat (`FormRequest`), dan pemetaan `DTO`.
- **TB2 → TB3 (Application ke Database & Private Storage):** Akses data hanya dilakukan melalui `Repository` dengan query ter-parameterisasi serta `DocumentService` ke direktori privat yang tidak dapat diakses langsung melalui URL web server.

### 3.3 Threat Register (STRIDE + Risk Rating)
Penilaian risiko menggunakan skala **Likelihood (L: 1–5)** × **Impact (I: 1–5)**:
- **1–4:** Rendah | **5–9:** Sedang | **10–16:** Tinggi | **17–25:** Kritis

| Threat ID | Aset / Komponen | Skenario Ancaman | STRIDE | L | I | Skor (L×I) | Kategori | Kontrol Mitigasi | Owner | Status |
| :--- | :--- | :--- | :--- | :---: | :---: | :---: | :---: | :--- | :--- | :---: |
| **TH-01** | AST-01, AST-02 / `AuthController` | Brute-force login atau penggunaan ulang token setelah logout. | Spoofing | 4 | 5 | **20** | Kritis | `throttle:auth` (5/m), hash `argon2id`, Sanctum expiry 120m, revoke token & invalidate session saat logout. | Security Lead | Mitigated |
| **TH-02** | AST-05 / `ProfileController` | Mass Assignment (`role: admin`, `is_admin: true`, `status: suspended`) pada `PATCH /api/profile`. | Elevation of Privilege | 4 | 5 | **20** | Kritis | `UpdateProfileRequest` (`prohibited`), `ProfileUpdateDTO` (allowlist `name`, `phone`), dan `User::$fillable`. | App Developer | Mitigated |
| **TH-03** | AST-03, AST-04 / `GradeController`, `DocumentController` | BOLA/IDOR: Mahasiswa A membaca nilai atau mengunduh dokumen milik Mahasiswa B. | Information Disclosure | 5 | 4 | **20** | Kritis | Defense-in-Depth via Scoped Query (`GradeRepository`, `DocumentRepository`) + `GradePolicy` & `DocumentPolicy`. | Architect / Dev | Mitigated |
| **TH-04** | AST-03 / `GradeController` | Dosen A mengubah nilai di kelas Dosen B atau mengubah nilai saat periode input ditutup. | Tampering | 4 | 5 | **20** | Kritis | `GradePolicy::update()` memverifikasi peran dosen, `course.lecturer_id === auth()->id()`, dan `period.is_grade_entry_open === true`. | App Developer | Mitigated |
| **TH-05** | AST-04 / `DocumentController` | Unrestricted File Upload (`.php`) atau penebakan URL file privat. | Tampering / EoP | 3 | 5 | **15** | Tinggi | Validasi ekstensi + real MIME (`fileinfo`) + maks 2 MB; simpan UUID di disk `local`; download via Policy + `nosniff`. | App Developer | Mitigated |
| **TH-06** | AST-03, AST-06 / `AuditLogger` | Repudiation perubahan nilai atau kebocoran password/token ke `audit_logs`. | Repudiation | 3 | 4 | **12** | Tinggi | `AuditLogger` mencatat mutasi dalam transaksi DB + `correlation_id`, dengan sanitasi rekursif key sensitif. | Security Lead | Mitigated |
| **TH-07** | AST-01, AST-02 / Exception Handler & Resources | Kebocoran `password`/`remember_token` pada JSON atau *stack trace* & pesan SQL saat error. | Information Disclosure | 3 | 4 | **12** | Tinggi | `UserResource` & `DocumentResource` allowlist + custom JSON exception renderer di `bootstrap/app.php`. | App Developer | Mitigated |
| **TH-08** | AST-04, AST-07 / API Routes | Flooding request API atau upload berulang untuk menghabiskan sumber daya server. | Denial of Service | 3 | 3 | **9** | Sedang | Rate limiter `throttle:api` (60/m), `throttle:upload` (10/m), dan batas ukuran upload 2 MB. | Security Lead | Mitigated |

---

## 4. Architecture Decision Record (ADR)

### ADR-001 — Pemilihan Autentikasi dengan Laravel Sanctum, Hardened Session Cookie, dan Argon2id
- **Status:** Accepted
- **Konteks & Masalah:** CampusConnect merupakan REST API untuk klien web dan mobile yang membutuhkan pencabutan sesi instan (*immediate revocation*) saat logout serta penyimpanan kredensial yang tahan terhadap serangan *offline cracking*.
- **Ancaman / Requirement Terkait:** `TH-01` / `SEC-AUTH-01`, `SEC-AUTH-02`.
- **Alternatif yang Dipertimbangkan:** (1) Stateless JWT murni — ditolak karena sulit mencabut token sebelum kedaluwarsa tanpa blacklist tambahan. (2) HTTP Basic Auth — ditolak karena mengirim kredensial di setiap request.
- **Keputusan:** Menggunakan **Laravel Sanctum** dengan personal access token ber-prefix `cc_` dan masa berlaku 120 menit (`SANCTUM_TOKEN_EXPIRATION`), hashing password **Argon2id**, serta konfigurasi cookie sesi yang dikeraskan (`HttpOnly=true`, `Secure=true`, `SameSite=lax`, `encrypt=true`) untuk dukungan SPA stateful.
- **Konsekuensi:** (+) Token ter-hash SHA-256 di database dan dapat langsung dicabut saat logout. (−) Setiap request terautentikasi memerlukan satu lookup tabel `personal_access_tokens`.
- **Risiko Sisa & Kontrol:** MFA untuk akun istimewa belum diaktifkan pada prototype; dicatat pada bagian *Residual Risk* untuk ditambahkan sebelum produksi.

### ADR-002 — Penyimpanan Dokumen Akademik di Private Local Storage dengan Nama UUID
- **Status:** Accepted
- **Konteks & Masalah:** Dokumen mahasiswa (`pdf`, `jpg`, `png`) bersifat rahasia. Menyimpan file di direktori publik (`public/`) atau memakai nama asli rentan terhadap *direct URL access*, *path traversal*, dan eksekusi skrip.
- **Ancaman / Requirement Terkait:** `TH-03`, `TH-05` / `SEC-FILE-01`.
- **Alternatif yang Dipertimbangkan:** (1) Disk `public` (`storage/app/public` via symlink) — ditolak karena dapat diakses langsung tanpa otorisasi. (2) S3 Presigned URL — belum diperlukan untuk prototype lokal, namun abstraksi Flysystem memudahkan migrasi di masa depan.
- **Keputusan:** Menyimpan seluruh dokumen di disk **`local`** (`storage/app/private/documents/`) di luar webroot `public/`, mengganti nama berkas dengan **UUID v4**, dan memaksa setiap pengunduhan melalui `GET /api/documents/{document}/download` yang dilindungi `DocumentPolicy` dengan header `X-Content-Type-Options: nosniff`.
- **Konsekuensi:** (+) Menjamin *complete mediation* pada setiap unduhan dan menghilangkan akses publik langsung. (−) Streaming file lewat PHP sedikit menambah beban I/O dibanding static file server.
- **Risiko Sisa & Kontrol:** Pemindaian antivirus otomatis belum terintegrasi; dimitigasi sementara melalui validasi MIME ketat dan batas ukuran 2 MB.

### ADR-003 — Otorisasi Berlapis Menggunakan Policy (PEP/PDP), Scoped Query, dan Strict DTO
- **Status:** Accepted
- **Konteks & Masalah:** Kerentanan BOLA/IDOR (OWASP API1:2023) dan Mass Assignment (OWASP API3:2023) sering terjadi bila pengecekan akses hanya dilakukan di satu titik atau binding model menerima seluruh input request.
- **Ancaman / Requirement Terkait:** `TH-02`, `TH-03`, `TH-04` / `SEC-ACC-01`, `SEC-ACC-02`, `SEC-API-01`, `SEC-IN-01`.
- **Alternatif yang Dipertimbangkan:** (1) Pengecekan peran hanya di Middleware — ditolak karena tidak mampu memverifikasi kepemilikan objek maupun status periode akademik. (2) Pengecekan `if` tersebar di Controller — ditolak karena rawan inkonsistensi.
- **Keputusan:** Menerapkan pemisahan **PEP** di Controller (`Gate::authorize`), **PDP** di `GradePolicy` & `DocumentPolicy`, **Scoped Query** berbasis Eloquent di `GradeRepository` & `DocumentRepository`, serta **Request/Response DTO** (`ProfileUpdateDTO`, `UserResource`).
- **Konsekuensi:** (+) Kontrol akses konsisten, berlapis (*Defense in Depth*), dan mudah diverifikasi melalui automated test. (−) Jumlah berkas kelas bertambah namun struktur kode lebih terawat.
- **Risiko Sisa & Kontrol:** Setiap penambahan endpoint baru wajib disertai Policy dan test case di `SecurityTest.php`.

---

## 5. Security Requirements & Traceability Matrix

| Requirement ID | Deskripsi Singkat Kebutuhan | Threat ID | Komponen / File Kode | Test Case (`SecurityTest.php`) | Evidence | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: |
| **SEC-AUTH-01** | Password disimpan menggunakan hash `argon2id` dan tidak muncul di respons API. | TH-01, TH-07 | `config/hashing.php`, `AuthService.php`, `UserResource.php` | `test_login_uses_argon2id_user_resource_hides_secrets_and_logout_revokes_token` | Output PHPUnit + JSON login | **Pass** |
| **SEC-AUTH-02** | Logout mencabut token Sanctum & menginvalidasi sesi; cookie memakai `HttpOnly`, `Secure`, `SameSite=lax`. | TH-01 | `AuthController.php`, `AuthService.php`, `config/session.php` | `test_login_uses_argon2id_user_resource_hides_secrets_and_logout_revokes_token` | Request token lama → `401` | **Pass** |
| **SEC-API-01** | Update profil hanya menerima `name` & `phone`; menolak `role`, `is_admin`, `status`. | TH-02 | `UpdateProfileRequest.php`, `ProfileUpdateDTO.php`, `User.php` | `test_mass_assignment_of_privileged_fields_on_profile_update_is_rejected` | Respons `422` & DB tidak berubah | **Pass** |
| **SEC-ACC-01** | Mahasiswa hanya dapat membaca nilai & dokumen miliknya sendiri (anti-BOLA/IDOR). | TH-03 | `GradeController.php`, `GradePolicy.php`, `GradeRepository.php`, `DocumentPolicy.php`, `DocumentRepository.php` | `test_student_a_cannot_access_student_b_grades`, `test_student_a_cannot_access_or_download_student_b_documents` | Respons `403` & list ter-scope | **Pass** |
| **SEC-ACC-02** | Dosen hanya dapat mengubah nilai kelas yang diampu dan saat periode aktif. | TH-04 | `GradeController.php`, `GradePolicy.php`, `UpdateGradeRequest.php` | `test_lecturer_a_cannot_update_grade_in_lecturer_b_course`, `test_lecturer_cannot_update_grade_when_academic_period_is_closed` | Respons `403` & DB tetap | **Pass** |
| **SEC-LOG-01** | Perubahan nilai tercatat lengkap di `audit_logs` dengan `correlation_id` tanpa secret/token. | TH-06 | `AuditLogger.php`, `GradeService.php`, `SecurityHeadersMiddleware.php` | `test_lecturer_can_update_own_course_grade_when_period_open_and_audit_log_is_recorded_without_secrets` | Record `audit_logs` terverifikasi | **Pass** |
| **SEC-FILE-01** | Upload divalidasi ekstensi/MIME/ukuran ≤ 2 MB, disimpan UUID di disk `local`, download via Policy. | TH-05, TH-03 | `UploadDocumentRequest.php`, `DocumentService.php`, `DocumentPolicy.php` | `test_upload_disallowed_file_extension_php_is_rejected`, `test_valid_document_upload_stored_with_uuid_on_private_local_disk_and_downloadable_by_owner_and_admin` | `.php` → `422`; `.pdf` → UUID di `local` | **Pass** |
| **SEC-CFG-01** | Rate limiting aktif, security headers terpasang, dan error JSON menyembunyikan *stack trace*. | TH-07, TH-08 | `AppServiceProvider.php`, `routes/api.php`, `bootstrap/app.php`, `SecurityHeadersMiddleware.php` | `test_api_error_response_hides_stack_trace` + verifikasi `route:list` | Error `404` tanpa `trace`/`file`/`line` | **Pass** |
| **SEC-IN-01** | Seluruh query database menggunakan Eloquent / parameterized bindings. | TH-03, TH-04 | `UserRepository.php`, `GradeRepository.php`, `DocumentRepository.php` | Manual Code Review | 0 raw SQL concatenation | **Pass** |
| **SEC-XSS-01** | Rendering aman konten Forum UI. | — | *Di luar scope prototype REST API* | `TC-06` | Tidak termasuk scope prototype | **Not Applicable** |
| **SEC-SSRF-01** | Allowlist tujuan pada fitur Document Importer URL. | — | *Di luar scope prototype (Minimize Attack Surface)* | `TC-10` | Tidak termasuk scope prototype | **Not Applicable** |

---

## 6. Implementasi Kontrol Utama (Potongan Kode)

### 6.1 Proteksi Mass Assignment (`UpdateProfileRequest` & `ProfileUpdateDTO`)
Field istimewa (`role`, `is_admin`, `status`) dilarang secara eksplisit di `FormRequest`, lalu hanya `name` dan `phone` yang dipetakan ke `readonly DTO`:

```php
// app/Http/Requests/UpdateProfileRequest.php
public function rules(): array
{
    return [
        'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
        'phone' => ['sometimes', 'nullable', 'string', 'max:25', 'regex:/^[0-9+\-\s()]+$/'],
        'role' => ['prohibited'],
        'is_admin' => ['prohibited'],
        'status' => ['prohibited'],
    ];
}
```

```php
// app/DTO/ProfileUpdateDTO.php
final readonly class ProfileUpdateDTO
{
    public function __construct(
        public ?string $name,
        public ?string $phone,
    ) {}

    public function toAllowlistedArray(): array
    {
        $payload = [];
        if ($this->name !== null) {
            $payload['name'] = $this->name;
        }
        if ($this->phone !== null) {
            $payload['phone'] = $this->phone;
        }
        return $payload;
    }
}
```

### 6.2 RBAC/ABAC & Pencegahan BOLA/IDOR (`GradePolicy` & `GradeRepository`)
`GradePolicy` (PDP) menegakkan isolasi mahasiswa serta aturan dosen pengampu dan periode aktif, sementara `GradeRepository` membatasi query koleksi langsung di level basis data:

```php
// app/Policies/GradePolicy.php
public function update(User $user, Grade $grade): Response
{
    if (! $user->isLecturer()) {
        return Response::deny('Only assigned lecturers may update grades.');
    }

    $grade->loadMissing(['course', 'academicPeriod']);

    if ($grade->course === null || $grade->course->lecturer_id !== $user->id) {
        return Response::deny('You are not assigned as the lecturer for this course.');
    }

    if ($grade->academicPeriod === null || ! $grade->academicPeriod->is_grade_entry_open) {
        return Response::deny('Grade entry is currently closed for this academic period.');
    }

    return Response::allow();
}
```

```php
// app/Repositories/GradeRepository.php
private function scopedQueryForUser(User $user): Builder
{
    $query = Grade::query();

    if ($user->isAdmin()) {
        return $query;
    }

    if ($user->isLecturer()) {
        return $query->whereHas('course', function (Builder $courseQuery) use ($user): void {
            $courseQuery->where('lecturer_id', $user->id);
        });
    }

    return $query->where('student_id', $user->id);
}
```

### 6.3 Audit Logging Bebas Kredensial (`AuditLogger`)
`AuditLogger` menyaring seluruh key sensitif secara rekursif sebelum menyimpan log ke `audit_logs` beserta `correlation_id`:

```php
// app/Services/AuditLogger.php
private const SENSITIVE_KEYS = [
    'password', 'password_confirmation', 'current_password',
    'token', 'access_token', 'plain_text_token',
    'remember_token', 'authorization', 'secret', 'cookie', 'session_id',
];

private function sanitize(array $data): array
{
    $sanitized = [];
    foreach ($data as $key => $value) {
        if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
            continue;
        }
        $sanitized[$key] = is_array($value) ? $this->sanitize($value) : $value;
    }
    return $sanitized;
}
```

### 6.4 Validasi File, UUID, Private Storage, dan Otorisasi Download (`UploadDocumentRequest`, `DocumentService`, `DocumentPolicy`)

```php
// app/Http/Requests/UploadDocumentRequest.php
public function rules(): array
{
    return [
        'title' => ['required', 'string', 'min:2', 'max:150'],
        'file' => [
            'required', 'file', 'max:2048',
            'extensions:pdf,jpg,jpeg,png',
            'mimes:pdf,jpg,jpeg,png',
            'mimetypes:application/pdf,image/jpeg,image/png',
        ],
    ];
}
```

```php
// app/Services/DocumentService.php
$mimeType = (string) $dto->file->getMimeType();
$safeExtension = self::MIME_TO_EXTENSION[$mimeType] ?? strtolower($dto->file->extension());
$uuidFilename = Str::uuid()->toString().'.'.$safeExtension;
$storagePath = 'documents/'.$uuidFilename;

Storage::disk('local')->putFileAs('documents', $dto->file, $uuidFilename);
```

```php
// app/Policies/DocumentPolicy.php
public function download(User $user, Document $document): Response
{
    if ($user->isAdmin() || $document->user_id === $user->id) {
        return Response::allow();
    }

    return Response::deny('You are not authorized to download this document.');
}
```

### 6.5 Rate Limiting (`throttle`) & Exception Handler JSON Tanpa Stack Trace

```php
// app/Providers/AppServiceProvider.php
RateLimiter::for('api', fn (Request $r): Limit => Limit::perMinute(60)->by((string) ($r->user()?->id ?: $r->ip())));
RateLimiter::for('auth', fn (Request $r): Limit => Limit::perMinute(5)->by(strtolower((string) $r->input('email', 'guest')).'|'.$r->ip()));
RateLimiter::for('upload', fn (Request $r): Limit => Limit::perMinute(10)->by((string) ($r->user()?->id ?: $r->ip())));
```

```php
// bootstrap/app.php (cuplikan custom JSON exception renderer)
$exceptions->render(function (Throwable $e, Request $request) {
    if (! $request->is('api/*') && ! $request->expectsJson()) {
        return null;
    }
    $correlationId = $request->attributes->get('correlation_id');

    if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
        return response()->json([
            'message' => $e->getMessage() ?: 'Forbidden.',
            'correlation_id' => $correlationId,
        ], 403);
    }
    // Status 401, 404, 422, 429, dan 500 ditangani serupa tanpa 'trace', 'file', atau 'line'.
});
```

---

## 7. Verifikasi, Bukti Pengujian (Evidence), & Residual Risk

### 7.1 Ringkasan 10 Skenario Pengujian (`tests/Feature/SecurityTest.php`)
Eksekusi perintah `php artisan test --filter=SecurityTest` menghasilkan **10/10 tests passed (82 assertions, 0 failed)**:

| No | Method Test di `SecurityTest.php` | Skenario yang Diuji | Hasil |
| :---: | :--- | :--- | :---: |
| 1 | `test_student_a_cannot_access_student_b_grades` | Mahasiswa A gagal mengakses nilai Mahasiswa B (`403`) & list hanya memuat nilai sendiri. | **PASS** |
| 2 | `test_student_a_cannot_access_or_download_student_b_documents` | Mahasiswa A gagal melihat & mengunduh dokumen Mahasiswa B (`403`). | **PASS** |
| 3 | `test_mass_assignment_of_privileged_fields_on_profile_update_is_rejected` | Pengiriman `role: admin`, `is_admin: true`, `status: suspended` ditolak (`422`) & DB tidak berubah. | **PASS** |
| 4 | `test_lecturer_a_cannot_update_grade_in_lecturer_b_course` | Dosen A ditolak (`403`) saat mencoba mengubah nilai di kelas Dosen B. | **PASS** |
| 5 | `test_lecturer_cannot_update_grade_when_academic_period_is_closed` | Dosen A ditolak (`403`) saat periode input nilai tertutup (`is_grade_entry_open = false`). | **PASS** |
| 6 | `test_lecturer_can_update_own_course_grade_when_period_open_and_audit_log_is_recorded_without_secrets` | Dosen A berhasil memperbarui nilai pada periode aktif (`200`) dan `audit_logs` tercatat lengkap tanpa password/token. | **PASS** |
| 7 | `test_upload_disallowed_file_extension_php_is_rejected` | Upload berkas `.php` ditolak (`422`) dan tidak tersimpan ke database/storage. | **PASS** |
| 8 | `test_valid_document_upload_stored_with_uuid_on_private_local_disk_and_downloadable_by_owner_and_admin` | Upload `.pdf` valid (`201`) tersimpan dengan nama UUID di disk `local`, dapat diunduh pemilik & admin (`nosniff`), ditolak mahasiswa lain (`403`). | **PASS** |
| 9 | `test_login_uses_argon2id_user_resource_hides_secrets_and_logout_revokes_token` | Hash Argon2id terverifikasi, `UserResource` menyembunyikan secret, dan token hasil logout ditolak (`401`). | **PASS** |
| 10 | `test_api_error_response_hides_stack_trace` | Respons error JSON (`404`) bersih tanpa `trace`, `exception`, `file`, atau `line`. | **PASS** |

### 7.2 Tempat Lampiran Bukti (*Sanitized Evidence*)

1. **Bukti 1 — Output Terminal Automated Security Test (`php artisan test --filter=SecurityTest`)**
   > `[Tempel Screenshot Output Terminal: 10/10 tests passed, 82 assertions]`

2. **Bukti 2 — Pengujian IDOR / BOLA (`GET /api/grades/2` oleh Mahasiswa A → `403 Forbidden`)**
   > `[Tempel Screenshot Postman / Terminal Respons HTTP 403 Forbidden beserta X-Correlation-ID]`

3. **Bukti 3 — Pengujian Mass Assignment (`PATCH /api/profile` dengan `role: admin` → `422 Unprocessable Entity`) & Penolakan Upload `.php` (`422`)**
   > `[Tempel Screenshot Postman / Terminal Respons HTTP 422 Validasi role/is_admin & Upload .php]`

4. **Bukti 4 — Isi Tabel `audit_logs` Setelah Perubahan Nilai oleh Dosen A (Bebas Password/Token)**
   > `[Tempel Screenshot Query/Tabel audit_logs yang memperlihatkan actor_id, action, old_value, new_value, dan correlation_id]`

### 7.3 Residual Risk (Risiko Sisa)
Sesuai prinsip transparansi verifikasi keamanan, berikut risiko sisa yang masih ada pada lingkup *prototype lokal* dan rencana tindak lanjutnya sebelum implementasi produksi:

| ID | Area Risiko Sisa | Tingkat | Penjelasan & Rencana Mitigasi Pra-Produksi |
| :---: | :--- | :---: | :--- |
| **RR-01** | **Transport Security (TLS/HTTPS)** | Medium | Lingkungan pengembangan lokal masih berjalan di `http://127.0.0.1`. Sebelum produksi, wajib menempatkan API di belakang reverse proxy dengan TLS 1.3 + HSTS dan secret manager eksternal. |
| **RR-02** | **Automated Malware Scanning Upload** | Medium | Belum terdapat integrasi antivirus (mis. ClamAV) dan pipeline karantina asinkron untuk file upload; saat ini dimitigasi sementara dengan validasi ekstensi/MIME ketat, batas 2 MB, private storage, dan header `nosniff`. |
| **RR-03** | **Multi-Factor Authentication (MFA)** | Medium | MFA (TOTP) belum diaktifkan pada akun Administrator dan Dosen; sementara dimitigasi dengan Argon2id, `throttle:auth` (5/menit), dan expiry token 120 menit. |
| **RR-04** | **Rate Limiting Terdistribusi & WORM Log** | Low | Rate limiter dan `audit_logs` masih berada pada cache/database tunggal lokal; untuk produksi perlu migrasi ke Redis terdistribusi serta pengiriman salinan log ke SIEM/WORM storage terpisah. |

---

## 8. Kesimpulan

Rancangan dan implementasi prototype backend API **CampusConnect** telah mengintegrasikan seluruh prinsip inti keamanan aplikasi web dari tahap analisis kebutuhan hingga verifikasi berbasis bukti:
- **Security by Design:** Keamanan dibangun sejak awal melalui threat modeling STRIDE, pemisahan trust boundary, dan 3 ADR terdokumentasi.
- **Defense in Depth:** Proteksi tidak bergantung pada satu lapis—misalnya pencegahan BOLA/IDOR ditegakkan bersamaan pada *Scoped Query Repository* dan *Policy (PEP/PDP)*, serta proteksi Mass Assignment ditegakkan pada `FormRequest`, `readonly DTO`, dan `User::$fillable`.
- **Least Privilege:** Setiap peran hanya memperoleh akses minimum yang relevan dengan tugasnya, sementara penyimpanan dokumen dipisahkan ke disk privat `local` berbasis UUID.
- **Secure by Default & Fail Secure:** Seluruh endpoint dilindungi `auth:sanctum` dan `throttle`, keputusan otorisasi menolak akses secara default bila syarat peran/kepemilikan/periode tidak terpenuhi, dan error JSON selalu tersanitasi tanpa membocorkan informasi internal sistem.

Seluruh kontrol utama telah terbukti berjalan secara objektif melalui **10 skenario automated security test (82 assertions, 100% pass)** pada `tests/Feature/SecurityTest.php`, sementara batasan prototype didokumentasikan secara jujur pada daftar *Residual Risk*.
