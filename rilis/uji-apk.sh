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
  if grep -q 'Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id' <<<"$isi" && grep -q 'Alamat aplikasi' <<<"$isi"; then
    if adb logcat -d | grep -A15 'FATAL EXCEPTION'; then exit 1; fi
    echo 'APK terpasang dan halaman masuk tampil'; exit 0
  fi
done
adb logcat -d | grep -E 'AndroidRuntime|FATAL' | tail -40
exit 1
