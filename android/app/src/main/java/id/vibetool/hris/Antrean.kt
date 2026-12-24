package id.vibetool.hris

import android.content.Context
import androidx.work.BackoffPolicy
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import org.json.JSONObject
import java.io.File
import java.io.IOException
import java.util.concurrent.TimeUnit

/** Absen yang dibuat tanpa internet. Disimpan di ruang pribadi aplikasi sampai diterima server. */
class Antrean(private val konteks: Context) {
    private val folder = File(konteks.filesDir, "antrean").apply { mkdirs() }

    fun jumlah(): Int = berkas().count { f -> runCatching { JSONObject(f.readText()).optString("_akun") == konteks.hris.sesi.akun }.getOrDefault(false) }

    private fun berkas(): List<File> = folder.listFiles { f -> f.extension == "json" }?.sortedBy { it.name } ?: emptyList()

    fun tambah(isi: JSONObject) {
        val sementara = File(folder, "${System.currentTimeMillis()}-${isi.getString("kunci_unik")}.tmp")
        sementara.writeText(JSONObject(isi.toString()).put("luring", true).put("_akun", konteks.hris.sesi.akun).toString())
        sementara.renameTo(File(folder, sementara.nameWithoutExtension + ".json"))
        jadwalkan()
    }

    fun jadwalkan() {
        val kerja = OneTimeWorkRequestBuilder<KirimAntrean>()
            .setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build())
            .setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 30, TimeUnit.SECONDS)
            .build()
        WorkManager.getInstance(konteks).enqueueUniqueWork("antrean", ExistingWorkPolicy.APPEND_OR_REPLACE, kerja)
    }

    /** @return true bila semuanya sudah terkirim atau ditolak server dengan alasan jelas. */
    suspend fun kirim(kabari: (String) -> Unit): Boolean {
        for (f in berkas()) {
            val isi = runCatching { JSONObject(f.readText()) }.getOrNull()
            if (isi == null) {
                f.delete()
                continue
            }
            // Absen milik akun lain di HP yang sama menunggu sampai pemiliknya masuk lagi.
            if (isi.optString("_akun") != konteks.hris.sesi.akun) continue
            isi.remove("_akun")
            try {
                konteks.hris.api.pos("absen", isi)
                f.delete()
            } catch (e: Ditolak) {
                if (e.kode == 401 || e.kode == 429) return false
                f.delete()
                kabari("Absen luring ditolak: ${e.message}")
            } catch (_: IOException) {
                return false
            }
        }
        return true
    }
}

class KirimAntrean(konteks: Context, p: WorkerParameters) : CoroutineWorker(konteks, p) {
    override suspend fun doWork(): Result {
        val a = applicationContext.hris
        if (a.sesi.kunci == null) return Result.success() // dijadwalkan lagi setelah masuk
        return if (a.antrean.kirim { a.kabari(it.hashCode(), "Absen", it) }) Result.success() else Result.retry()
    }
}
