package id.vibetool.hris

import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.NetworkType
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import java.io.IOException
import java.util.concurrent.TimeUnit

/** Menanyakan kabar baru ke server perusahaan setiap 15 menit. Tidak memakai layanan pihak ketiga. */
class CekKabar(konteks: Context, p: WorkerParameters) : CoroutineWorker(konteks, p) {
    override suspend fun doWork(): Result {
        val a = applicationContext.hris
        if (a.sesi.kunci == null) return Result.success()
        try {
            val baru = a.api.ambil("notifikasi?intip=1").optJSONArray("daftar").daftar().filter { it.optBoolean("baru") && it.optLong("id") > a.sesi.kabarTerakhir }
            baru.take(5).forEach { k -> a.kabari(k.optLong("id").toInt(), k.optString("judul"), k.teks("isi") ?: "") }
            baru.maxOfOrNull { it.optLong("id") }?.let { a.sesi.kabarTerakhir = it }
        } catch (_: Ditolak) {
            // sesi habis: pengguna diminta masuk lagi saat membuka aplikasi
        } catch (_: IOException) {
            return Result.retry()
        }
        return Result.success()
    }

    companion object {
        fun jadwalkan(k: Context) = WorkManager.getInstance(k).enqueueUniquePeriodicWork(
            "kabar", ExistingPeriodicWorkPolicy.KEEP,
            PeriodicWorkRequestBuilder<CekKabar>(15, TimeUnit.MINUTES).setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()).build(),
        )
    }
}

fun Context.kabari(id: Int, judul: String, isi: String) {
    if (android.os.Build.VERSION.SDK_INT >= 33 && checkSelfPermission(android.Manifest.permission.POST_NOTIFICATIONS) != android.content.pm.PackageManager.PERMISSION_GRANTED) return
    val buka = PendingIntent.getActivity(this, 0, Intent(this, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE)
    NotificationManagerCompat.from(this).notify(
        id,
        NotificationCompat.Builder(this, AplikasiHris.SALURAN_ABSEN).setSmallIcon(R.drawable.ic_kabar).setContentTitle(judul).setContentText(isi)
            .setStyle(NotificationCompat.BigTextStyle().bigText(isi)).setContentIntent(buka).setAutoCancel(true).build(),
    )
}
