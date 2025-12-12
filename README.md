# citradesa — Boilerplate (PHP Native)

## Quickstart
1. Salin project ini ke web root kamu.
2. Salin `.env.example` → `.env`, isi kredensial DB.
3. Jalankan SQL: `sql/001_create_admin_users.sql` dan `sql/002_create_users.sql` (opsional via tools).
4. Seed admin: `/tools/seed_admin.php?key=CHANGE_ME&email=admin@example.com&pass=Tes12345!` (ubah SECRET di file dulu).
5. Buka `/admin/login.php` → login.

## Catatan
- CSRF: gunakan `includes/csrf.php` (satu-satunya).
- Handler POST: panggil `csrf_validate_or_die()` sebagai baris pertama.
- Akses admin lindungi pakai `admin/includes/auth.php`.
- Aktifkan canonical HTTPS/host setelah login stabil.
