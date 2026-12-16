# Proyek Akhir SJK - kelompok9 (Three Muskeeter)

Topologi: dbserver (MariaDB), webserver (Apache + PHP), nagios_container (Nagios Core)

## Anggota Kelompok
| NIM | Nama | Tugas |
|25523049|Hafidz Taufiqurrahman|Project Manager|
|25523173|Hanif Huwaidi Kadzim|Developer|
|25523232|Muhammad Dzaky Putra Wando|Developer|
|23523253|Rafie Fachrullah Malah|UI/UX & QA|
|23523237||System Analyst|

## Cara Menjalankan

Jalankan semua perintah di PowerShell dari folder hasil clone.

1. Buat jaringan Docker (jika belum ada):

```powershell
docker network create kelompok9
```

2. Salin `.env.example` menjadi `.env` di folder `mariadb` dan `apache`, lalu isi password-nya. Nama variabel di `.env` harus sama dengan yang dipakai di file compose masing-masing. File `docker-compose.db.yml` membaca `MYSQL_ROOT_PASSWORD`, `MYSQL_DATABASE`, `MYSQL_USER`, dan `MYSQL_PASSWORD`, sedangkan `docker-compose.web.yml` membaca `DB_PASSWORD`.

```powershell
copy mariadb\.env.example mariadb\.env
copy apache\.env.example apache\.env
```

3. Jalankan database (folder `mariadb`):

```powershell
cd mariadb
docker compose -f docker-compose.db.yml up -d
```

4. Jalankan web server (folder `apache`):

```powershell
cd ..\apache
docker compose -f docker-compose.web.yml up -d
```

5. Jalankan Nagios (folder `nagios`):

```powershell
cd ..\nagios
docker compose -f docker-compose.nagios.yml up -d
```

6. Pengecekan: buka `http://localhost:8080/cek-db.php` (harus tampil BERHASIL) dan `http://localhost:8000/` untuk Nagios.
