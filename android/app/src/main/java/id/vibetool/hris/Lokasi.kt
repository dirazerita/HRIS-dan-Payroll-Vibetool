package id.vibetool.hris

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationManager
import android.os.Build
import android.os.CancellationSignal
import androidx.core.content.ContextCompat
import androidx.core.location.LocationCompat
import androidx.core.location.LocationManagerCompat
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withTimeoutOrNull
import kotlin.coroutines.resume

fun Context.bolehLokasi(): Boolean =
    ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED

fun penyediaLokasi(m: LocationManager): String? {
    val urut = buildList {
        if (Build.VERSION.SDK_INT >= 31) add(LocationManager.FUSED_PROVIDER)
        add(LocationManager.GPS_PROVIDER)
        add(LocationManager.NETWORK_PROVIDER)
    }
    return urut.firstOrNull { it in m.allProviders && m.isProviderEnabled(it) }
}

/** Satu kali baca lokasi, tanpa Google Play Services. */
@SuppressLint("MissingPermission")
suspend fun Context.bacaLokasi(): Location? {
    if (!bolehLokasi()) return null
    val m = getSystemService(LocationManager::class.java)
    val p = penyediaLokasi(m) ?: return null
    return withTimeoutOrNull(20_000) {
        suspendCancellableCoroutine { k ->
            val batal = CancellationSignal()
            k.invokeOnCancellation { batal.cancel() }
            LocationManagerCompat.getCurrentLocation(m, p, batal, ContextCompat.getMainExecutor(this@bacaLokasi)) { l -> if (k.isActive) k.resume(l) }
        }
    }
}

/** Lokasi dari aplikasi pemalsu lokasi. Server menandai atau menolaknya sesuai pengaturan HR. */
fun Location.palsu(): Boolean = LocationCompat.isMock(this)
