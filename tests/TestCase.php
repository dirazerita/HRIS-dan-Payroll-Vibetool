<?php

namespace Tests;

use App\Dukungan\Lingkup;
use App\Layanan\Kehadiran;
use App\Models\Karyawan;
use App\Models\User;
use App\Penggajian\Regulasi;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;

abstract class TestCase extends BaseTestCase
{
    /** Data contoh dan tanggal tetap, supaya hasil uji tidak berubah dari hari ke hari. */
    protected bool $seed = true;

    protected function setUpTraits()
    {
        Carbon::setTestNow('2026-12-24 09:00:00');
        // Regulasi, jadwal, dan lingkup disimpan di memori; kosongkan supaya tidak terbawa antar uji.
        Lingkup::segarkan();
        Kehadiran::segarkan();
        Regulasi::segarkan();

        return parent::setUpTraits();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Carbon::setTestNow();
    }

    protected function sebagai(string $akun): static
    {
        Lingkup::segarkan();

        return $this->actingAs(User::where('email', "$akun@contoh.test")->firstOrFail());
    }

    protected function orang(string $nama): Karyawan
    {
        return Karyawan::where('nama', 'like', "$nama%")->firstOrFail();
    }
}
