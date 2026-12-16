# Polly Cafe

Aplikasi web administrasi Polly Cafe berbasis PHP dan MySQL. Halaman login mendukung akun Admin dan Pemilik; pelanggan dapat mengakses halaman pemesanan.

## Menjalankan aplikasi

1. Siapkan PHP dan MySQL/MariaDB.
2. Buat database bernama `polly_cafe`, lalu impor file [`polly_cafe.sql`](polly_cafe.sql) melalui phpMyAdmin atau klien MySQL.
3. Sesuaikan koneksi database di [`config/database.php`](config/database.php) dengan host, nama database, username, dan password dari penyedia hosting.
4. Unggah file proyek ke hosting PHP, lalu buka alamat situs dan masuk melalui `login.php`.

Jangan unggah kredensial database ke repositori publik. Di InfinityFree, gunakan nilai koneksi yang ditampilkan pada halaman akun hosting, bukan otomatis menganggap host-nya `localhost`.

## Deploy otomatis ke InfinityFree

Workflow [`.github/workflows/deploy-infinityfree.yml`](.github/workflows/deploy-infinityfree.yml) mengunggah file saat ada push ke branch `main`. Workflow juga dapat dijalankan manual dari tab **Actions** di GitHub. Commit di komputer belum memicu deploy sampai commit tersebut di-push ke GitHub.

Sebelum deploy pertama, tambahkan tiga repository secret di GitHub: buka repo → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**.

| Secret | Isi |
| --- | --- |
| `INFINITYFREE_FTP_USERNAME` | Username FTP dari bagian **FTP Details** InfinityFree. |
| `INFINITYFREE_FTP_PASSWORD` | Password FTP dari bagian **FTP Details**, bukan password login Client Area. |
| `INFINITYFREE_FTP_REMOTE_DIR` | Folder website di server, harus berakhir dengan `htdocs/`, misalnya `htdocs/` atau `polly-cafe.page.gd/htdocs/`. Pastikan sesuai lokasi file situs saat ini di File Manager. |

Workflow memakai `ftpupload.net`, port `21`, dan explicit FTPS. Jangan menaruh password FTP di file workflow atau commit ke repository. Setelah menambahkan secrets, push workflow ini ke branch `main`; periksa hasilnya di tab **Actions**. Jika deploy gagal, buka run tersebut untuk melihat pesan error.

Workflow mengecualikan `config/database.php`, sehingga file koneksi database produksi yang sudah ada di hosting tidak tertimpa oleh konfigurasi lokal di repository. Workflow juga mengecualikan `uploads/` agar gambar menu yang diunggah melalui situs tetap tersimpan. File baru di `uploads/` tidak ikut terdeploy otomatis. Cadangkan file situs di InfinityFree sebelum deploy pertama.

## Akun login

### Admin

Akun Admin disimpan dalam tabel `admin_users`. Tidak ada halaman pendaftaran Admin. Jika tabel tersebut kosong, `login.php` membuat akun awal berikut secara otomatis:

- Username: `admin`
- Password awal: `PollyCafe123!`

Perilaku ini hanya berlaku saat tabel `admin_users` kosong. Jika database diisi dari dump SQL yang sudah berisi baris Admin, akun awal tidak dibuat ulang. Setelah berhasil masuk, ganti password awal dengan password yang kuat.

### Menambah akun Admin di InfinityFree

1. Buat hash password di komputer lokal yang memiliki PHP. Ganti contoh password sebelum menjalankan perintah ini:

   ```powershell
   php -r "echo password_hash('GantiDenganPasswordKuat', PASSWORD_DEFAULT), PHP_EOL;"
   ```

2. Salin hash yang dihasilkan. Di phpMyAdmin InfinityFree, pilih database Polly Cafe, buka tab **SQL**, lalu jalankan perintah berikut setelah mengganti nilai contoh:

   ```sql
   INSERT INTO admin_users (username, password)
   VALUES ('admin_baru', 'TEMPEL_HASH_PASSWORD_DI_SINI');
   ```

3. Masuk menggunakan username dan password asli yang dipakai untuk membuat hash. Database hanya menyimpan hash password.

Jika perintah PHP tidak tersedia, jalankan proyek secara lokal dengan PHP lalu gunakan `password_hash()` untuk membuat hash. Jangan membuat endpoint publik untuk menampilkan atau menyimpan password tanpa perlindungan.

### Mengubah akun Admin

Jalankan melalui tab **SQL** di phpMyAdmin. Sesuaikan kondisi `WHERE` agar menunjuk akun yang benar.

Ubah username:

```sql
UPDATE admin_users
SET username = 'username_baru'
WHERE username = 'username_lama';
```

Untuk mengubah password, buat hash baru dengan perintah PHP di atas, lalu jalankan:

```sql
UPDATE admin_users
SET password = 'TEMPEL_HASH_PASSWORD_DI_SINI'
WHERE username = 'username_admin';
```

Sebaiknya ekspor atau cadangkan database sebelum mengubah data akun. Jika username sudah dipakai akun lain, database akan menolak perubahan karena username harus unik.

### Akun Pemilik

Akun Pemilik disimpan di tabel `users`, memakai alamat email untuk login, dan harus memiliki `role` bernilai `PEMILIK`. Akun dengan role `ADMIN` atau `PEGAWAI` di tabel itu tidak dipakai oleh alur login Admin/Pemilik saat ini. Tidak tersedia halaman pendaftaran akun Pemilik.

## Struktur utama

- `login.php` — login Admin dan Pemilik.
- `index.php` — dashboard Admin.
- `owner/` — dashboard dan laporan Pemilik.
- `menu/`, `ingredients/`, `orders/` — pengelolaan menu, bahan, dan pesanan.
- `pelanggan/` — halaman pemesanan pelanggan.
- `config/database.php` — konfigurasi koneksi database.
- `polly_cafe.sql` — skema dan data awal database.

