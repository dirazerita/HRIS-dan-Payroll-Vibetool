@props(['judul'])
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#0a4a37">
<title>{{ $judul }} · {{ \App\Models\Pengaturan::ambil('nama_aplikasi') }}</title>
<link rel="manifest" href="/manifest.webmanifest"><link rel="icon" href="/ikon/ikon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="/ikon/ikon-192.png">
@vite(['resources/css/app.css', 'resources/js/app.js'])
{{ $slot }}
</head>
