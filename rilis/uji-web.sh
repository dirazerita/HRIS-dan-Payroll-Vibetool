#!/usr/bin/env bash
# Pasang dari berkas zip di folder kosong lalu masuk lewat halaman web: ./rilis/uji-web.sh <berkas.zip> contoh|sungguhan
# Untuk "sungguhan", DB_* bisa diisi dari luar supaya memakai MySQL.
set -euo pipefail
zip=$(realpath "$1"); cara=$2; port=${PORT:-8090}; kerja=$(mktemp -d)
cd "$kerja" && unzip -q "$zip" && cd */
test ! -e .env && test -f vendor/autoload.php && test -f public/build/manifest.json
cp .env.example .env
[ -n "${DB_CONNECTION:-}" ] || { export DB_CONNECTION=sqlite; touch database/database.sqlite; }
if [ "$cara" = contoh ]; then
  sed -i 's/^APP_DEMO=.*/APP_DEMO=true/' .env
  php artisan key:generate --force
  php artisan migrate --seed --force >/dev/null
  email=pemilik@contoh.test; sandi=demo12345; tujuan=/
else
  php artisan key:generate --force
  email=pemilik@uji.test
  sandi=$(php artisan hris:pasang --perusahaan='PT Uji Paket' --nama='Pemilik Uji' --email=$email | sed -n 's/^Kata sandi sementara: //p')
  test -n "$sandi"; tujuan=/akun
  php artisan optimize >/dev/null
fi
php artisan serve --port="$port" > server.log 2>&1 & srv=$!
trap 'pkill -P $srv 2>/dev/null || true; kill $srv 2>/dev/null || true' EXIT
a="http://127.0.0.1:$port"
timeout 30 sh -c "until curl -sf $a/up >/dev/null; do sleep 1; done"
c=$(mktemp); h=$(curl -sf -c "$c" "$a/masuk")
grep -q 'Dibuat Oleh : Harindra Darmawan. Powered By' <<<"$h"
for aset in $(grep -oE '/build/assets/[^"]+' <<<"$h" | sort -u); do curl -sf -o /dev/null "$a$aset"; done
if [ "$cara" = sungguhan ] && grep -q demo12345 <<<"$h"; then echo 'Akun contoh tampil di pemasangan sungguhan' >&2; exit 1; fi
token=$(grep -oE 'name="_token" value="[^"]+"' <<<"$h" | head -1 | sed 's/.*value="//;s/"//')
curl -s -o /dev/null -b "$c" -c "$c" --data-urlencode "_token=$token" --data-urlencode "email=$email" --data-urlencode "password=$sandi" "$a/masuk"
akhir=$(curl -sL -o isi.html -b "$c" -c "$c" -w '%{http_code} %{url_effective}' "$a/")
echo "setelah masuk: $akhir"
test "$akhir" = "200 $a$tujuan"
[ "$cara" = contoh ] && for p in karyawan gaji kehadiran saya; do test "$(curl -s -o /dev/null -b "$c" -w '%{http_code}' "$a/$p")" = 200; done
echo "Paket $cara: lolos"
