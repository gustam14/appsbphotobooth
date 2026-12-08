# Deploy via GitHub → cPanel (2 pilihan, pilih SATU)

## Pilihan A — cPanel Git Version Control (paling simpel, tanpa FTP)

1. Buat repo **private** di github.com (nama bebas, mis. `booth-clone`), jangan centang README.
2. Push project ini ke repo itu (perintah ada di bawah, dari folder project).
3. Di cPanel: **Git Version Control > Create**:
   - Clone URL: URL HTTPS repo kamu (`https://github.com/gustam14/appsbphotobooth.git`)
   - Repository Path: mis. `repositories/booth-clone`
   - Repo private → cPanel akan minta deploy key: copy key yang ditampilkan cPanel, paste di GitHub repo > Settings > Deploy keys > Add (centang read-only saja cukup).
4. Edit `.cpanel.yml` di repo: ganti `DEPLOYPATH` dengan path folder web staging kamu, commit + push.
5. Di cPanel > Git Version Control > Manage > **Update from Remote**, lalu tab **Deployment > Deploy HEAD Commit**.
6. Sekali saja secara manual: buat DB + import `replica/schema-mysql.sql` via phpMyAdmin, dan upload `private/config.php` (dari `backend-php/private/config.example.php`) ke satu folder DI ATAS folder web. Config & database TIDAK ikut git — memang disengaja, isinya rahasia.
7. Update berikutnya: `git push` → cPanel > Update from Remote > Deploy. Selesai.

## Pilihan B — GitHub Actions + FTP (otomatis tiap push)

1. Sama: buat repo private, push project ini.
2. cPanel > FTP Accounts: buat akun FTP yang folder-nya langsung menunjuk folder web staging.
3. GitHub repo > Settings > Secrets and variables > Actions: buat `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` (lihat komentar di `.github/workflows/deploy-staging.yml`).
4. Push ke branch `main` → tab Actions di GitHub menjalankan deploy otomatis.
5. Langkah manual sekali (DB, schema, config.php) sama seperti Pilihan A poin 6.

## Push pertama (dari folder project ini)

```bash
git remote add origin https://github.com/gustam14/appsbphotobooth.git
git branch -M main
git push -u origin main
```

Ganti gustam14 (sudah terisi). GitHub akan minta login — pakai
browser/credential manager kamu sendiri; jangan kirim token/password ke chat.
