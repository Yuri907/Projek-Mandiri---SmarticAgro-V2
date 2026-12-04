# Smartic Agro V2 - perbaikan awal

## Frontend
Folder: `frontend/frontend-mobile`
Perbaikan:
- Memperbaiki kurung berlebih pada halaman Welcome di `lib/redesigned_mobile_flow.dart`.
- Mengganti ikon `Icons.watermelon` yang tidak tersedia.
- Menyesuaikan pembacaan profil dengan bentuk response backend (`data.user`).
- Menyesuaikan URL prediksi ke route backend yang benar: `/api/prediction/predict` dan `/api/prediction/predict/latest`.

Jalankan:
```powershell
cd frontend\frontend-mobile
& "D:\Flutter\flutter\bin\flutter.bat" pub get
& "D:\Flutter\flutter\bin\flutter.bat" run -d chrome --dart-define=SMARTIC_API_URL=http://localhost:5010
```

## Backend
Folder: `backend/backend`
Periksa `.env.example`, salin menjadi `.env`, lalu isi konfigurasi PostgreSQL, JWT, dan MQTT milik sendiri. Jangan commit `.env`.
Jalankan:
```powershell
cd backend\backend
npm install
npm run dev
```

Backend yang ada di arsip menggunakan Express + PostgreSQL + MQTT + service prediksi Python. Pastikan PostgreSQL dan broker MQTT sudah aktif dan konfigurasi `.env` sesuai sebelum menguji login, sensor, dan prediksi.

## Catatan validasi
Perbaikan ini mengatasi error kompilasi yang terlihat pada log pengguna dan mismatch URL prediksi/profil yang ditemukan saat inspeksi. Seluruh alur runtime belum dapat dinyatakan tervalidasi tanpa menjalankan backend dengan database, broker MQTT, dan konfigurasi lokal pengguna.
