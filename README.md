# Proyek Akhir SJK PABW - Kelompok 9 (Three Musketeers)

**KopiKita**: sistem POS dan manajemen coffee shop multi-outlet (PHP Native 8.x + MySQL/MariaDB via PDO).

Topologi: `dbserver` (MariaDB), `webserver` (Apache + PHP), `nagios_container` (Nagios Core).

## Anggota Kelompok

| NIM | Nama | Tugas |
|---|---|---|
| 25523049 | Hafidz Taufiqurrahman | Project Manager |
| 25523173 | Hanif Huwaidi Kadzim | Developer |
| 25523232 | Muhammad Dzaky Putra Wando | Developer |
| 23523253 | Rafie Fachrullah Malah | UI/UX & QA |
| 23523237 | Imaduddin Ibnulhakim | System Analyst / Docs |

## Persiapan: File `.env`

Salin `.env.example` menjadi `.env` (PowerShell, dari root repo):

```powershell
Copy-Item apache/.env.example apache/.env
Copy-Item mariadb/.env.example mariadb/.env
```

Lalu isi nilainya:

- `apache/.env`: `DB_PASSWORD`
- `mariadb/.env`: password root, nama database, user, dan password user. Nilai `DB_PASSWORD` harus sama dengan password user.

> **Penting:** `mariadb/docker-compose.db.yml` membaca variabel berawalan `MYSQL_`, sedangkan `.env.example` memakai `MARIADB_`. Di `mariadb/.env`, ganti awalannya menjadi `MYSQL_ROOT_PASSWORD`, `MYSQL_DATABASE`, `MYSQL_USER`, dan `MYSQL_PASSWORD`.

File `.env` berisi rahasia dan **tidak boleh di-commit** (sudah ada di `.gitignore`).

`.env` hanya dipakai oleh Docker. Aplikasi KopiKita membaca koneksinya dari `config/db.php` (`localhost`, user `root`, tanpa password, database `kopikita`).

## Cara Menjalankan Aplikasi (XAMPP)

1. Salin folder `apache/www/projectsjk-kelompok9` ke `C:\xampp\htdocs\` (atau `htdocs` sesuai lokasi XAMPP).
2. Buka XAMPP Control Panel, klik **Start** pada **Apache** dan **MySQL**.
3. Impor `database/schema_mysql.sql`: buka `http://localhost/phpmyadmin`, pilih menu **Import**, pilih file `apache/www/projectsjk-kelompok9/database/schema_mysql.sql`, lalu klik **Import** / **Go**.
4. Buka `http://localhost/projectsjk-kelompok9/`.

> **Peringatan:** impor `schema_mysql.sql` menghapus lalu membuat ulang tabel di database `kopikita`, sehingga data lama hilang.

### Beda `database/` dengan folder `docs...`

| Lokasi (di dalam folder aplikasi) | Database | Kegunaan |
|---|---|---|
| `database/schema_mysql.sql` | `kopikita` | **Dipakai aplikasi.** Impor yang ini. |
| `docs(buat pabw beda sama yg buat expo)/erd/` | `kopikita_db` | Rancangan ERD untuk mata kuliah PABW. Struktur tabelnya berbeda, **jangan** dipakai untuk menjalankan aplikasi. |

### URL Localhost

Jika dijalankan lewat **Docker**: `http://localhost:8080/projectsjk-kelompok9/`
Jika dijalankan lewat **XAMPP**: `http://localhost/projectsjk-kelompok9/`

| Halaman | Path |
|---|---|
| Portal login staf (6 stakeholder) | `index.php` |
| Kasir POS | `pos.php` |
| Dashboard laba-rugi | `dashboard.php` |
| Resep & HPP | `recipes.php` |
| Inventori & stok kritis | `inventory.php` |
| Login member | `member/login.php` |

### Akun Login Pekerja (6 Stakeholder RBAC)

Password default seluruh akun seed pada `database/schema_mysql.sql`: **`password123`** (disimpan sebagai hash bcrypt di database dan diverifikasi via `password_verify()`).

| No | Stakeholder / Peran | Username | Password Default | Nama Lengkap | Outlet | Redirect Utama | Hak Akses Halaman |
|---|---|---|---|---|---|---|---|
| 1 | **Owner** (`owner`) | `owner` | `password123` | Hafidz Taufiqurrahman (Owner) | Semua Outlet (Konsolidasi) | `dashboard.php` | Dashboard, POS, Resep/HPP, Inventori |
| 2 | **Manajer Outlet** (`manajer` / `manager`) | `manajer` | `password123` | Hanif Hanan (Manajer KopiKita 01) | KopiKita Kaliurang (Pusat) | `dashboard.php` | Dashboard, POS, Resep/HPP, Inventori |
| 3 | **Kasir** (`kasir` / `cashier`) | `kasir` | `password123` | Dzaky Kasir (Outlet Kaliurang) | KopiKita Kaliurang (Pusat) | `pos.php` | POS Kasir (`pos.php`) |
| 4 | **Barista** (`barista`) | `barista` | `password123` | Rafie Barista (Outlet Kaliurang) | KopiKita Kaliurang (Pusat) | `pos.php` | POS (read-only checkout) & Resep BOM (`recipes.php`) |
| 5 | **Staf Gudang** (`staff_gudang` / `warehouse`) | `staff_gudang` | `password123` | Imad Gudang (Staff Gudang) | KopiKita Kaliurang (Pusat) | `inventory.php` | Inventori & Stok Kritis (`inventory.php`) |
| 6 | **Akuntan** (`akuntan` / `accountant`) | `akuntan` | `password123` | Siti Akuntan & Auditor | Semua Outlet (Konsolidasi) | `dashboard.php` | Dashboard Penjualan & Laba-Rugi (`dashboard.php` read-only) |

### Akun Seed Member (Portal Member)

Portal Member (terpisah dari login staf): `member/login.php`

| Kode Member | Nama | Nomor HP | PIN Default | Tier Awal | Poin Awal |
|---|---|---|---|---|---|
| `KK-MBR-0001` | Raka Pratama | `081234567890` | `123456` | Gold | 250 |
| `KK-MBR-0002` | Siti Aisyah | `081298765432` | `123456` | Bronze | 60 |

> **Catatan Pengujian Lokal:** Pengujian integrasi **POS Kasir** dan **Portal Member** harus dijalankan di instance Docker MariaDB yang **sama** (satu `localhost:8080` yang sama). Member yang didaftarkan di laptop/container lain tidak otomatis tersinkron ke database lokal kamu.

## Cara Menjalankan di Docker

Pastikan Docker Desktop sudah menyala dan file `apache/.env` serta `mariadb/.env` sudah terisi.

```powershell
# 1. Buat network (cukup sekali pertama kali)
docker network create kelompok9

# 2. Jalankan MariaDB, Apache+PHP, dan Nagios
docker compose -f mariadb/docker-compose.db.yml up -d
docker compose -f apache/docker-compose.web.yml up -d --build
docker compose -f nagios/docker-compose.nagios.yml up -d

# 3. Cek status container
docker ps
```

Jika database `kopikita` belum diimpor ke container `dbserver`, impor sekali dari `database/schema_mysql.sql`:

```powershell
# Ganti <root_password> sesuai MYSQL_ROOT_PASSWORD di mariadb/.env
Get-Content apache/www/projectsjk-kelompok9/database/schema_mysql.sql | docker exec -i dbserver mariadb -u root -p<root_password>
```

Akses di browser:

- Aplikasi KopiKita: `http://localhost:8080/projectsjk-kelompok9/`
- Tes koneksi web ke database: `http://localhost:8080/cek-db.php`
- Nagios Core: `http://localhost:8000`

Untuk menghentikan container:

```powershell
docker compose -f nagios/docker-compose.nagios.yml down
docker compose -f apache/docker-compose.web.yml down
docker compose -f mariadb/docker-compose.db.yml down
```

## Dokumentasi API

Base URL: `http://localhost/projectsjk-kelompok9/`. Respons berformat JSON. Contoh di bawah disusun dari kode dan data awal `schema_mysql.sql`.

Angka desimal dari database dikirim sebagai string (mis. `"20000.00"`).

> Catatan keamanan: kedua endpoint ini belum memeriksa login/peran. Gunakan hanya di lingkungan lokal.

### `api/products.php`

| Method | URL | Fungsi |
|---|---|---|
| GET | `api/products.php` | Daftar menu aktif + HPP dan margin |
| GET | `api/products.php?id=1` | Detail menu + resep (BOM) |
| POST | `api/products.php?action=create` | Tambah menu |
| POST | `api/products.php?action=update` | Ubah menu |
| POST | `api/products.php?action=delete` | Hapus / arsipkan menu |

**GET `api/products.php`** (dipotong, satu item)

```json
[
  {
    "id": 1,
    "category_id": 1,
    "code": "PRD-01",
    "name": "Kopi Susu Gula Aren (Es)",
    "description": "Signature espresso dengan susu segar dan aren murni khas KopiKita",
    "price": "20000.00",
    "image_url": "kopsus-aren.jpg",
    "is_active": 1,
    "created_at": "2026-12-16 10:00:00",
    "category_name": "Coffee Espresso Based",
    "dynamic_hpp": 8410,
    "gross_margin": 11590,
    "margin_pct": 58
  }
]
```

**GET `api/products.php?id=1`** (`product` dan `recipes` dipotong)

```json
{
  "product": { "id": 1, "code": "PRD-01", "name": "Kopi Susu Gula Aren (Es)", "price": "20000.00" },
  "recipes": [
    {
      "id": 1,
      "dosage": "18.0000",
      "ingredient_id": 1,
      "ingredient_sku": "ING-01",
      "ingredient_name": "Biji Kopi House Blend (Arabica-Robusta)",
      "unit": "gram",
      "cost_per_unit": "220.0000",
      "subtotal_cost": "3960.00000000"
    }
  ],
  "total_hpp": 8410
}
```

**POST `api/products.php?action=create`**

Request (`name` wajib; `code` dibuat otomatis jika kosong):

```json
{
  "name": "Es Kopi Karamel",
  "category_id": 1,
  "price": 25000,
  "description": "Kopi susu dengan sirup karamel",
  "recipes": [
    { "ingredient_id": 1, "dosage": 18 },
    { "ingredient_id": 3, "dosage": 120 },
    { "ingredient_id": 5, "dosage": 20 },
    { "ingredient_id": 7, "dosage": 1 }
  ]
}
```

Response:

```json
{
  "message": "Menu baru dan resep BOM berhasil ditambahkan!",
  "menu_id": 7,
  "code": "PRD-07",
  "name": "Es Kopi Karamel",
  "hpp": 9010
}
```

**POST `api/products.php?action=update`**: body sama seperti `create` ditambah `"id"`. Resep lama diganti seluruhnya, jadi `recipes` harus dikirim lengkap.

```json
{ "message": "Menu dan resep BOM berhasil diperbarui!", "menu_id": 7, "hpp": 9010 }
```

**POST `api/products.php?action=delete`**: request `{ "id": 7 }`

```json
{ "message": "Menu dan resep BOM berhasil dihapus permanen." }
```

Menu yang sudah pernah terjual hanya dinonaktifkan.

**Contoh error**: `404` `{ "error": "Produk tidak ditemukan" }`, `400` `{ "error": "Nama menu wajib diisi." }`

### `api/inventory.php`

| Method | URL | Fungsi |
|---|---|---|
| GET | `api/inventory.php?outlet_id=1` | Daftar stok (tanpa `outlet_id` = semua cabang) |
| GET | `api/inventory.php?action=critical-alerts` | Stok di bawah / sama dengan batas minimum |
| POST | `api/inventory.php` | Restok barang masuk |
| POST | `api/inventory.php?action=create` | Tambah bahan baku |
| POST | `api/inventory.php?action=update` | Ubah bahan / stok opname |
| POST | `api/inventory.php?action=delete` | Hapus bahan baku |

**GET `api/inventory.php?outlet_id=1`** (dipotong, satu item)

```json
[
  {
    "ingredient_id": 1,
    "sku": "ING-01",
    "ingredient_name": "Biji Kopi House Blend (Arabica-Robusta)",
    "unit": "gram",
    "cost_per_unit": "220.0000",
    "min_stock_alert": "500.00",
    "outlet_id": 1,
    "outlet_name": "KopiKita Kaliurang (Pusat)",
    "current_stock": "3000.00",
    "is_critical": 0
  }
]
```

**GET `api/inventory.php?action=critical-alerts`**: mengembalikan `[]` jika tidak ada stok kritis (kondisi data awal). Jika ada, isinya seperti daftar stok tanpa `is_critical`.

**POST `api/inventory.php`** (restok)

Request (`new_cost_per_unit` dan `notes` opsional):

```json
{ "outlet_id": 1, "ingredient_id": 1, "quantity": 1000, "new_cost_per_unit": 230, "notes": "Restok mingguan" }
```

Response:

```json
{
  "message": "Stok bahan baku berhasil ditambahkan dan HPP otomatis terkalkulasi ulang!",
  "reference_id": "RESTOCK-20261216-1797386400"
}
```

**POST `?action=create`**

```json
{ "name": "Bubuk Cokelat", "unit": "gram", "cost_per_unit": 150, "min_stock_alert": 200, "initial_stock": 1000, "outlet_id": 1 }
```

```json
{ "message": "Bahan baku baru berhasil ditambahkan ke inventori seluruh cabang!", "ingredient_id": 9, "sku": "ING-09", "name": "Bubuk Cokelat" }
```

**POST `?action=update`** (`id`, `name`, dan `unit` sebaiknya selalu dikirim)

```json
{ "id": 1, "name": "Biji Kopi House Blend (Arabica-Robusta)", "unit": "gram", "outlet_id": 1, "current_stock": 2800 }
```

```json
{ "message": "Data bahan baku & stok berhasil diperbarui!" }
```

**POST `?action=delete`**: request `{ "id": 9 }`

```json
{ "message": "Bahan baku berhasil dihapus dari sistem." }
```

Bahan yang masih dipakai resep tidak bisa dihapus (`400`).

**Contoh error restok** (`400`): `{ "error": "Data restok belum lengkap atau kuantitas tidak valid." }`

## Kontribusi Anggota

- **Hafidz Taufiqurrahman (25523049)** — *Project Manager*: Pengembangan 6 fitur wajib MVP (F01–F06), migrasi & routing Docker Compose, konfigurasi `.env.example` & `config/db.php`, perbaikan keamanan autentikasi, dan integrasi PR tim.
- **Hanif Huwaidi Kadzim (25523173)** — *Lead Developer*: Pembuatan prototipe modul Member (`member/*`), perbaikan hash bcrypt & *seed data* stok kritis pada `database/schema_mysql.sql`, serta uji impor MariaDB Docker.
- **Muhammad Dzaky Putra Wando (25523232)** — *Developer*: Pengamanan endpoint REST API (`requireApiAuth` pada `api/products.php`, `api/pos.php`, `api/inventory.php`) dan pengujian respon JSON API di Docker.
- **Rafie Fachrullah Malah (23523253)** — *UI/UX & QA*: Pembersihan file sisa, penerapan *XSS hardening* (`htmlspecialchars`), pengujian alur *end-to-end*, dan dokumentasi tangkapan layar aplikasi.
- **Imaduddin Ibnulhakim (23523237)** — *System Analyst*: Penyusunan dokumentasi `README.md` (panduan Docker Compose, setup `.env`, impor DB, dokumentasi JSON API) dan draf laporan progres.
