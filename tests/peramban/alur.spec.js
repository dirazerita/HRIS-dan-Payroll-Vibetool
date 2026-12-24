import { test, expect } from '@playwright/test';

const HP = { width: 390, height: 844 };
const LAYAR = { width: 1360, height: 850 };

async function masuk(page, akun) {
    await page.context().clearCookies();
    await page.goto('/masuk');
    await page.getByLabel('Email').fill(`${akun}@contoh.test`);
    await page.getByLabel('Kata sandi').fill('demo12345');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL((u) => !u.pathname.startsWith('/masuk'));
}

/** Halaman tidak boleh memunculkan kesalahan skrip dan tidak boleh melebar melebihi layar. */
async function periksa(page, alamat, ukuran, nama) {
    const galat = [];
    const dengar = (e) => galat.push(String(e));
    const konsol = (m) => m.type() === 'error' && !/tile|ERR_|Failed to load resource/.test(m.text()) && galat.push(m.text());
    page.on('pageerror', dengar);
    page.on('console', konsol);
    await page.setViewportSize(ukuran);
    const r = await page.goto(alamat);
    expect(r.status(), alamat).toBe(200);
    await page.waitForTimeout(350);
    if (nama) await page.screenshot({ path: `hasil-uji/gambar/${nama}.png` });
    const lebih = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    page.off('pageerror', dengar);
    page.off('console', konsol);
    expect.soft(galat, `skrip di ${alamat}`).toEqual([]);
    expect.soft(lebih, `${alamat} melebar di layar ${ukuran.width}`).toBeLessThanOrEqual(1);
}

const HALAMAN = {
    pemilik: ['/', '/karyawan', '/karyawan/3', '/m/karyawan/3/ubah', '/m/alur_persetujuan/1/ubah', '/bagan', '/kehadiran', '/kehadiran/rekap', '/kehadiran/peta', '/jadwal', '/kalender', '/cuti/saldo', '/gaji', '/gaji/13', '/pajak', '/aturan', '/aturan/1', '/kalkulator', '/phk', '/rekrutmen', '/kinerja', '/talenta', '/keahlian', '/tiket', '/pelanggaran', '/papan-tugas', '/analitik', '/laporan', '/laporan/kustom/baru', '/pengaturan', '/pengguna', '/peran', '/audit', '/m/cuti', '/m/lowongan', '/suasana'],
    karyawan: ['/saya', '/saya/kehadiran', '/saya/pengajuan', '/saya/ajukan/cuti', '/saya/ajukan/klaim', '/saya/slip', '/saya/profil', '/saya/lainnya', '/saya/linimasa', '/saya/pujian', '/saya/kursus', '/saya/kinerja', '/saya/kalender', '/saya/direktori', '/saya/tiket', '/saya/asisten', '/saya/wajah', '/saya/kunjungan', '/saya/ruang', '/akun'],
};

for (const [akun, daftar] of Object.entries(HALAMAN)) {
    test(`tampilan ${akun}`, async ({ page }) => {
        test.setTimeout(300_000);
        await masuk(page, akun);
        for (const h of daftar) {
            const n = `${akun}${h.replace(/\W+/g, '-')}`;
            await periksa(page, h, LAYAR, `${n}-layar`);
            await periksa(page, h, HP, `${n}-hp`);
        }
    });
}

test('halaman publik dan merek', async ({ page }) => {
    for (const h of ['/masuk', '/karier', '/lapor', '/lupa-sandi']) {
        await periksa(page, h, LAYAR, `publik${h.replace(/\W+/g, '-')}-layar`);
        await periksa(page, h, HP, `publik${h.replace(/\W+/g, '-')}-hp`);
        await expect(page.locator('body')).toContainText('Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id');
    }
});

test('absen dengan kamera dan lokasi, termasuk saat internet putus', async ({ page, context }) => {
    await page.setViewportSize(HP);
    await masuk(page, 'lestari');
    await page.goto('/saya');
    await expect(page.getByText('Lokasi terbaca')).toBeVisible();
    await page.waitForTimeout(1500);
    await context.setOffline(true);
    await page.getByRole('button', { name: 'Simpan masuk' }).click();
    await expect(page.getByText('absen menunggu dikirim')).toBeVisible();
    await page.screenshot({ path: 'hasil-uji/gambar/absen-luring.png' });
    const kirim = page.waitForResponse((r) => r.url().endsWith('/saya/absen'));
    await context.setOffline(false);
    const r = await kirim;
    expect(r.status(), await r.text()).toBe(200);
    await page.waitForTimeout(2500);
    await page.goto('/saya');
    await expect(page.getByRole('button', { name: 'Absen pulang' })).toBeVisible();
    await page.screenshot({ path: 'hasil-uji/gambar/absen-terkirim.png' });
});

test('formulir berisi baris bisa ditambah dan disimpan', async ({ page }) => {
    await page.setViewportSize(LAYAR);
    await masuk(page, 'pemilik');
    await page.goto('/m/alur_persetujuan/1/ubah');
    const sebelum = await page.locator('[name^="langkah["][name$="[penyetuju]"]').count();
    expect(sebelum).toBeGreaterThan(0);
    await page.getByRole('button', { name: 'Tambah baris' }).click();
    await page.locator('[name^="langkah["][name$="[penyetuju]"]').last().fill('hr');
    await page.getByRole('button', { name: 'Simpan' }).click();
    await expect(page.getByText('sudah diperbarui')).toBeVisible();
    await page.goto('/m/alur_persetujuan/1/ubah');
    await expect(page.locator('[name^="langkah["][name$="[penyetuju]"]')).toHaveCount(sebelum + 1);
});

test('gaji diajukan HR, disetujui keuangan, dan tidak bisa ditandai dibayar pada mode contoh', async ({ page }) => {
    await page.setViewportSize(LAYAR);
    page.on('dialog', (d) => d.accept());
    await masuk(page, 'hr');
    await page.goto('/gaji');
    await page.getByRole('link', { name: /Gaji Desember 2026 kantor/ }).first().click();
    const u = page.url();
    await page.getByRole('button', { name: /^Ajukan/ }).first().click();
    await page.waitForLoadState('load');
    await expect(page.locator('main')).toContainText(/diajukan|Menunggu/i);
    await masuk(page, 'keuangan');
    await page.goto(u);
    await page.getByRole('button', { name: /^Setujui/ }).first().click();
    await page.waitForLoadState('load');
    await page.screenshot({ path: 'hasil-uji/gambar/gaji-disetujui.png', fullPage: true });
    await page.getByLabel(/bukti/i).first().fill('UJI-1');
    await page.getByRole('button', { name: /dibayar/i }).first().click();
    await page.waitForLoadState('load');
    await expect(page.locator('main')).toContainText(/contoh/i);
    await page.screenshot({ path: 'hasil-uji/gambar/gaji-tidak-dibayar.png' });
});
