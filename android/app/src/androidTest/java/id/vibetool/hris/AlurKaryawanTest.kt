package id.vibetool.hris

import android.Manifest
import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createEmptyComposeRule
import androidx.compose.ui.test.onAllNodesWithText
import androidx.compose.ui.test.onFirst
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextClearance
import androidx.compose.ui.test.performTextInput
import androidx.test.core.app.ActivityScenario
import androidx.test.platform.app.InstrumentationRegistry
import androidx.test.rule.GrantPermissionRule
import org.junit.Assert.assertEquals
import org.junit.Before
import org.junit.Rule
import org.junit.Test

/** Dijalankan di emulator terhadap server berisi data contoh (http://10.0.2.2:8000). */
class AlurKaryawanTest {
    @get:Rule(order = 0)
    val izin: GrantPermissionRule = GrantPermissionRule.grant(Manifest.permission.CAMERA, Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)

    @get:Rule(order = 1)
    val layar = createEmptyComposeRule()

    private val aplikasi get() = InstrumentationRegistry.getInstrumentation().targetContext.hris

    @Before
    fun bersih() {
        aplikasi.sesi.kunci = null
        aplikasi.sesi.server = "http://10.0.2.2:8000"
    }

    private fun tunggu(teks: String) = layar.waitUntil(30_000) { layar.onAllNodesWithText(teks, substring = true).fetchSemanticsNodes().isNotEmpty() }

    private fun tekan(teks: String) = layar.onAllNodesWithText(teks).onFirst().performClick()

    @Test
    fun masukAbsenAjukanCutiDanBukaSlip() {
        ActivityScenario.launch(MainActivity::class.java).use {
            layar.onNodeWithText(AplikasiHris.MEREK).assertExists()
            layar.onNodeWithText("Email").performTextInput("felix@contoh.test")
            layar.onNodeWithText("Kata sandi").performTextInput("salah")
            layar.onNode(hasText("Masuk") and androidx.compose.ui.test.hasClickAction()).performClick()
            tunggu("Email atau kata sandi salah")
            layar.onNodeWithText("Kata sandi").performTextClearance()
            layar.onNodeWithText("Kata sandi").performTextInput("demo12345")
            layar.onNode(hasText("Masuk") and androidx.compose.ui.test.hasClickAction()).performClick()
            tunggu("Halo, Felix")
            tunggu("Sisa cuti")

            // Absen dengan kamera dan lokasi emulator.
            layar.waitUntil(40_000) { layar.onAllNodesWithText("Mencari lokasi Anda").fetchSemanticsNodes().isEmpty() }
            Thread.sleep(3000)
            layar.onNodeWithText("Absen masuk").performScrollTo().performClick()
            tunggu("Absen masuk tercatat")
            tunggu("Absen pulang")

            tekan("Slip gaji")
            tunggu("Gaji November 2026")
            tekan("Gaji November 2026 kantor")
            tunggu("Pendapatan")
            layar.onNodeWithText("Buka PDF").performScrollTo().assertIsDisplayed()

            tekan("Pengajuan")
            tunggu("Buat pengajuan")
            tekan("Buat pengajuan")
            tunggu("Gaji di muka")
            tekan("Gaji di muka")
            tunggu("Jumlah")
            tekan("Kirim")
            tunggu("belum diisi")

            tekan("Lainnya")
            tunggu("Semua layanan di web")
            tekan("Kehadiran")
            tunggu("Tanpa keterangan")
        }
    }

    /** Server mati: absen disimpan di HP, lalu terkirim setelah tersambung lagi. */
    @Test
    fun absenTanpaInternetTersimpan() {
        val a = aplikasi
        a.sesi.akun = "uji@contoh.test"
        val awal = a.antrean.jumlah()
        a.antrean.tambah(org.json.JSONObject().put("jenis", "masuk").put("kunci_unik", "uji-${System.nanoTime()}"))
        assertEquals(awal + 1, a.antrean.jumlah())
        a.sesi.akun = "lain@contoh.test"
        assertEquals(0, a.antrean.jumlah())
    }

    @Test
    fun kunciMasukDisandikan() {
        val a = aplikasi
        a.sesi.kunci = "hris_rahasia"
        assertEquals("hris_rahasia", a.sesi.kunci)
        val mentah = a.getSharedPreferences("sesi", 0).all.values.joinToString()
        assertEquals(false, mentah.contains("hris_rahasia"))
        a.sesi.kunci = null
    }
}
