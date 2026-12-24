package id.vibetool.hris

import android.annotation.SuppressLint
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.os.IBinder
import android.os.Looper
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject
import java.io.IOException
import java.time.Instant

/**
 * Mencatat lokasi setiap lima menit, hanya di antara absen masuk dan pulang, dengan pemberitahuan yang selalu terlihat.
 * Berjalan hanya bila HR menyalakannya dan karyawan sudah menyetujui penjelasannya.
 */
class LayananJejak : Service() {
    private val lingkup = CoroutineScope(SupervisorJob() + Dispatchers.Main)
    private val titik = ArrayDeque<JSONObject>()
    private var pendengar: LocationListener? = null
    private var mulai = 0L

    override fun onBind(i: Intent?): IBinder? = null

    @SuppressLint("MissingPermission")
    override fun onStartCommand(i: Intent?, bendera: Int, id: Int): Int {
        if (!bolehLokasi()) {
            stopSelf()
            return START_NOT_STICKY
        }
        val kabar = NotificationCompat.Builder(this, AplikasiHris.SALURAN_JEJAK).setSmallIcon(R.drawable.ic_kabar)
            .setContentTitle("Lokasi dicatat selama jam kerja").setContentText("Berhenti otomatis saat Anda absen pulang.").setOngoing(true).build()
        ServiceCompat.startForeground(this, 7, kabar, ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION)
        if (pendengar == null) {
            mulai = System.currentTimeMillis()
            val m = getSystemService(LocationManager::class.java)
            val p = penyediaLokasi(m)
            if (p == null) {
                stopSelf()
                return START_NOT_STICKY
            }
            pendengar = LocationListener { catat(it) }.also { m.requestLocationUpdates(p, JEDA, 30f, it, Looper.getMainLooper()) }
        }
        return START_NOT_STICKY
    }

    private fun catat(l: Location) {
        if (System.currentTimeMillis() - mulai > 16 * 3_600_000L) return stopSelf() // lupa absen pulang
        titik += JSONObject().put("lintang", l.latitude).put("bujur", l.longitude).put("akurasi", l.accuracy.toDouble()).put("waktu", Instant.ofEpochMilli(l.time).toString())
        while (titik.size > 200) titik.removeFirst()
        lingkup.launch {
            val kirim = titik.toList()
            try {
                hris.api.pos("jejak", JSONObject().put("titik", JSONArray(kirim)))
                titik.removeAll(kirim.toSet())
            } catch (_: Ditolak) {
                stopSelf() // sudah absen pulang, dimatikan HR, atau sesi habis
            } catch (_: IOException) {
                // tidak ada internet: dikirim bersama titik berikutnya
            }
        }
    }

    override fun onDestroy() {
        pendengar?.let { getSystemService(LocationManager::class.java).removeUpdates(it) }
        lingkup.cancel()
        super.onDestroy()
    }

    companion object {
        private const val JEDA = 5 * 60_000L

        fun mulai(k: Context) = ContextCompat.startForegroundService(k, Intent(k, LayananJejak::class.java))

        fun berhenti(k: Context) = k.stopService(Intent(k, LayananJejak::class.java))
    }
}
