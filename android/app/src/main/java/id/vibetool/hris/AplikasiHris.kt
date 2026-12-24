package id.vibetool.hris

import android.app.Application
import android.app.NotificationChannel
import android.app.NotificationManager
import android.content.Context

class AplikasiHris : Application() {
    val sesi by lazy { Sesi(this) }
    val api by lazy { Api(sesi) }
    val antrean by lazy { Antrean(this) }

    override fun onCreate() {
        super.onCreate()
        val n = getSystemService(NotificationManager::class.java)
        n.createNotificationChannel(NotificationChannel(SALURAN_ABSEN, "Kabar absen", NotificationManager.IMPORTANCE_DEFAULT))
        n.createNotificationChannel(NotificationChannel(SALURAN_JEJAK, "Lokasi selama jam kerja", NotificationManager.IMPORTANCE_LOW))
    }

    companion object {
        const val SALURAN_ABSEN = "absen"
        const val SALURAN_JEJAK = "jejak"
        const val MEREK = "Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id"
    }
}

val Context.hris: AplikasiHris get() = applicationContext as AplikasiHris
