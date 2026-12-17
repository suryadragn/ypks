# 🏢 YPKS - Yayasan Pendidikan Karanganyar Surakarta

### Portal Profil Lembaga & Manajemen Pendidikan

Aplikasi profil institusi modern berbasis **Yii2 Advanced Framework** dan **AdminLTE 3**. Sistem ini dirancang untuk mengelola profil yayasan, rincian lembaga pendidikan, berita terbaru, dan galeri dokumentasi secara terpusat dan modern di bawah naungan **Yayasan Pendidikan Karanganyar Surakarta (YPKS)**.

---

## 🚀 Fitur Utama
- **Modern UI/UX**: Desain premium dengan Glassmorphism, Masonry Gallery, dan Animate-on-Scroll.
- **Dynamic Content**: Kalkulasi otomatis "Tahun Berkarya" dan jumlah "Lembaga Aktif".
- **Institution Management**: CRUD Lembaga terintegrasi dengan Profil Detail (1-to-1 relationship).
- **Inbox Messaging**: Sistem kontak yang menyimpan pesan pengunjung langsung ke database admin.
- **Role-based Admin**: Dashboard AdminLTE yang personal (Branding YPKS & Username Dinamis).

---

## 📋 Prasyarat Sistem
Pastikan lingkungan server Anda memiliki:
- **PHP** >= 7.4 (Rekomendasi 8.1)
- **Composer** (Dependency Manager)
- **MySQL/MariaDB**
- **Laragon / XAMPP** (Local development)

---

## 🛠️ Langkah Instalasi

### 1. Clone Repositori
```bash
git clone https://github.com/suryadragn/ypks.git
cd ypks
```

### 2. Install Dependensi PHP
Jalankan perintah berikut di terminal/cmd:
```bash
composer install
```

### 3. Inisialisasi Aplikasi
Jalankan perintah ini dan pilih `0` (Development) lalu ketik `yes` untuk konfirmasi:
```bash
php init
```

### 4. Pengaturan Database
1. Buat database baru di MySQL dengan nama `ypks`.
2. Buka file `.env` di folder root dan sesuaikan konfigurasinya:
```env
DB_DSN="mysql:host=localhost;dbname=ypks"
DB_USERNAME="root"
DB_PASSWORD=""
APP_NAME="Yapendikra"
```

### 5. Jalankan Migrasi & Seeding Data
Gunakan perintah ini untuk membuat tabel dan memasukkan data lembaga awal:
```bash
php yii migrate
```

---

## 🖥️ Cara Menjalankan
Akses website melalui browser:
- **Frontend (Pengunjung)**: `http://localhost/ypks/public/`
- **Backend (Admin)**: `http://localhost/ypks/public/admin`

---

## 🔐 Akses Administrator
Untuk login ke Dashboard Admin, silakan gunakan akun yang sudah didaftarkan lewat fitur Signup atau buat akun melalui terminal:
```bash
# Contoh mendaftarkan user via Signup di frontend lalu login ke backend
```

---

## 🎥 Rapat Online (JaaS atau Google Meet)
Menu **Rapat Online** di admin untuk membuat jadwal rapat, membagikan link undangan tamu (`/r/<kode>`),
dan masuk rapat. Layanan dipilih di menu **Konfigurasi Rapat Online**:

- **JaaS (Free tier)**: ruang rapat 8x8 tertanam di halaman, tanpa batas durasi, kuota gratis per perangkat.
- **Google Meet (Google One)**: link Meet dibuat otomatis lewat Google Meet API dari akun Google yang dihubungkan
  (Google One 2 TB / AI Pro: 100 peserta, 24 jam). Peserta diarahkan ke Google Meet.

Halaman tamu: tombol **Gabung dengan Akun** (login admin, lalu langsung masuk; pemegang izin Rapat Online jadi
moderator di JaaS) atau **Gabung Sekarang (Umum)** dengan mengisi nama saja.

### Setup JaaS
1. Daftar akun JaaS (paket Developer gratis, maks 25 pengguna aktif/bulan) di https://jaas.8x8.vc.
2. Di dashboard JaaS buat **API Key**, unduh private key-nya, simpan di server **di luar git**, misalnya `secrets/jaas.pk`.
3. Tambahkan ke `.env`:
   ```env
   JAAS_APP_ID=vpaas-magic-cookie-xxxxxxxx
   JAAS_API_KEY_ID=xxxxxx            # Key ID (boleh juga format lengkap appId/keyId)
   JAAS_PRIVATE_KEY_PATH=/app/secrets/jaas.pk
   JAAS_MAU_LIMIT=20                 # batas aman di bawah 25 MAU gratis (dihitung per perangkat)
   MEETING_PUBLIC_URL=https://rapat.yapendikra.org
   MEETING_TIMEZONE=Asia/Jakarta
   ```

Kuota JaaS dicatat **per browser** per bulan di `jaas_usage` (cookie `ypks_rapat_perangkat`), sama seperti JaaS
menghitung MAU per perangkat: masuk lewat akun atau form umum dari browser yang sama = 1. Bila mencapai
`JAAS_MAU_LIMIT`, peserta baru ditolak dengan pesan kuota penuh; admin bisa pindah ke Google Meet.

### Setup Google Meet
1. Di https://console.cloud.google.com buat project, aktifkan **Google Meet REST API**.
2. **OAuth consent screen**: tipe External, tambahkan scope `.../auth/meetings.space.created`, lalu
   **Publish app** (status *In production*). Jangan dibiarkan *Testing*: di status itu izin kedaluwarsa tiap 7 hari.
   Aplikasi tidak perlu diverifikasi Google; saat login muncul peringatan "aplikasi belum diverifikasi", pilih lanjutkan.
3. **Credentials → OAuth client ID** tipe *Web application*, Authorized redirect URI:
   `https://rapat.yapendikra.org/admin/meeting-config/callback` (mengikuti `MEETING_PUBLIC_URL`).
4. Tambahkan ke `.env`:
   ```env
   GOOGLE_CLIENT_ID=xxxxxxxx.apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=xxxxxxxx
   ```
5. Di admin buka **Konfigurasi Rapat Online → Login Google** dengan akun Google One/AI Pro, lalu pilih Google Meet.

### Umum
1. Jalankan migrasi `php yii migrate` (tabel `meeting`, `jaas_usage`, `meeting_setting`, izin `meeting`).
2. Beri izin **Rapat Online** ke akun pengurus di menu Verifikasi Akun (superadmin otomatis punya akses).

---

## 🏗️ Struktur Folder Utama
- `backend/`: Sistem manajemen konten (Admin Panel).
- `frontend/`: Halaman publik (Profile, Berita, Galeri).
- `common/`: Berbagi model (Lembaga, Berita, Galeri) antar sistem.
- `public/`: Direktori publik (Webroot) untuk penyimpanan gambar & aset.

---
**© 2026 Yayasan Pendidikan Karanganyar Surakarta.**  
*Ditenagai oleh Yii2 Framework*
