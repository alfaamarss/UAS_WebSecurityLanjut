# CampusConnect — Secure Backend REST API Prototype

Prototype backend REST API **CampusConnect** untuk tugas proyek mata kuliah **Web Security Lanjut (Pertemuan 15 & UAS Pertemuan 16)**, dibangun dengan **Laravel 13**, **Laravel Sanctum**, dan **PostgreSQL / MySQL** (serta SQLite in-memory untuk pengujian otomatis).

---

## 1. Alur Bisnis Prioritas & Kontrol Keamanan

1. **Autentikasi & Manajemen Profil** (`/api/auth/login`, `/api/auth/logout`, `/api/profile`)
   - Password hashing **Argon2id** (`Hash::make()`), Sanctum Bearer token dengan kedaluwarsa (`120 menit`) & pencabutan token + invalidasi sesi saat logout.
   - Proteksi **Mass Assignment** via `UpdateProfileRequest` (`prohibited` pada `role`, `is_admin`, `status`), `ProfileUpdateDTO` (allowlist `name`, `phone`), dan `User::$fillable`.
   - Response DTO `UserResource` agar `password`, `remember_token`, dan `is_admin` tidak pernah terkirim.
2. **Data Akademik & Nilai** (`/api/grades`, `/api/grades/{grade}`)
   - Isolasi data mahasiswa melalui **Scoped Query** (`GradeRepository`) + **Policy PEP/PDP** (`GradePolicy`).
   - Dosen hanya dapat mengubah nilai mata kuliah yang diampu (`course.lecturer_id === auth()->id()`) dan hanya saat periode input nilai aktif (`period.is_grade_entry_open === true`).
   - Setiap mutasi nilai dicatat oleh `AuditLogger` ke tabel `audit_logs` tanpa menyimpan credential/token.
3. **Dokumen Akademik Privat** (`/api/documents`, `/api/documents/{document}`, `/api/documents/{document}/download`)
   - Validasi ketat ekstensi & real MIME type (`pdf`, `jpg`, `png`, maks 2 MB) di `UploadDocumentRequest`.
   - Disimpan dengan nama **UUID** di disk **`local`** (`storage/app/private/documents/`), di luar `public/`.
   - Endpoint download dilindungi `DocumentPolicy` (hanya pemilik dokumen atau admin berwenang) dengan header `X-Content-Type-Options: nosniff`.
4. **Hardening API & Observability**
   - Named rate limiter (`throttle:auth`, `throttle:api`, `throttle:upload`).
   - Exception handler JSON tersanitasi (tanpa stack trace, file path, atau pesan SQL).
   - Security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Cache-Control`, `X-Correlation-ID`).

---

## 2. Struktur Paket Dokumentasi UAS

- [SECURITY_DOCS.md](./SECURITY_DOCS.md) — Project Brief, Aset & Klasifikasi Data, Security Requirements (`SEC-*`), Context Diagram & DFD + Trust Boundaries, Threat Register STRIDE (Lampiran A), Traceability Matrix, dan 3 ADR (Lampiran C).
- [docs/01-verification-package.md](./docs/01-verification-package.md) — Verification Plan, Security Test Cases (Lampiran B), Sanitized Evidence, dan Findings & Retest.
- [docs/02-risk-acceptance-and-residual-risk.md](./docs/02-risk-acceptance-and-residual-risk.md) — Daftar Risiko Sisa (*Residual Risk*) & Rencana Tindak Lanjut.
- [docs/03-uas-presentation-and-ai-log.md](./docs/03-uas-presentation-and-ai-log.md) — Outline Presentasi UAS Pertemuan 16, Panduan Q&A Individual Defense, Checklist Final Project, dan AI Responsible Usage Log.
- [tests/Feature/SecurityTest.php](./tests/Feature/SecurityTest.php) — Automated Feature Security Tests (10 test, 82 assertions).

---

## 3. Instalasi & Cara Menjalankan

```bash
# 1. Masuk ke direktori proyek
cd campus-connect

# 2. Salin konfigurasi environment (sesuaikan DB PostgreSQL/MySQL bila perlu)
cp .env.example .env

# 3. Install dependensi & generate APP_KEY
composer install
php artisan key:generate

# 4. Jalankan migrasi & seeder data dummy
php artisan migrate:fresh --seed

# 5. Jalankan server API lokal
php artisan serve
```

### Menjalankan Automated Security Tests
```bash
php artisan test --filter=SecurityTest
```

---

## 4. Akun Dummy Seeder

Semua akun dummy menggunakan password default `CampusConnect#2026` (dapat diubah via `SEED_DEFAULT_PASSWORD` di `.env`):

| Peran | Email | Hak Akses Utama |
| :--- | :--- | :--- |
| **Admin** | `admin@campusconnect.ac.id` | Akses penuh nilai & dokumen untuk administrasi |
| **Dosen A** | `dosen.a@campusconnect.ac.id` | Pengampu `IF401 — Web Security Lanjut` |
| **Dosen B** | `dosen.b@campusconnect.ac.id` | Pengampu `IF402 — Kriptografi Terapan` |
| **Mahasiswa A** | `mahasiswa.a@campusconnect.ac.id` | Akses nilai & dokumen milik sendiri |
| **Mahasiswa B** | `mahasiswa.b@campusconnect.ac.id` | Akses nilai & dokumen milik sendiri |

---

## 5. Daftar Endpoint API

| Method | Endpoint | Auth | Rate Limit | Fungsi |
| :--- | :--- | :---: | :--- | :--- |
| `POST` | `/api/auth/login` | Public | `throttle:auth` (5/m) | Login & terbitkan token Sanctum |
| `POST` | `/api/auth/logout` | Sanctum | `throttle:api` (60/m) | Revoke token & invalidate session |
| `GET` | `/api/profile` | Sanctum | `throttle:api` (60/m) | Lihat profil pengguna (`UserResource`) |
| `PUT/PATCH` | `/api/profile` | Sanctum | `throttle:api` (60/m) | Update profil (`name`, `phone` saja) |
| `GET` | `/api/grades` | Sanctum | `throttle:api` (60/m) | Daftar nilai ter-scope sesuai peran |
| `GET` | `/api/grades/{grade}` | Sanctum | `throttle:api` (60/m) | Detail nilai (`GradePolicy::view`) |
| `PUT/PATCH` | `/api/grades/{grade}` | Sanctum | `throttle:api` (60/m) | Update nilai dosen (`GradePolicy::update` + Audit) |
| `GET` | `/api/documents` | Sanctum | `throttle:api` (60/m) | Daftar dokumen ter-scope sesuai peran |
| `POST` | `/api/documents` | Sanctum | `throttle:upload` (10/m) | Upload dokumen privat (`pdf/jpg/png`, ≤ 2 MB) |
| `GET` | `/api/documents/{document}` | Sanctum | `throttle:api` (60/m) | Detail metadata dokumen (`DocumentPolicy::view`) |
| `GET` | `/api/documents/{document}/download` | Sanctum | `throttle:api` (60/m) | Download dokumen privat (`DocumentPolicy::download`) |
