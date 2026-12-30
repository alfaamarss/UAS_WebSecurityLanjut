# Panduan Presentasi UAS (Pertemuan 16), Checklist Final & AI Usage Log

> **Acuan:** Modul Pertemuan 15 Bab 13.2, Bab 15.2, Bab 16, dan Bab 17

---

## 1. Outline Presentasi UAS Pertemuan 16 (Total ~22–25 Menit)

| Bagian | Durasi | Poin Kunci yang Disampaikan | Referensi Artefak |
| :--- | :---: | :--- | :--- |
| **1. Problem & Scope** | 3 menit | Latar belakang CampusConnect, 3 peran utama (Mahasiswa, Dosen, Admin), 4 alur prioritas, dan batas *in-scope* vs *out-of-scope* (data dummy, tanpa forum/SSRF). | `SECURITY_DOCS.md` §1 |
| **2. Security Architecture & ADR** | 5 menit | Jelaskan Context Diagram, DFD + 3 Trust Boundaries (`TB1 → TB2 → TB3`), pola PEP/PDP (`Controller` + `Policy`), Scoped Query (`Repository`), DTO Allowlist, dan 3 ADR utama (Sanctum+Argon2id, Private UUID Storage, Defense-in-Depth AuthZ). | `SECURITY_DOCS.md` §3 & §6 |
| **3. Threat Model (STRIDE)** | 4 menit | Paparkan 4 ancaman **Kritis (Skor 20)**: Brute-force/Token reuse (`TH-01`), Mass Assignment (`TH-02`), BOLA/IDOR nilai & dokumen (`TH-03`), Manipulasi nilai dosen (`TH-04`), serta upload `.php` (`TH-05`, Skor 15). | `SECURITY_DOCS.md` §4 |
| **4. Live Prototype Demo** | 6 menit | Urutan demo langsung:<br>1. Login Mahasiswa A (`200`, cek `UserResource` tanpa password).<br>2. Coba Mass Assignment `role: admin` di `PATCH /api/profile` → ditolak `422`.<br>3. Mahasiswa A akses `GET /api/grades/2` (milik B) → ditolak `403`.<br>4. Login Dosen A, ubah nilai kelas sendiri saat periode aktif → `200` & cek `audit_logs`.<br>5. Upload `.php` → ditolak `422`; upload `.pdf` → tersimpan UUID di `storage/app/private/documents/`. | Server lokal (`php artisan serve`) + Postman/curl |
| **5. Verification Evidence & Residual Risk** | 4 menit | Tunjukkan hasil `php artisan test --filter=SecurityTest` (**10/10 Pass, 82 assertions**), jelaskan status `Not Applicable` untuk `TC-06` & `TC-10`, dan sampaikan risiko sisa (`RR-01` MFA, `RR-02` Antivirus, `RR-04` TLS/Secret Manager). | `docs/01-verification-package.md`, `docs/02-risk-acceptance-and-residual-risk.md` |
| **6. Individual Defense (Q&A)** | 3–5 mnt/org | Setiap anggota siap menjelaskan alur kode, alasan arsitektur, dan batasan kontrol. | Lihat §2 di bawah |

---

## 2. Panduan Jawaban Singkat Individual Defense (Refleksi Bab 17)

1. **Monolith Modular vs Microservices:** Untuk skala proyek CampusConnect, *monolith modular* (Controller–DTO–Policy–Service–Repository) lebih aman dan terukur dibanding microservices, karena pemisahan service justru menambah *attack surface* (mTLS, service-to-service auth, konsistensi policy) tanpa manfaat nyata bila skala belum besar.
2. **Bahaya Otorisasi Hanya di API Gateway:** Gateway hanya tahu *role* umum (mis. `student`), tetapi tidak tahu kepemilikan objek di database (`student_id` atau `course.lecturer_id`). Karena itu *object-level authorization* (BOLA/IDOR) wajib ditegakkan di backend melalui `Policy` (PDP) dan `Scoped Query` (Repository).
3. **Menentukan Risiko Boleh Diterima (*Risk Acceptance*):** Risiko sisa hanya boleh diterima bila risiko kritis sudah dimitigasi, dampaknya terbatas pada lingkungan prototype/dummy, terdapat alasan tertulis, *owner* yang jelas, serta rencana mitigasi sebelum produksi (`02-risk-acceptance-and-residual-risk.md`).
4. **Mengubah Requirement Generik menjadi Terukur:** Bukan *"data mahasiswa harus aman"*, melainkan *"Mahasiswa A hanya dapat membaca record `grades` dengan `student_id = auth()->id()`; permintaan ke `GET /api/grades/{id}` milik Mahasiswa B harus mengembalikan HTTP `403 Forbidden` tanpa membocorkan data B (diverifikasi oleh `TC-03`)"*.
5. **Keterbatasan Pengujian:** Test case yang lulus tidak membuktikan 100% bebas kerentanan, melainkan hanya membuktikan kontrol spesifik bekerja pada skenario yang diuji. Keyakinan ditingkatkan lewat kombinasi *threat modeling*, *defense in depth*, *code review*, *automated regression tests*, dan manajemen risiko sisa.

---

## 3. Checklist Final Project (Bab 16)

### 16.1 Architecture Checklist
- [x] Scope, aktor, aset, dan klasifikasi data telah dicatat (`SECURITY_DOCS.md` §1).
- [x] Context diagram, DFD, data store, dan trust boundary tersedia (`SECURITY_DOCS.md` §3).
- [x] Threat model mencakup risiko teknis dan penyalahgunaan alur bisnis (`SECURITY_DOCS.md` §4).
- [x] Setiap threat prioritas mempunyai respons dan owner (`SECURITY_DOCS.md` §4).
- [x] Authentication (`AuthService`/Sanctum) dan authorization (`GradePolicy`, `DocumentPolicy`) dijelaskan terpisah.
- [x] Kontrol object-level (Policy/Scoped Query), function-level (Role check), dan property-level (DTO/Resource) dipetakan.
- [x] Data flow ke database (Eloquent) dan file storage (private `local` disk) dibatasi.
- [x] 3 ADR menjelaskan pilihan arsitektur, alternatif, dan konsekuensinya (`SECURITY_DOCS.md` §6).

### 16.2 Implementation Checklist
- [x] Password hashing (`argon2id`), token lifecycle & revocation dirancang benar.
- [x] Input validation (`FormRequest`), parameterized query (Eloquent), dan safe API response (`UserResource`, `DocumentResource`) diterapkan.
- [x] Cookie hardening (`HttpOnly`, `Secure`, `SameSite=lax`) & security headers (`nosniff`, `DENY`, `no-referrer`, `no-store`) diterapkan.
- [x] Upload, private UUID storage, dan download file memiliki validasi serta authorization.
- [x] Secrets dikelola di `.env` (`.env.example` hanya berisi placeholder).
- [x] Exception JSON menyembunyikan stack trace; route debug tidak diekspos.
- [x] `AuditLogger` mencatat aktivitas penting dengan `correlation_id` tanpa membocorkan secret.

### 16.3 Verification Checklist
- [x] Test case memiliki ID, precondition, steps, expected result, actual result, dan evidence (`docs/01-verification-package.md`).
- [x] Pengujian memakai akun dan data dummy lokal.
- [x] Temuan & perbaikan (retest) tercatat.
- [x] Status `Not Applicable` (`TC-06`, `TC-10`) dijelaskan eksplisit dan tidak disamakan dengan `Pass`.
- [x] Residual risk dan batasan prototype dinyatakan jujur (`docs/02-risk-acceptance-and-residual-risk.md`).

---

## 4. Catatan Penggunaan AI Secara Bertanggung Jawab (Bab 15.2)

| Elemen | Keterangan |
| :--- | :--- |
| **Alat AI yang Digunakan** | Antigravity (AI Coding Assistant) |
| **Tujuan Penggunaan** | Membantu penyusunan scaffolding prototype Laravel 13, draft struktur arsitektur berlapis (DTO, Policy, Repository, Service, AuditLogger), draft dokumen threat modeling (`SECURITY_DOCS.md`), serta skrip pengujian otomatis (`SecurityTest.php`). |
| **Verifikasi yang Dilakukan** | 1. Menjalankan `php artisan migrate:fresh --seed` untuk memverifikasi skema & seeder.<br>2. Menjalankan `php artisan test --filter=SecurityTest` (**10/10 passed, 82 assertions**).<br>3. Melakukan pengujian HTTP langsung terhadap endpoint login, scoped grades, mass assignment (`422`), dan IDOR (`403`).<br>4. Menyelaraskan seluruh artefak dokumen dengan rubrik, skala risiko, dan Lampiran A–C Modul Pertemuan 15. |
| **Koreksi / Penyesuaian** | Menambahkan kolom `Owner` & `Status` pada Threat Register (Lampiran A), menambahkan Context Diagram, melengkapi elemen Alternatif & Risiko Sisa pada 3 ADR (Lampiran C), serta menambahkan status `Not Applicable` eksplisit pada Verification Package (Lampiran B) untuk modul di luar scope. |
| **Kepatuhan Privasi** | Tidak ada password asli, API key produksi, data mahasiswa nyata, maupun file `.env` sensitif yang diunggah ke AI atau disimpan ke repository. |
