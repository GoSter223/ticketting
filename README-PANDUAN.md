# Sistem Ticketing & Antrian IT Support (CodeIgniter 4 + Aplikasi Desktop Windows 11)

Sistem ini terdiri dari dua bagian yang saling terhubung secara real-time melalui REST API CodeIgniter 4:

1. **Website Portal User (CodeIgniter 4)** — di folder root `c:\laragon\www\tickettingIT`
2. **Aplikasi Desktop IT Support (Windows 11 / Electron)** — di folder `c:\laragon\www\tickettingIT\desktop`

---

## 1. Akses Website untuk Karyawan / User Perusahaan

Pastikan **Laragon (Apache + MySQL)** berjalan (saat ini Apache aktif di port `8080`):

- **Portal Ambil Antrian & Keluhan IT (Lokal Perusahaan / LAN):**  
  `http://10.1.30.36:8080/tickettingIT/public/`  
  *(di server lokal juga bisa dibuka via `http://localhost:8080/tickettingIT/public/`)*

---

## 2. Menjalankan Aplikasi Desktop IT di Windows 11

### Cara Cepat Menjalankan
Klik dua kali file:
- `desktop\Jalankan-IT-Desktop.bat`

### Membuat Shortcut Desktop & Pin ke Taskbar Windows 11 (Agar Muncul Badge Lingkaran Biru Berangka)
1. Klik dua kali `desktop\Buat-Shortcut-Windows11.bat` (atau lewat tombol **Pengaturan → Buat Shortcut Desktop** di dalam aplikasi).
2. Shortcut **IT Support Ticketing** akan otomatis dibuat di **Desktop** dan **Start Menu Windows 11**.
3. Klik kanan shortcut tersebut → **Pin to taskbar** (Sematkan ke taskbar).
4. Saat aplikasi berjalan dan ada antrian masuk:
   - **Notifikasi Windows 11** akan muncul otomatis disertai suara chime (klik notifikasi untuk langsung membuka detail tiket).
   - **Badge lingkaran biru dengan angka di tengahnya** (seperti WhatsApp) otomatis muncul di ikon taskbar & system tray sesuai jumlah permintaan yang belum selesai, lalu otomatis berkurang/hilang saat IT menandai tiket **Selesai**.

---

## 3. Daftar Route REST API CodeIgniter 4

Semua route API berada di `app/Config/Routes.php` dengan header keamanan `X-API-KEY` (nilai default di `.env`: `IT_API_KEY = 'IT-SUPPORT-LOCAL-2026'`):

| Method | Endpoint | Fungsi |
|---|---|---|
| `GET` | `/api/health` | Cek koneksi server CI4 & database MySQL |
| `GET` | `/api/queue/live` | Data antrian real-time untuk papan monitor web |
| `GET` | `/api/tickets/summary?since_id=X` | Ringkasan jumlah antrian (badge taskbar) + daftar tiket baru untuk notifikasi Windows 11 |
| `GET` | `/api/tickets` | Daftar tiket dengan filter `status`, `priority`, `category`, `search` |
| `GET` | `/api/tickets/{id}` | Detail 1 tiket beserta log aktivitas |
| `POST` | `/api/tickets` | Buat tiket baru via API |
| `POST` | `/api/tickets/{id}/start` | Tandai tiket **Sedang Diproses** oleh teknisi IT |
| `POST` | `/api/tickets/{id}/complete` | Tandai tiket **Selesai** + simpan **Hasil Analisis Permasalahan** & **Cara Mengatasinya** |
| `POST` | `/api/tickets/{id}/reopen` | Buka kembali tiket jika masalah muncul lagi |
| `GET` | `/api/knowledge-base?q=...` | Cari riwayat hasil analisis & solusi dari tiket yang sudah selesai |
| `GET` | `/api/tickets/export` | Export laporan seluruh tiket & analisis ke CSV (Microsoft Excel) |

---

## 4. Database

- **Database MySQL:** `it_ticketing` (sudah dimigrasi & diisi 3 contoh tiket awal)
- **Migrasi:** `php spark migrate`
- **Seeder contoh:** `php spark db:seed TicketSeeder`
