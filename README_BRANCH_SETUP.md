# Smartic Agro V2 — pemisahan branch

Paket ini disusun menjadi dua direktori sumber terpisah:
- `frontend/frontend-mobile/` — aplikasi Flutter. Entry point baru memakai `lib/redesigned_mobile_flow.dart`; file UI lama tetap tersimpan dengan nama semula.
- `backend/backend/` dan `backend/backend-no-auth/` — layanan backend.

## Membuat dua branch pada repository GitHub yang sama
Jalankan dari clone repository utama. Pastikan perubahan lokal penting sudah di-commit/backup.

### Branch frontend
Salin isi `frontend/frontend-mobile/` ke direktori `frontend-mobile/` di clone repository, lalu:
```bash
git switch --orphan frontend
git rm -rf .
# salin folder frontend-mobile hasil paket ke root clone
git add frontend-mobile
git commit -m "Add Smartic Agro Flutter frontend"
git push -u origin frontend
```

### Branch backend
Buat clone kedua dari repository yang sama atau kembali ke clone awal, lalu:
```bash
git switch --orphan backend
git rm -rf .
# salin folder backend/backend dan backend/backend-no-auth ke root clone
git add backend backend-no-auth
git commit -m "Add Smartic Agro backend services"
git push -u origin backend
```

Jangan ikut mengunggah `.env`; buat `.env` lokal dari `.env.example` dan isi kredensial sendiri.

## Catatan UI
Home baru tidak memiliki kartu cuaca, suhu cuaca, kondisi cuaca, atau ikon cuaca. Tampilan mengikuti referensi: hijau-krem, brand di header, sapaan, ringkasan lahan, akurasi, rekomendasi tanaman, dan navigasi Home/History. Autentikasi menggunakan `AuthService` project yang sudah ada. Histori menampilkan catatan profil lahan lokal (`smartic_v2_land_profiles`).
