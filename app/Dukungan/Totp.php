<?php

namespace App\Dukungan;

/** Kode sekali pakai 6 angka (RFC 6238) untuk aplikasi seperti Google Authenticator. */
class Totp
{
    private const ABJAD = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function rahasia(): string
    {
        $s = '';
        foreach (str_split(random_bytes(20)) as $b) {
            $s .= self::ABJAD[ord($b) & 31];
        }

        return $s;
    }

    public static function kode(string $rahasia, int $langkah): string
    {
        $bit = '';
        foreach (str_split(strtoupper($rahasia)) as $c) {
            $bit .= str_pad(decbin((int) strpos(self::ABJAD, $c)), 5, '0', STR_PAD_LEFT);
        }
        $kunci = '';
        foreach (str_split(substr($bit, 0, intdiv(strlen($bit), 8) * 8), 8) as $b) {
            $kunci .= chr(bindec($b));
        }
        $h = hash_hmac('sha1', pack('J', $langkah), $kunci, true);
        $o = ord($h[19]) & 15;

        return str_pad((string) ((unpack('N', substr($h, $o, 4))[1] & 0x7FFFFFFF) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Mengembalikan langkah waktu yang cocok, atau null. */
    public static function cocok(string $rahasia, string $kode, ?int $waktu = null): ?int
    {
        $kini = intdiv($waktu ?? time(), 30);
        foreach ([0, -1, 1] as $g) {
            if (hash_equals(self::kode($rahasia, $kini + $g), preg_replace('/\D/', '', $kode))) {
                return $kini + $g;
            }
        }

        return null;
    }

    public static function alamat(string $rahasia, string $email, string $aplikasi): string
    {
        return 'otpauth://totp/'.rawurlencode("{$aplikasi}:{$email}")."?secret={$rahasia}&issuer=".rawurlencode($aplikasi);
    }
}
