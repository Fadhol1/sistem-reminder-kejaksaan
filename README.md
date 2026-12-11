# SIPETA — Sistem Pengingat Tahapan Perkara (Seksi PIDUM Kejaksaan Negeri OKU)

**SIPETA** adalah platform digitalisasi pengawasan prapenuntutan dan pengendalian batas waktu berkas perkara pada **Seksi Tindak Pidana Umum (PIDUM) Kejaksaan Negeri Ogan Komering Ulu**. Sistem ini mengintegrasikan **Website Admin & Monitoring (Laravel 12)**, **Mesin Evaluasi Batas Waktu Otomatis**, **REST API (Sanctum)** untuk aplikasi Android Jaksa & Kasi PIDUM, serta **Push Notification real-time (Firebase Cloud Messaging HTTP v1)**.

> Dokumentasi ini disusun agar pengembang berikutnya (termasuk mahasiswa magang penerus) dapat langsung memahami arsitektur, aturan hukum/alur perkara, struktur database, kontrak API Android, hingga cara menjalankan dan menguji proyek ini secara utuh.

---

## Daftar Isi
1. [Teknologi yang Digunakan](#1-teknologi-yang-digunakan)
2. [Arsitektur Sistem & Peta Kode Utama](#2-arsitektur-sistem--peta-kode-utama)
3. [Peran Pengguna (RBAC) & Manajemen Mutasi](#3-peran-pengguna-rbac--manajemen-mutasi)
4. [Alur Tahapan Perkara, Batas Waktu & Otomatisasi](#4-alur-tahapan-perkara-batas-waktu--otomatisasi)
5. [Struktur Database & Keputusan Desain](#5-struktur-database--keputusan-desain)
6. [Aturan Kompatibilitas API Android (Wajib Baca Sebelum Mengubah Kode)](#6-aturan-kompatibilitas-api-android-wajib-baca-sebelum-mengubah-kode)
7. [Keamanan, Concurrency & Mekanisme Notifikasi FCM](#7-keamanan-concurrency--mekanisme-notifikasi-fcm)
8. [Panduan Instalasi Lokal (Development)](#8-panduan-instalasi-lokal-development)
9. [Panduan Deployment Server (Docker)](#9-panduan-deployment-server-docker)
10. [Pengujian Otomatis (Automated Testing)](#10-pengujian-otomatis-automated-testing)
11. [Daftar Endpoint Utama (Web & API)](#11-daftar-endpoint-utama-web--api)
12. [Tim Pengembang](#12-tim-pengembang)

---

## 1. Teknologi yang Digunakan

| Komponen | Teknologi / Versi | Keterangan |
| :--- | :--- | :--- |
| **Backend & Web Framework** | PHP `^8.2`, Laravel `^12.0` | MVC + Service Layer (`PerkaraWorkflowService`, `SLAEngineService`, `NotificationService`) |
| **Autentikasi API** | Laravel Sanctum `^4.0` | Bearer token stateful/stateless untuk aplikasi Android |
| **Push Notification** | Firebase Cloud Messaging HTTP v1 (`google/auth ^1.55`) | Payload *data-only high priority* + pencatatan log idempoten |
| **Frontend Web** | Blade Templates, Tailwind CSS, Vite | Antarmuka web responsif dengan asset bundling via Vite |
| **Database** | MariaDB `10.11` / MySQL (Dev & Prod), SQLite `:memory:` (Test) | Zona waktu sistem diset baku ke `Asia/Jakarta` (WIB) |
| **Deployment** | Docker Compose (`app`, `web`, `db`, `scheduler`) | PHP-FPM 8.2 Alpine, Nginx 1.27 Alpine, MariaDB 10.11, Laravel Scheduler |
| **Testing** | PHPUnit `11.5` (`php artisan test`) | 93 test case (667 assertions) mencakup RBAC, Concurrency, FCM, Security, dan Workflow |

---

## 2. Arsitektur Sistem & Peta Kode Utama

### Gambaran Alur Komunikasi

```mermaid
flowchart LR
    Web["Web Admin & Kasi PIDUM\n(Laravel Blade + Tailwind)"] --> Controllers["Web Controllers\n(Perkara, User, Dashboard, dll.)"]
    Android["Aplikasi Android\n(Jaksa & Kasi PIDUM)"] --> ApiCtrl["API Controllers\n(Sanctum + Rate Limit)"]

    Controllers --> Workflow["PerkaraWorkflowService\n(State Machine + DB Lock + Undo)"]
    ApiCtrl --> Workflow

    Workflow --> DB[("MariaDB / MySQL\n(Asia/Jakarta)")]
    Scheduler["Docker Scheduler / On-Demand\n(sipeta:run-sla / runThrottled)"] --> SLA["SLAEngineService\n(Distributed Mutex Lock)"]
    SLA --> Workflow
    SLA --> Notif["NotificationService\n(Idempotency Key)"]
    Workflow --> Notif
    Notif --> FCM["Firebase FCM HTTP v1"] --> Android
```

### Peta Direktori & File Kunci (Onboarding Anak Magang)

| Direktori / File | Tanggung Jawab Utama |
| :--- | :--- |
| `app/Services/PerkaraWorkflowService.php` | **Otak alur perkara**: definisi 6 tahap, aksi tersedia (`getAvailableActions`, `getWebAvailableActions`), eksekusi transisi atomik (`processAction` + `lockForUpdate`), pembuatan pengingat (`createReminder`), dan fitur **Undo** (`undoLastAction`). |
| `app/Services/SLAEngineService.php` | **Mesin evaluasi batas waktu**: dijalankan periodik (`php artisan sipeta:run-sla`) dan on-demand (`runThrottled`). Mengecek batas `SPDP > 30 hari`, memperbarui `status_urgensi` (`Aman`/`H-3`/`Jatuh Tempo`/`Overdue`), memicu notifikasi urgensi, dan menjalankan auto-transition. |
| `app/Services/Notification/NotificationService.php` | **Pengelola notifikasi**: menentukan penerima (`resolveRecipients` untuk Jaksa, Admin PIDUM, Kasi PIDUM), menjaga deduplikasi (`idempotency_key`), retry log `FAILED`/`NO_TOKEN`, dan mengirim ke FCM. |
| `app/Services/Notification/FcmSenderService.php` | Adapter HTTP v1 ke Google FCM menggunakan Service Account JSON di folder `firebase/`. |
| `app/Http/Controllers/PerkaraController.php` | CRUD Perkara web, aksi Catat Perkembangan, Undo, dan **Dev Simulator** (`devSimulateTime`) untuk uji cepat alur waktu. |
| `app/Http/Controllers/Api/PerkaraApiController.php` | REST API Android untuk daftar perkara (filter tahap/kelompok/urgensi/tanpa Jaksa), detail, tersedia/eksekusi aksi, timeline, dan reminder. |
| `app/Http/Controllers/UserController.php` | Manajemen akun pegawai + fitur **Nonaktifkan / Mutasi Akun** (`toggleStatus`) dengan penghitungan perkara aktif. |
| `app/Http/Controllers/AuthController.php` & `Api/AuthController.php` | Login Web/API, ubah profil/foto/nomor HP/password, revoke token, dan endpoint unduh APK Android. |
| `app/Models/` | `User`, `Perkara`, `PerkaraReminder`, `PerkaraTimeline`, `Tersangka`, `Penyidik`, `UserDeviceToken`, `PushNotificationLog`, `Berita`, `BeritaView`. |
| `app/Http/Middleware/SecurityHeaders.php` | Penambahan header keamanan HTTP (`CSP`, `X-Frame-Options`, `nosniff`, `Permissions-Policy`, HSTS). |
| `routes/web.php`, `routes/api.php`, `routes/console.php` | Definisi seluruh endpoint Web, REST API, dan jadwal command `sipeta:run-sla` (setiap jam). |
| `database/migrations/` | Skema bertahap lengkap (26 file migrasi termasuk migrasi pivot, FCM, berita, `kasipidum`, dan `is_active` mutasi). |

---

## 3. Peran Pengguna (RBAC) & Manajemen Mutasi

| Role (`users.role`) | Deskripsi | Hak Akses Web | Hak Akses Android API |
| :--- | :--- | :--- | :--- |
| **`pidum`** | Admin Seksi PIDUM | Penuh: kelola user/mutasi, input/edit/hapus perkara, tunjuk Jaksa (P-16), catat perkembangan, *Undo*, kelola berita, akses Dev Simulator. | Akses & eksekusi aksi seluruh perkara + menerima notif eskalasi/overdue/arsip. |
| **`kasipidum`** | Pimpinan / Kasi PIDUM | Pemantauan global (*read-only*): lihat seluruh perkara, filter tahap/status/urgensi/tanpa Jaksa, lihat reminder, timeline, dan berita. | Monitoring seluruh perkara (*read-only*, `can_execute: false`) + menerima notifikasi lengkap (termasuk perkara baru tanpa P-16 & penugasan Jaksa). |
| **`jaksa`** | Jaksa Peneliti | Hanya melihat perkara di mana ia ditugaskan (`perkara_jaksa`), melihat reminder/timeline perkara sendiri, edit profil sendiri. | Melihat & mengeksekusi tahapan perkara miliknya + menerima notifikasi pengingat/transisi. *(Ditolak `403` jika mengakses perkara Jaksa lain.)* |

### Kebijakan Pegawai Mutasi / Pindah Tugas / Pensiun
- Akun Jaksa **TIDAK dihapus fisik (`DELETE`)** dan tidak memakai *soft-delete* karena perkara lama tetap harus menyimpan rekam jejak siapa Jaksa penelitinya di `perkara_jaksa` dan `perkara_timelines`.
- Admin PIDUM menonaktifkan akun melalui **Manajemen Pengguna ➔ Nonaktifkan / Mutasi** (`PATCH /users/{user}/toggle-status`).
- Saat dinonaktifkan (`is_active = false`, `deactivated_at`, `deactivated_reason`):
  1. Login Web maupun API langsung diblokir (`User::active()`).
  2. Seluruh session web, Sanctum Bearer Token (`personal_access_tokens`), dan token FCM (`user_device_tokens`) langsung dicabut.
  3. Nama Jaksa otomatis hilang dari daftar pilihan penugasan **P-16 baru**, dan tidak lagi dikirimi notifikasi baru.
  4. Riwayat perkara yang pernah ditangani tetap utuh dan nama tetap tampil di halaman edit perkara lama sampai Admin memindahkan/mengganti P-16 ke Jaksa aktif lain.

---

## 4. Alur Tahapan Perkara, Batas Waktu & Otomatisasi

### Kaidah Penghitungan Hari di SIPETA
- Seluruh tanggal menggunakan zona waktu **`Asia/Jakarta` (WIB)** dan dihitung berbasis **hari kalender** sampai pukul `23:59:59 WIB`.
- **Hari kejadian = Hari ke-0**, hari berikutnya = Hari ke-1 (`deadline = tanggal_acuan + N hari`).
  - *Contoh Koordinasi Awal (3 hari):* Jika Tanggal Diterima SPDP = **1 Desember**, maka **2 Des** (hari ke-1), **3 Des** (hari ke-2), **4 Des** (hari ke-3 / Jatuh Tempo s.d. `23:59 WIB`), dan **5 Des** (`00:00 WIB`) masuk status **Lewat Batas Waktu**.
  - *Contoh Menunggu Berkas Tahap I (30 hari):* Jika SPDP diterima **1 Des**, Admin input **2 Des**, dan Jaksa klik `Koordinasi Selesai` pada **3 Des**, maka batas 30 hari Tahap I tetap dihitung dari **`1 Des + 30 hari = 31 Des`** (sisa **28 hari** — **tidak direset ulang** 30 hari dari tanggal 3).
- Tingkat urgensi reminder (`PerkaraReminder::determineUrgensi()`):
  - **> 3 hari sebelum deadline:** `Aman`
  - **1–3 hari sebelum deadline:** `H-3` *(Siaga — dikirim notifikasi)*
  - **Tepat di hari deadline (H-0):** `Jatuh Tempo` *(dikirim notifikasi)*
  - **Lewat hari deadline:** `Overdue` *(di Web ditampilkan sebagai **`Lewat Batas Waktu`**, memicu notifikasi & evaluasi otomatis)*

### Ringkasan 6 Tahapan & Aturan Batas Waktu

| No | Tahap (`tahap_saat_ini`) | Acuan Mulai & Batas Waktu | Aksi Manual (Jaksa / Admin) | Aksi Otomatis Sistem Saat Lewat Batas Waktu | Status Penguncian |
| :-: | :--- | :--- | :--- | :--- | :--- |
| **1** | `Koordinasi Awal` | **3 hari** sejak `tanggal_spdp` | `koordinasi_selesai` (*Koordinasi Selesai*) | Mencatat teguran **`SOP Form-1B & Form-1C`** secara otomatis | **Tidak dikunci** *(tetap bisa lanjut ke Tahap I)* |
| **2** | `Monitoring Penyidikan` *(Tampilan Web: **Menunggu Berkas Tahap I**)* | **30 hari** sejak `tanggal_spdp` ➜ lalu **30 hari** per eskalasi | `terima_berkas` (*Konfirmasi Penerimaan Berkas* ➜ P-24); Web Admin juga bisa catat manual P-17 / FORM-2 / FORM-3 | Bertingkat: **>30h** `P-17` (+30h) ➜ **>30h** `SOP FORM-2` (+30h) ➜ **>30h** **`SOP FORM-3 (Pengembalian SPDP)`** | **Tidak dikunci** selama di Menunggu Berkas/P-17/FORM-2; **Terkunci (Arsip)** saat `SOP FORM-3` |
| **3** | `P-24` *(Penelitian Berkas)* | **7 hari** sejak berkas Tahap I / perbaikan P-19 diterima | `hasil_lengkap` (*Berkas Lengkap P-21*) atau `hasil_belum_lengkap` (*Belum Lengkap P-18/P-19*) | Hanya pengingat HP berulang (**tidak pernah auto-arsip**) | **Tidak dikunci** |
| **4** | `P-19` *(Petunjuk)* | **7 hari** sejak P-18/P-19 ditetapkan | `terima_pemenuhan_p19` (*Terima Pemenuhan Petunjuk* ↺ kembali ke `P-24` +7 hari) | Otomatis menerbitkan **`P-20 (Waktu Penyidikan Tambahan Habis / Pengembalian SPDP)`** | **Terkunci (Arsip)** saat `P-20` |
| **5** | `P-21` *(Berkas Lengkap)* | **7 hari** sejak dinyatakan P-21 | `terima_tahap2` (*Penyerahan Tahap II*) | Otomatis menerbitkan **`SOP FORM-7 (Pengembalian Berkas & SPDP ke Penyidik)`** | **Terkunci (Arsip)** saat `SOP FORM-7` |
| **6** | `Tahap II` | **14 hari** sejak masuk Tahap II | `tahap2_selesai` (*Tahap II Selesai*) | Otomatis mencatat **`P-21 A (Pemberitahuan Susulan Tahap II)`** | **Tidak dikunci** saat `P-21 A` *(tombol `Tahap II Selesai` tetap aktif)*; **Terkunci (Arsip)** saat `Tahap II Selesai` |

### Diagram Alur State Machine

```mermaid
flowchart LR
    Start(["SPDP Diterima\n(Input Admin + P-16)"]) --> T1["1. Koordinasi Awal\n(Batas: 3 Hari dari Tgl SPDP)"]
    T1 -- "Lewat 3 Hari" --> F1BC["Catat SOP Form-1B & 1C\n(Tetap Lanjut / Tidak Dikunci)"]
    F1BC -.-> T1
    T1 -- "Koordinasi Selesai" --> T2["2. Menunggu Berkas Tahap I\n(Batas: 30 Hari dari Tgl SPDP)"]

    T2 -- "Lewat 30h -> 30h -> 30h" --> P17["Otomatis P-17 -> FORM-2\n-> SOP FORM-3 (Arsip)"]
    T2 -- "Terima Berkas" --> T3["3. Penelitian Berkas P-24\n(Batas: 7 Hari, No Auto-Arsip)"]

    T3 -- "Belum Lengkap (P-18/P-19)" --> T4["4. Tahap P-19\n(Batas: 7 Hari)"]
    T4 -- "Perbaikan Masuk" --> T3
    T4 -- "Lewat 7 Hari" --> P20["Otomatis P-20\n(SPDP Kembali / Arsip)"]

    T3 -- "Berkas Lengkap (P-21)" --> T5["5. Berkas P-21\n(Batas: 7 Hari)"]
    T5 -- "Lewat 7 Hari" --> F7["Otomatis SOP FORM-7\n(Berkas & SPDP Kembali / Arsip)"]
    T5 -- "Penyerahan Tahap II" --> T6["6. Tahap II\n(Batas: 14 Hari)"]

    T6 -- "Lewat 14 Hari" --> P21A["Otomatis P-21 A Susulan\n(Tetap Bisa Tahap II Selesai)"]
    P21A -.-> T6
    T6 -- "Tahap II Selesai" --> Done(["SELESAI / ARSIP\n(Semua Pengingat Ditutup)"])
```

**4 Status Terminal / Arsip (`Perkara::isSelesai()` / `isTerkunci()`):**
1. `Tahap II Selesai`
2. `SOP FORM-3` (`status_saat_ini` mengandung `FORM-3`)
3. `P-20` (`status_saat_ini` mengandung `P-20`)
4. `SOP FORM-7` (`status_saat_ini` mengandung `FORM-7`)

*(Jika terjadi kesalahan pencatatan tahap, Admin PIDUM dapat membatalkan langkah terakhir lewat fitur **Undo** yang memulihkan status perkara, reminder sebelumnya, dan mencatat jejak audit `[KOREKSI ADMINISTRASI]`.)*

---

## 5. Struktur Database & Keputusan Desain

### Tabel Utama
| Tabel | Fungsi & Catatan Teknis |
| :--- | :--- |
| `users` | Data pegawai (`name`, `email`, `role`, `nip`, `nrp`, `pangkat`, `jabatan`, `nomor_hp`, `foto_profil`, `is_active`, `deactivated_at`, `deactivated_reason`). |
| `perkaras` | Master perkara (`nomor_perkara` UNIQUE, `tanggal_spdp` DATE, `tahap_saat_ini`, `status_saat_ini`, plus kolom summary legacy `penyidik` & `jaksa` nullable). |
| `perkara_jaksa` | Pivot Many-to-Many `perkara_id` ⇄ `jaksa_id` dengan `UNIQUE(perkara_id, jaksa_id)` agar 1 Jaksa tidak tertunjuk ganda. |
| `tersangkas` & `penyidiks` | Daftar multi-tersangka dan multi-penyidik per perkara (`cascadeOnDelete` ke `perkaras`). |
| `perkara_timelines` | Jejak audit kronologis seluruh aksi manual & `SYSTEM` (`actor_type`, `tahap_sebelumnya`, `status_sebelumnya`, `is_reverted`, `reverted_at`, `reverted_by`, `revert_reason`). |
| `perkara_reminders` | Jadwal batas waktu per tahap (`tahap`, `jenis_reminder`, `tanggal_mulai` DATE, `deadline` DATE, `status_urgensi` ENUM, `is_active`). |
| `user_device_tokens` | Token FCM perangkat Android (`fcm_token` TEXT + `fcm_token_hash` SHA-256 64-char ber-index untuk lookup cepat & rotasi device). |
| `push_notification_logs` | Log audit pengiriman FCM dengan `idempotency_key` UNIQUE + index `['user_id', 'created_at']` dan `['event_type', 'status']` (`SENT`, `FAILED`, `INVALID_TOKEN`, `NO_TOKEN`). |
| `beritas` & `berita_views` | Publikasi berita internal/umum beserta pelacakan view unik per user/device. |

### Keputusan Desain Penting untuk Pengembang Penerus
- **Mengapa tanggal memakai `cast('date:Y-m-d')`?** Mencegah bug geser tanggal `-1 hari` saat API mengirim JSON ke Android akibat konversi zona waktu UTC midnight.
- **Mengapa `fcm_token` di-hash ke `fcm_token_hash`?** Panjang token FCM dapat melebihi batas panjang key index InnoDB (`utf8mb4`), sehingga pencarian token di-index menggunakan SHA-256 (`64` karakter tetap).
- **Mengapa kolom `perkaras.jaksa` masih ada di samping pivot `perkara_jaksa`?** Demi kompatibilitas fallback data lama dan APK Android lama. `Perkara::isTanpaJaksa()` dan `scopeButuhPenugasanJaksa()` memeriksa **keduanya**.

---

## 6. Aturan Kompatibilitas API Android (Wajib Baca Sebelum Mengubah Kode)

Aplikasi Android membaca string status dan mengirim parameter filter tertentu langsung ke REST API. Karena itu, **JANGAN mengubah nilai mentah di database atau kontrak JSON API**:

1. **Jangan ubah nilai database & filter API berikut:**
   - `PerkaraWorkflowService::TAHAP_MONITORING` harus tetap `'Monitoring Penyidikan'`.
   - `PerkaraReminder::status_urgensi` harus tetap `'Aman'`, `'H-3'`, `'Jatuh Tempo'`, `'Overdue'`.
   - Query parameter API seperti `?urgensi=Overdue`, `?tahap=Monitoring Penyidikan`, dan key JSON `summary.overdue` / `summary.per_tahap` harus tetap utuh.
2. **Cara menampilkan istilah yang lebih ramah di Web (tanpa merusak Android):**
   - Gunakan **non-appended accessor** yang sudah disediakan di model (tidak dimasukkan ke `$appends` agar JSON API tetap kompatibel):
     - `$perkara->tahap_saat_ini_label` (`Monitoring Penyidikan` ➜ `Menunggu Berkas Tahap I`)
     - `$perkara->status_saat_ini_label` (`Overdue` ➜ `Lewat Batas Waktu`)
     - `$reminder->status_urgensi_label` (`Overdue` ➜ `Lewat Batas Waktu`)
     - `$reminder->jenis_reminder_label` (menghapus awalan teknis `SLA `)
     - `$reminder->tahap_label`, `$timeline->tahap_label`, `$timeline->status_kegiatan_label`

---

## 7. Keamanan, Concurrency & Mekanisme Notifikasi FCM

- **Concurrency & Race Condition Protection:**
  - Setiap perubahan status di `PerkaraWorkflowService::processAction()` dan `undoLastAction()` membungkus operasi dengan `DB::transaction()` + `Perkara::lockForUpdate()->find($id)` (*pessimistic row locking*).
  - Proteksi *stale-state*: bila `SYSTEM` (`SLAEngineService`) hendak menjalankan auto-transition tetapi di milidetik yang sama Jaksa sudah memindahkan tahap secara manual, `SYSTEM` membatalkan transisi dan **tidak mengirim notifikasi palsu** (*phantom notification*).
  - `SLAEngineService` memakai *throttling* (`sla_engine_last_throttled_run`, 15 detik) dan *distributed mutex lock* (`sla_engine_running_mutex`, 120 detik) agar tidak tumpang-tindih antara akses Web/API dan Cron Scheduler.
- **Keamanan Aplikasi:**
  - Otorisasi ketat per role dan kepemilikan perkara (`perkara_jaksa`) pada setiap Web & API controller (anti-IDOR / anti-privilege escalation).
  - HTTP `SecurityHeaders` middleware (`CSP`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Permissions-Policy`, HSTS).
  - Validasi *magic bytes* / `getimagesizefromstring()` pada upload foto profil (multipart & base64) untuk menolak file PHP/SVG/HTML yang disamarkan menjadi gambar.
  - Rate limiter pada `/login`, API protected endpoints (`60/menit`), download APK, dan perubahan password.
  - Pencabutan serentak web session + Sanctum token + FCM device token saat reset password atau mutasi/penonaktifan akun.
- **Push Notification FCM:**
  - Dikirim **di luar transaksi database** dalam blok `try/catch` agar gangguan jaringan Google tidak membatalkan perubahan perkara.
  - Menggunakan **data-only high priority payload** (tanpa rincian sensitif perkara/pasal demi privasi) agar Android `FirebaseMessagingService` selalu aktif meski aplikasi tertutup.
  - Otomatis melakukan *token rotation* saat user berganti di perangkat yang sama, menonaktifkan token `UNREGISTERED`, dan mendukung retry jika status log sebelumnya `FAILED` atau `NO_TOKEN`.

---

## 8. Panduan Instalasi Lokal (Development)

### Prasyarat
- PHP `>= 8.2` (ekstensi `pdo_mysql`, `pdo_sqlite`, `mbstring`, `gd`, `zip`, `bcmath`, `intl`)
- Composer `>= 2.x`
- Node.js `>= 20.x` & NPM
- MySQL / MariaDB (mis. XAMPP / Laragon)

### Langkah Setup Pertama Kali
```bash
# 1. Clone repository
git clone https://github.com/Fadhol1/sistem-reminder-kejaksaan.git
cd sistem-reminder-kejaksaan

# 2. Install dependensi PHP & JavaScript
composer install
npm install

# 3. Salin file konfigurasi & generate APP_KEY
cp .env.example .env
php artisan key:generate
```

Atur koneksi database MySQL & timezone di `.env`:
```env
APP_TIMEZONE=Asia/Jakarta
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sistem_reminder_kejaksaan
DB_USERNAME=root
DB_PASSWORD=

FIREBASE_PROJECT_ID=reminderskejaksaan
FIREBASE_CREDENTIALS_PATH=firebase/reminderskejaksaan-firebase-adminsdk-xxxx.json
```

```bash
# 4. Jalankan migrasi & storage link
php artisan migrate
php artisan storage:link

# 5. (Opsional) Jalankan seeder awal jika diperlukan
php artisan db:seed

# 6. Build frontend atau jalankan mode dev
npm run build
# atau untuk development live-reload:
npm run dev
```

Jalankan server aplikasi lokal:
```bash
php artisan serve
```

> **Peringatan Penting (`public/hot`):** Saat menjalankan `npm run dev`, Vite membuat file `public/hot`. Pastikan mematikan `npm run dev` dengan rapi atau hapus `public/hot` lalu jalankan `npm run build` sebelum deploy/uji tanpa Vite server agar CSS/JS tidak gagal dimuat.

---

## 9. Panduan Deployment Server (Docker)

Proyek ini sudah dilengkapi konfigurasi production siap pakai di `Dockerfile`, `docker-compose.yml`, dan `deploy-ubuntu.sh`.

### Arsitektur 4 Container (`docker-compose.yml`)
1. **`sipeta_app`**: PHP 8.2-FPM Alpine (memory limit `512M`) menjalankan kode Laravel & PHP-FPM.
2. **`sipeta_web`**: Nginx 1.27 Alpine (`127.0.0.1:8088:80`, memory limit `128M`) untuk diteruskan oleh Reverse Proxy HTTPS di host Ubuntu.
3. **`sipeta_db`**: MariaDB 10.11 (`utf8mb4_unicode_ci`, healthcheck aktif, volume persisten `sipeta_db_data`).
4. **`sipeta_scheduler`**: Container terpisah menjalankan `php artisan schedule:work` untuk mengeksekusi `php artisan sipeta:run-sla` setiap jam secara otomatis tanpa tumpang-tindih.

### Perintah Deployment Umum di Server
```bash
# Pull pembaruan kode terbaru
git pull origin main

# Rebuild & restart container bila ada perubahan Dockerfile / aset frontend
docker compose up -d --build

# Jalankan migrasi database production
docker compose exec app php artisan migrate --force

# Bersihkan & cache ulang konfigurasi bila mengubah .env atau routes
docker compose exec app php artisan optimize:clear
```

> **Catatan Production:** Pastikan `.env` di server menggunakan `CACHE_STORE=database` (atau Redis jika multi-node), folder `firebase/` berisi file JSON Service Account yang valid (di-mount `:ro`), dan APK Android terbaru diletakkan di `storage/download/`.

---

## 10. Pengujian Otomatis (Automated Testing)

Suite test menggunakan SQLite `:memory:` (`phpunit.xml`) sehingga tidak merusak database MySQL lokal Anda.

```bash
php artisan test
```

**Status Verifikasi Terakhir:** **`93 passed (667 assertions)`**

| File Test | Cakupan Pengujian |
| :--- | :--- |
| `tests/Feature/PerkaraActionApiTest.php` | RBAC Android, alur penuh P-24 ➔ P-19 (7h) ➔ P-20, P-24 ➔ P-21 (7h) ➔ FORM-7, Tahap II (14h) ➔ P-21 A (non-locking) ➔ Tahap II Selesai, proteksi double-submit. |
| `tests/Feature/PerkaraApiTest.php` | CRUD perkara, multi-penyidik, aturan hitung Koordinasi Awal `tanggal_spdp + 3 hari`, pembukaan kunci Koordinasi Awal overdue, format tanggal Y-m-d tanpa geser UTC. |
| `tests/Feature/KasiPidumRoleAndNotificationTest.php` | Role `kasipidum` read-only global, filter API, notifikasi khusus SPDP baru tanpa P-16 & penugasan Jaksa. |
| `tests/Feature/UserDeactivationMutasiTest.php` | Penonaktifan/mutasi akun, pencabutan token & session, pengecualian dari P-16 baru & notif, reaktivasi, filter status. |
| `tests/Feature/SlaConcurrencyAndIdempotencyTest.php` | Distributed mutex lock, stale-state abort, pencegahan phantom notification, retry log `FAILED`/`NO_TOKEN`, dan `Undo` atomik. |
| `tests/Feature/FcmPushNotificationTest.php` & `BeritaPushNotificationTest.php` | Registrasi & rotasi device token, invalid token handling, minimal safe payload, data-only high priority FCM, same-day retransition. |
| `tests/Feature/SecurityHardeningTest.php` | Password reset revoke tokens, draft berita RBAC, pagination cap 50, CSP & security headers, download APK. |
| `tests/Feature/UpdateFotoProfilApiTest.php` & `UpdateNomorHpApiTest.php` | Validasi magic bytes gambar (tolak SVG/HTML/PHP palsu), rotasi file lama, dukungan alias endpoint nomor HP & foto profil. |
| `tests/Feature/BeritaViewsTest.php` & `ModelRelationTest.php` | Deduplikasi view berita per user/device dan integritas relasi model. |

---

## 11. Daftar Endpoint Utama (Web & API)

### Endpoint Web (`routes/web.php`)
- **Auth & APK:** `GET/POST /login`, `POST /logout`, `GET /download-aplikasi`
- **Dashboard & Monitoring:** `GET /dashboard`, `GET /reminders`, `GET /timelines`, `GET /tentang`
- **Manajemen Perkara:** `GET/POST /perkara`, `GET /perkara/create`, `GET/PUT/DELETE /perkara/{id}`, `POST /perkara/{id}/perkembangan`, `POST /perkara/{id}/undo-perkembangan`, `POST /perkara/{id}/dev-simulate`
- **Manajemen Pegawai & Mutasi:** `GET/POST/PUT/DELETE /users`, `PATCH /users/{user}/toggle-status`
- **Berita & Profil:** `resource /berita`, `GET/PATCH /profile`

### Endpoint REST API (`routes/api.php`, prefix `/api`)
- **Public:** `POST /login`, `GET /berita`, `GET /berita/{id}`, `POST /berita/{id}/view`
- **Protected (`auth:sanctum`):**
  - **Auth & Profil:** `POST /logout`, `GET/PUT/PATCH/POST /user` (`/profile`), `POST/PUT/PATCH /user/foto` (upload foto), `PUT/PATCH/POST /user/nomor-hp`, `POST /password`
  - **FCM & Notifikasi:** `POST/DELETE /device-token`, `GET /notifications`
  - **Perkara & Workflow:** `GET/POST /perkara`, `GET /perkara/{id}`, `GET/POST /perkara/{id}/timeline`, `GET /perkara/{id}/available-actions`, `POST /perkara/{id}/actions`
  - **Global Logs & Reminders:** `GET /timelines`, `GET /reminders`, `GET /reminders/logs`

---

## 12. Tim Pengembang

Dikembangkan oleh mahasiswa **Program Studi Manajemen Informatika — Universitas Mahakarya Asia**:
- **M Dheny Kurniawand** — *Application Developer (Android) & Integrasi API Kedinasan*
- **Dendi Ananda Putra** — *Frontend Web, Security Hardening & Logika Batas Waktu*
- **Naufal Fadhil Wibadi** — *Perancang Database MariaDB & Asset Creator*
