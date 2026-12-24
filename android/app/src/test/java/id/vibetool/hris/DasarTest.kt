package id.vibetool.hris

import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class DasarTest {
    @Test
    fun alamatServer() {
        assertEquals("https://hr.contoh.co.id", Sesi.rapikanServer(" hr.contoh.co.id/ "))
        assertEquals("https://contoh.id/hris", Sesi.rapikanServer("https://contoh.id/hris"))
        assertEquals("http://10.0.2.2:8000", Sesi.rapikanServer("http://10.0.2.2:8000"))
        assertNull(Sesi.rapikanServer("http://hr.contoh.co.id"))
        assertNull(Sesi.rapikanServer("bukan alamat"))
        assertNull(Sesi.rapikanServer("https://a@b.c"))
        assertNull(Sesi.rapikanServer(""))
    }

    @Test
    fun rupiahDenganTitik() {
        assertEquals("Rp12.345.678", rupiah(12_345_678))
        assertEquals("Rp950", rupiah(950))
        assertEquals("-Rp1.000", rupiah(-1000))
    }

    @Test
    fun pesanGalatDariServer() {
        assertEquals("Foto wajib diambil saat absen.", Api.pesanGalat(JSONObject("""{"message":"x","errors":{"foto":["Foto wajib diambil saat absen."]}}""")))
        assertEquals("Sesi habis.", Api.pesanGalat(JSONObject("""{"message":"Sesi habis."}""")))
        assertEquals("Permintaan ditolak server.", Api.pesanGalat(JSONObject("{}")))
    }

    @Test
    fun multipartUtuh() {
        val t = Api.susunMultipart("X", mapOf("jumlah" to "5000"), mapOf("struk" to BerkasKirim("a\"b.pdf", "application/pdf", "isi".toByteArray()))).decodeToString()
        assertTrue(t.startsWith("--X\r\n"))
        assertTrue(t.contains("name=\"jumlah\"\r\n\r\n5000\r\n"))
        assertTrue(t.contains("filename=\"a_b.pdf\""))
        assertTrue(t.endsWith("isi\r\n--X--\r\n"))
    }
}
