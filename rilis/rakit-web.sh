#!/usr/bin/env bash
# Rakit paket web siap pasang: ./rilis/rakit-web.sh <versi> <folder tujuan>
# Isinya kode dari commit saat ini ditambah pustaka PHP. Berkas lokal seperti .env dan basis data tidak ikut.
set -euo pipefail
versi=$1; tujuan=$(realpath -m "$2"); akar=$(git rev-parse --show-toplevel)
nama="hris-payroll-vibetool-$versi"; kerja=$(mktemp -d)
cd "$akar"
mkdir -p "$tujuan" "$kerja/$nama"
git archive HEAD -- . ':!android' ':!tests' ':!rilis' ':!phpunit.xml' ':!playwright.config.js' ':!.gitattributes' ':!.editorconfig' ':!.npmrc' | tar -x -C "$kerja/$nama"
cd "$kerja/$nama"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist
echo "$versi" > VERSI
# Tidak boleh ada kunci, basis data, atau unggahan di dalam paket.
if find . -path ./vendor -prune -o \( -name '.env' -o -name '*.sqlite' -o -name '*.log' -o -name '*.key' -o -name '*.pem' -o -name '*.jks' \) -print | grep .; then
  echo 'Berkas lokal ikut terbawa.' >&2; exit 1
fi
rm -f "$tujuan/$nama.zip"
cd "$kerja" && zip -qr "$tujuan/$nama.zip" "$nama"
ls -l "$tujuan/$nama.zip"
