# Risk Acceptance & Residual Risk Register — CampusConnect

> **Acuan:** Modul Pertemuan 15 Bab 12 (Deliverable #9) & Bab 16.3  
> **Tanggal Review:** 2026-12-27

---

## 1. Tujuan
Dokumen ini mencatat secara jujur **risiko sisa (*residual risk*)** dan batasan teknis dari prototype CampusConnect setelah kontrol utama diterapkan dan diverifikasi. Risiko sisa bukan berarti diabaikan, melainkan diterima sementara untuk lingkup *prototype akademik* dengan rencana mitigasi jelas sebelum rilis produksi.

---

## 2. Daftar Risiko Sisa (*Residual Risk Register*)

| Residual ID | Ancaman / Area Terkait | Deskripsi Risiko Sisa | Tingkat Risiko Sisa | Alasan Penerimaan Sementara (Scope Prototype) | Owner | Rencana Tindak Lanjut (Pra-Produksi) |
| :--- | :--- | :--- | :---: | :--- | :--- | :--- |
| **RR-01** | TH-01 / Autentikasi Akun Istimewa | **Multi-Factor Authentication (MFA/TOTP)** belum diaktifkan pada akun Administrator dan Dosen. | **Medium** | Prototype berfokus pada alur inti REST API dan token lifecycle; risiko akun dikurangi sementara melalui Argon2id, `throttle:auth` (5/m), dan token expiry 120 menit. | Security Lead | Implementasikan TOTP (RFC 6238) wajib untuk peran `admin` dan `lecturer` sebelum deployment staging/produksi. |
| **RR-02** | TH-05 / File Upload | Belum ada integrasi **Antivirus / Malware Scanner** (mis. ClamAV) maupun pipeline karantina asinkron (`received → quarantined → scanned → approved`). | **Medium** | Lingkungan lokal praktikum tidak menjalankan daemon antivirus; file dibatasi ketat ke `pdf/jpg/png` ≤ 2 MB, disimpan dengan UUID di private disk `local`, dan disajikan dengan `X-Content-Type-Options: nosniff`. | App Developer | Tambahkan queue worker pemindaian ClamAV + status `quarantined`/`approved` pada tabel `documents`. |
| **RR-03** | TH-08 / Rate Limiting & Caching | Rate limiter menggunakan store cache lokal/database bawaan, belum memakai **Redis terdistribusi** sehingga tidak sinkron bila API dijalankan multi-instance. | **Low** | Prototype berjalan pada satu instance lokal (`php artisan serve`). | Security Lead | Pindahkan `CACHE_STORE` dan `SESSION_DRIVER` ke Redis terkelola dengan TLS di produksi. |
| **RR-04** | SEC-CRYPTO-01 / Transport & Secrets | Protokol **TLS/HTTPS** dan **Secret Manager** (mis. AWS Secrets Manager / Vault) tidak dijalankan di server lokal `127.0.0.1`, masih mengandalkan `.env` lokal. | **Medium** | Standar pengembangan lokal; `.env` tidak di-commit ke repository (hanya `.env.example` placeholder). | DevOps / Architect | Wajibkan TLS 1.3 + HSTS pada reverse proxy (Nginx/ALB) serta injeksi secret dari Secret Manager dengan rotasi berkala. |
| **RR-05** | TH-06 / Integritas Audit Log | Tabel `audit_logs` masih berada pada database relasional yang sama dengan aplikasi; bila kredensial DB diambil alih, log berpotensi dimodifikasi. | **Low** | Hak akses aplikasi di prototype sudah dibatasi secara logis (*append-only* pada `AuditLogger`). | Security Lead | Kirim salinan log secara *real-time* ke SIEM / WORM log storage eksternal yang terpisah dari DB operasional. |

---

## 3. Pernyataan Persetujuan Risiko Sisa (Lingkup Prototype Akademik)
- **Status:** Diterima terbatas untuk lingkungan **Prototype Lokal / Demo UAS Web Security Lanjut**.
- **Syarat Produksi:** Item **RR-01**, **RR-02**, dan **RR-04** wajib diselesaikan dan diuji ulang (*retest*) sebelum sistem digunakan dengan data mahasiswa nyata.
