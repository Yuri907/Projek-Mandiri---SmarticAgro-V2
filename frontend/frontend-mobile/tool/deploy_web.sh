#!/usr/bin/env bash
# Build Flutter web lalu pasang ke VPS: https://smarticagro-v2.duckdns.org/app/
#
# Pemakaian (Git Bash, dari folder mana saja):
#   bash frontend/frontend-mobile/tool/deploy_web.sh
#
# Nginx di server menyimpan file .js di browser selama 30 hari. Supaya HP
# langsung dapat versi baru, main.dart.js dan flutter_bootstrap.js diberi nama
# baru setiap deploy (index.html tidak di-cache lama, jadi selalu menunjuk ke
# nama terbaru).
set -euo pipefail
# Git Bash: jangan ubah "/app/" menjadi path Windows (C:/Program Files/Git/app/).
export MSYS_NO_PATHCONV=1

cd "$(dirname "$0")/.."

FLUTTER="${FLUTTER:-D:/flutter/flutter/bin/flutter.bat}"
HOST="${DEPLOY_HOST:-ubuntu@43.173.30.155}"
KEY="${DEPLOY_KEY:-$HOME/.ssh/smarticagro_vps}"
DEST=/var/www/smarticagro/public/app

"$FLUTTER" build web --release --base-href /app/ --no-wasm-dry-run

V=$(date +%Y%m%d%H%M%S)
(
  cd build/web
  mv main.dart.js "main.$V.dart.js"
  sed -i "s/\"mainJsPath\":\"main.dart.js\"/\"mainJsPath\":\"main.$V.dart.js\"/" flutter_bootstrap.js
  grep -q "main.$V.dart.js" flutter_bootstrap.js || { echo "Gagal mengganti mainJsPath"; exit 1; }
  mv flutter_bootstrap.js "flutter_bootstrap.$V.js"
  sed -i "s/src=\"flutter_bootstrap.js\"/src=\"flutter_bootstrap.$V.js\"/" index.html
  grep -q "flutter_bootstrap.$V.js" index.html || { echo "Gagal mengganti flutter_bootstrap.js"; exit 1; }
)

# Sertakan APK (dari "flutter build apk --release") untuk tombol Download aplikasi.
# Folder app/ di server diganti utuh, jadi APK harus ikut di setiap deploy.
APK=build/app/outputs/flutter-apk/app-release.apk
if [ -f "$APK" ]; then
  cp "$APK" build/web/smartic-agro.apk
  echo "APK disertakan: $(date -r "$APK" '+%Y-%m-%d %H:%M') ($(du -h "$APK" | cut -f1))"
else
  echo "PERINGATAN: $APK belum ada; tombol Download APK akan 404. Jalankan: flutter build apk --release"
fi

tar -czf build/web.tgz -C build/web .
scp -i "$KEY" -q build/web.tgz "$HOST:/tmp/smartic-web.tgz"
# Ekstrak ke folder baru dulu, baru ditukar, supaya situs tidak sempat rusak.
ssh -i "$KEY" "$HOST" "set -e
  rm -rf $DEST.new $DEST.old
  mkdir $DEST.new
  tar -xzf /tmp/smartic-web.tgz -C $DEST.new
  chmod -R a+rX $DEST.new
  if [ -d $DEST ]; then mv $DEST $DEST.old; fi
  mv $DEST.new $DEST
  rm -rf $DEST.old /tmp/smartic-web.tgz"
rm build/web.tgz

echo "Selesai: https://smarticagro-v2.duckdns.org/app/ (versi $V)"
