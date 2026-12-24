package id.vibetool.hris

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.util.UUID

/** Server menjawab, tetapi menolak permintaannya. */
class Ditolak(pesan: String, val kode: Int, val isi: JSONObject = JSONObject()) : Exception(pesan)

class BerkasKirim(val nama: String, val jenis: String, val isi: ByteArray)

class Api(private val sesi: Sesi) {
    suspend fun ambil(jalur: String): JSONObject = kirim("GET", jalur, null)

    suspend fun pos(jalur: String, isi: JSONObject = JSONObject()): JSONObject =
        kirim("POST", jalur, isi.toString().toByteArray())

    /** Formulir dengan lampiran dikirim sebagai multipart. */
    suspend fun posBerkas(jalur: String, isi: Map<String, String>, berkas: Map<String, BerkasKirim>): JSONObject {
        val batas = "----hris${UUID.randomUUID()}"
        return kirim("POST", jalur, susunMultipart(batas, isi, berkas), "multipart/form-data; boundary=$batas")
    }

    suspend fun unduh(jalur: String): ByteArray = withContext(Dispatchers.IO) {
        val h = buka("GET", jalur)
        try {
            if (h.responseCode != 200) throw Ditolak("Berkas belum bisa diunduh.", h.responseCode)
            h.inputStream.use { it.readBytes() }
        } finally {
            h.disconnect()
        }
    }

    private fun buka(cara: String, jalur: String): HttpURLConnection =
        (URL("${sesi.server}/api/hp/$jalur").openConnection() as HttpURLConnection).apply {
            requestMethod = cara
            connectTimeout = 15_000
            readTimeout = 45_000
            instanceFollowRedirects = false
            setRequestProperty("Accept", "application/json")
            sesi.kunci?.let { setRequestProperty("Authorization", "Bearer $it") }
        }

    private suspend fun kirim(cara: String, jalur: String, badan: ByteArray?, tipe: String = "application/json"): JSONObject =
        withContext(Dispatchers.IO) {
            val h = buka(cara, jalur)
            try {
                if (badan != null) {
                    h.doOutput = true
                    h.setRequestProperty("Content-Type", tipe)
                    h.setFixedLengthStreamingMode(badan.size)
                    h.outputStream.use { it.write(badan) }
                }
                val kode = h.responseCode
                val teks = (if (kode < 400) h.inputStream else h.errorStream)?.use { it.readBytes().decodeToString() } ?: ""
                val isi = runCatching { JSONObject(teks) }.getOrNull()
                when {
                    kode in 200..299 && isi != null -> isi
                    kode in 500..599 || isi == null -> throw IOException("Server tidak menjawab dengan benar ($kode).")
                    else -> throw Ditolak(pesanGalat(isi), kode, isi)
                }
            } finally {
                h.disconnect()
            }
        }

    companion object {
        /** Pesan pertama dari jawaban galat Laravel. */
        fun pesanGalat(isi: JSONObject): String {
            val e = isi.optJSONObject("errors")
            val pertama = e?.keys()?.asSequence()?.firstOrNull()?.let { e.optJSONArray(it)?.optString(0) }
            return pertama?.takeIf { it.isNotBlank() } ?: isi.optString("message").ifBlank { "Permintaan ditolak server." }
        }

        fun susunMultipart(batas: String, isi: Map<String, String>, berkas: Map<String, BerkasKirim>): ByteArray {
            val h = java.io.ByteArrayOutputStream()
            fun tulis(t: String) = h.write(t.toByteArray())
            isi.forEach { (n, v) -> tulis("--$batas\r\nContent-Disposition: form-data; name=\"$n\"\r\n\r\n$v\r\n") }
            berkas.forEach { (n, b) ->
                val nama = b.nama.replace(Regex("[\"\\r\\n]"), "_")
                tulis("--$batas\r\nContent-Disposition: form-data; name=\"$n\"; filename=\"$nama\"\r\nContent-Type: ${b.jenis}\r\n\r\n")
                h.write(b.isi)
                tulis("\r\n")
            }
            tulis("--$batas--\r\n")
            return h.toByteArray()
        }
    }
}

fun JSONArray?.daftar(): List<JSONObject> = if (this == null) emptyList() else (0 until length()).mapNotNull { optJSONObject(it) }

fun JSONObject.teks(nama: String): String? = if (isNull(nama)) null else optString(nama).ifBlank { null }

fun rupiah(n: Long): String = (if (n < 0) "-Rp" else "Rp") + Math.abs(n).toString().reversed().chunked(3).joinToString(".").reversed()
