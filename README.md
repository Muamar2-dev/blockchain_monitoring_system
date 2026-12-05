# Blockchain Monitoring System

## 1. Nama Aplikasi
**Blockchain Monitoring System**

## 2. Deskripsi Aplikasi
Blockchain Monitoring System merupakan aplikasi berbasis web yang digunakan untuk memantau dan mengeksplorasi informasi transaksi blockchain, khususnya pada jaringan BNB Smart Chain. Aplikasi menyediakan informasi jaringan, alamat wallet, transaksi, serta status aktivitas blockchain melalui integrasi API dan RPC.

## 3. Fitur Utama
- **Dashboard:** Menampilkan ringkasan statistik dan aktivitas blockchain secara langsung.
- **Blockchain Explorer:** Pencarian alamat wallet, transaction hash, dan block number.
- **Wallet Management:** Mengelola alamat wallet yang akan dipantau.
- **Transaction Monitoring:** Memantau transaksi masuk dan keluar serta riwayat transaksi.
- **Network Management:** Mengelola konfigurasi jaringan blockchain dan provider.
- **Light & Dark Theme:** Menyediakan pilihan tampilan terang dan gelap.
- **Role-Based Access:** Pengaturan akses berdasarkan Guest, User, dan Admin.

## 4. Teknologi yang Digunakan
- PHP
- Laravel
- MySQL
- HTML, CSS, JavaScript
- Bootstrap
- Git dan GitHub
- BNB Smart Chain RPC
- Ankr Advanced API

## 5. Cara Menjalankan Aplikasi

### Persyaratan
- PHP sesuai versi yang dibutuhkan proyek.
- Composer
- Node.js dan NPM
- MySQL
- Git

### Instalasi

1. Clone repository:
   ``` git clone https://github.com/Muamar2-dev/blockchain_monitoring_system.git ```

2. Masuk ke direktori proyek:
   ``` cd cd blockchain_monitoring_system ```

3. Instal dependency PHP:
   ``` composer install ```

4. Salin file konfigurasi:
   ``` copy .env.example .env ```

5. Buat application key:
   ``` php artisan key:generate ```

6. Atur konfigurasi database dan API pada file `.env`.

7. Jalankan migrasi database:
   ``` php artisan migrate --seed ```

8. Instal dependency frontend:
   ``` npm install ```

9. Build asset:
   ``` npm run build ```

10. Jalankan aplikasi:
    ``` php artisan serve ```

11. Buka aplikasi melalui:
    `http://127.0.0.1:8000`

## 6. Anggota Kelompok
- Muamar Adrian Alghifari(10124165): Pengembangan fitur Authentication (register, login, logout), middleware hak akses Admin dan User, CRUD Network, pengaturan database Network, serta konfigurasi jaringan blockchain.
- Mochamad Teghar Saputra J(10124192): Pengembangan CRUD Wallet, fitur Dashboard, Blockchain Explorer, Monitoring Transaksi, detail transaksi, riwayat transaksi, integrasi Blockchain API, dan validasi alamat wallet serta hash transaksi.

## 7. Catatan Keamanan
- Jangan mengunggah file `.env` ke repository.
- Jangan membagikan API key, password, atau credential database.
- Gunakan `.env.example` sebagai contoh konfigurasi tanpa nilai rahasia.