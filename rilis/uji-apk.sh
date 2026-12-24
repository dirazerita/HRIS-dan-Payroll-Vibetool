#!/usr/bin/env bash
# Pasang berkas APK di emulator yang menyala, buka, dan pastikan halaman masuk beserta mereknya tampil.
set -euo pipefail
adb install "$1"
adb logcat -c
adb shell am start -W -n id.vibetool.hris/.MainActivity
for i in $(seq 1 20); do
  sleep 3
  adb shell uiautomator dump /sdcard/l.xml >/dev/null 2>&1 || continue
  isi=$(adb shell cat /sdcard/l.xml)
  # Emulator yang lambat kadang menampilkan peringatan sistem di atas aplikasi.
  if grep -qE "isn.t responding" <<<"$isi"; then adb shell input keyevent KEYCODE_BACK; continue; fi
  # Judul isian tidak selalu terbaca di sini, jadi yang dihitung kotak isiannya: alamat, email, kata sandi.
  kotak=$(grep -o 'class="android.widget.EditText"' <<<"$isi" | wc -l)
  if [ "$kotak" -ge 3 ] && grep -q 'Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id' <<<"$isi"; then
    if adb logcat -d | grep -A15 'FATAL EXCEPTION'; then exit 1; fi
    echo 'APK terpasang dan halaman masuk tampil'; exit 0
  fi
done
echo 'Halaman masuk tidak ditemukan. Tulisan yang terlihat di layar:'
grep -oE '(text|class|package)="[^"]+"' <<<"${isi:-}" | sort | uniq -c | head -60
adb logcat -d | grep -A15 'FATAL EXCEPTION' || true
exit 1
