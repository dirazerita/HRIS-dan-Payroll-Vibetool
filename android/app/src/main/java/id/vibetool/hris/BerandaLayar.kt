package id.vibetool.hris

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.Matrix
import android.location.Location
import android.os.Build
import android.util.Base64
import android.webkit.JavascriptInterface
import android.webkit.PermissionRequest
import android.webkit.WebChromeClient
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageCapture
import androidx.camera.core.ImageCaptureException
import androidx.camera.core.ImageProxy
import androidx.camera.view.LifecycleCameraController
import androidx.camera.view.PreviewView
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.LocalLifecycleOwner
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.coroutines.suspendCancellableCoroutine
import org.json.JSONArray
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.io.IOException
import java.time.Instant
import java.time.LocalTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.UUID
import kotlin.coroutines.resume
import kotlin.coroutines.resumeWithException

private fun Context.boleh(i: String) = ContextCompat.checkSelfPermission(this, i) == PackageManager.PERMISSION_GRANTED

@Composable
fun BerandaLayar(habis: () -> Unit, buka: (Layar) -> Unit) {
    val k = LocalContext.current
    val a = k.hris
    var data by remember { mutableStateOf<JSONObject?>(null) }
    var luring by remember { mutableStateOf(false) }
    var ulang by remember { mutableIntStateOf(0) }
    var antre by remember { mutableIntStateOf(a.antrean.jumlah()) }
    LaunchedEffect(ulang) {
        try {
            data = a.api.ambil("beranda")
            luring = false
        } catch (e: Ditolak) {
            if (e.kode == 401) habis()
        } catch (_: IOException) {
            luring = true
        }
        antre = a.antrean.jumlah()
    }
    // Selama tidak ada internet, coba lagi setiap 20 detik.
    LaunchedEffect(luring) {
        while (luring) {
            delay(20_000)
            ulang++
        }
    }
    val d = data
    Halaman("Halo, ${(d?.optString("nama") ?: a.sesi.nama).substringBefore(' ')}") {
        Redup(d?.let { "${it.optString("tanggal")}\n${it.optString("jadwal")}" } ?: "Memuat jadwal hari ini")
        KartuAbsen(d, luring, habis) { ulang++ }
        if (antre > 0) Catatan("$antre absen menunggu dikirim. Aplikasi mengirimnya otomatis saat ada internet.")
        if (d == null) return@Halaman
        if (d.optInt("persetujuan") > 0) Kartu(tekan = { buka(Layar.Persetujuan) }) { Judul("${d.optInt("persetujuan")} pengajuan menunggu keputusan Anda") }
        if (d.optInt("kabar") > 0) Kartu(tekan = { buka(Layar.Kabar) }) { Judul("${d.optInt("kabar")} kabar baru") }
        Kartu {
            Judul("Sisa cuti")
            d.optJSONArray("saldo").daftar().forEach { BarisNilai(it.optString("nama"), "${it.optDouble("sisa").let { n -> if (n % 1 == 0.0) n.toInt().toString() else n.toString().replace('.', ',') }} hari") }
        }
        d.optJSONArray("pengumuman").daftar().forEach {
            Kartu {
                Judul(it.optString("judul"))
                Redup(it.optString("waktu"))
                Text(it.optString("isi"))
            }
        }
    }
}

@Composable
private fun KartuAbsen(d: JSONObject?, luring: Boolean, habis: () -> Unit, selesai: () -> Unit) {
    val k = LocalContext.current
    val a = k.hris
    val lingkup = rememberCoroutineScope()
    val pemilik = LocalLifecycleOwner.current
    val atur = d?.optJSONObject("atur")
    val masuk = d?.teks("masuk")
    val pulang = d?.teks("pulang")
    val lengkap = masuk != null && pulang != null
    var izin by remember { mutableStateOf(k.boleh(Manifest.permission.CAMERA) && k.bolehLokasi()) }
    var lokasi by remember { mutableStateOf<Location?>(null) }
    var mencari by remember { mutableStateOf(false) }
    var baca by remember { mutableIntStateOf(0) }
    var mode by rememberSaveable { mutableStateOf("kantor") }
    var sibuk by remember { mutableStateOf(false) }
    var pesan by remember { mutableStateOf<String?>(null) }
    var galat by remember { mutableStateOf<String?>(null) }
    var wajah by remember { mutableStateOf<String?>(null) }
    var tanyaJejak by remember { mutableStateOf(false) }
    val minta = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { izin = k.boleh(Manifest.permission.CAMERA) && k.bolehLokasi() }
    val kamera = remember { LifecycleCameraController(k).apply { cameraSelector = CameraSelector.DEFAULT_FRONT_CAMERA; imageCaptureMode = ImageCapture.CAPTURE_MODE_MINIMIZE_LATENCY } }
    var jam by remember { mutableStateOf("") }
    LaunchedEffect(atur?.teks("zona")) {
        val z = runCatching { ZoneId.of(atur?.teks("zona")) }.getOrDefault(ZoneId.systemDefault())
        while (true) {
            jam = LocalTime.now(z).format(DateTimeFormatter.ofPattern("HH.mm.ss"))
            delay(1000 - System.currentTimeMillis() % 1000)
        }
    }
    LaunchedEffect(izin, baca) {
        if (!izin) return@LaunchedEffect
        kamera.bindToLifecycle(pemilik)
        mencari = true
        lokasi = k.bacaLokasi()
        mencari = false
    }

    DisposableEffect(Unit) { onDispose { kamera.unbind() } }

    suspend fun kirim(jenis: String, foto: String?, sidik: JSONArray?) {
        val isi = JSONObject().put("jenis", jenis).put("mode", mode).put("waktu", Instant.now().toString()).put("kunci_unik", UUID.randomUUID().toString())
        foto?.let { isi.put("foto", it) }
        sidik?.let { isi.put("sidik", it) }
        lokasi?.let { isi.put("lintang", it.latitude).put("bujur", it.longitude).put("akurasi", it.accuracy.toDouble()).put("palsu", it.palsu()) }
        try {
            val r = a.api.pos("absen", isi)
            val c = r.optJSONArray("catatan")
            pesan = r.optString("pesan") + if (c != null && c.length() > 0) " " + (0 until c.length()).joinToString(" ") { c.optString(it) } else ""
            if (jenis == "pulang") LayananJejak.berhenti(k) else if (atur?.optBoolean("lacak") == true) { if (a.sesi.setujuJejak) LayananJejak.mulai(k) else tanyaJejak = true }
            selesai()
        } catch (e: Ditolak) {
            if (e.kode == 401) habis() else galat = e.message
        } catch (_: IOException) {
            a.antrean.tambah(isi)
            pesan = "Tidak ada internet. Absen disimpan di HP dan dikirim otomatis saat tersambung."
            selesai()
        }
    }

    fun tekan(jenis: String) {
        pesan = null
        galat = null
        if (atur?.optBoolean("cekWajah") == true && !luring) {
            kamera.unbind() // kamera dipakai halaman pencocokan wajah
            wajah = jenis
            return
        }
        sibuk = true
        lingkup.launch {
            try {
                kirim(jenis, kamera.potret(k), null)
            } catch (_: ImageCaptureException) {
                galat = "Foto gagal diambil. Coba lagi."
            } catch (_: IllegalStateException) {
                galat = "Kamera belum siap. Coba lagi."
            } finally {
                sibuk = false
            }
        }
    }

    Kartu {
        Column(Modifier.fillMaxWidth().background(Warna.DaunTua, RoundedCornerShape(10.dp)).padding(16.dp), Arrangement.spacedBy(8.dp)) {
            Text(jam, color = Color.White, fontSize = 40.sp, fontWeight = FontWeight.Bold)
            Row(horizontalArrangement = Arrangement.spacedBy(28.dp)) {
                listOf("Masuk" to masuk, "Pulang" to pulang).forEach { (n, v) ->
                    Column {
                        Text(n, color = Color.White.copy(alpha = .75f), fontSize = 14.sp)
                        Text(v ?: "Belum", color = Color.White, fontSize = 18.sp, fontWeight = FontWeight.Bold)
                    }
                }
            }
        }
        pesan?.let { Catatan(it) }
        galat?.let { Catatan(it, true) }
        if (lengkap && !luring) {
            Text("Absen hari ini sudah lengkap. Selamat beristirahat.")
        } else if (!izin) {
            Text("Absen memakai foto dan lokasi Anda. Keduanya hanya diambil saat Anda menekan tombol absen.")
            Tombol("Izinkan kamera dan lokasi", Modifier.fillMaxWidth()) {
                minta.launch(buildList { add(Manifest.permission.CAMERA); add(Manifest.permission.ACCESS_FINE_LOCATION); add(Manifest.permission.ACCESS_COARSE_LOCATION); if (Build.VERSION.SDK_INT >= 33) add(Manifest.permission.POST_NOTIFICATIONS) }.toTypedArray())
            }
        } else {
            AndroidView({ PreviewView(it).apply { controller = kamera; implementationMode = PreviewView.ImplementationMode.COMPATIBLE } }, Modifier.fillMaxWidth().aspectRatio(4f / 3).clip(RoundedCornerShape(10.dp)))
            if (masuk == null) Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("kantor" to "Kantor", "rumah" to "Rumah", "dinas" to "Dinas").forEach { (v, n) -> FilterChip(mode == v, { mode = v }, { Text(n) }) }
            }
            Row(verticalAlignment = Alignment.CenterVertically) {
                Ikon(R.drawable.ic_lokasi)
                Text(
                    when {
                        mencari -> "Mencari lokasi Anda"
                        lokasi != null -> "Akurasi ${lokasi!!.accuracy.toInt()} meter"
                        else -> "Lokasi belum terbaca. Nyalakan lokasi di HP."
                    },
                    Modifier.weight(1f).padding(start = 6.dp), fontSize = 14.sp,
                )
                TextButton({ baca++ }, enabled = !mencari) { Text("Baca ulang") }
            }
            if (d == null || luring) {
                Redup("Tidak ada internet. Absen tetap bisa dilakukan dan dikirim nanti.")
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    Tombol("Simpan masuk", Modifier.weight(1f), !sibuk) { tekan("masuk") }
                    Tombol("Simpan pulang", Modifier.weight(1f), !sibuk) { tekan("pulang") }
                }
            } else {
                val jenis = if (masuk != null) "pulang" else "masuk"
                Tombol(if (sibuk) "Sedang diproses" else "Absen $jenis", Modifier.fillMaxWidth(), !sibuk && !mencari) { tekan(jenis) }
            }
        }
    }
    wajah?.let { jenis ->
        CocokkanWajah(a.sesi.server, { wajah = null; kamera.bindToLifecycle(pemilik) }) { hasil ->
            wajah = null
            kamera.bindToLifecycle(pemilik)
            sibuk = true
            lingkup.launch {
                kirim(jenis, hasil.optString("foto"), hasil.optJSONArray("sidik"))
                sibuk = false
            }
        }
    }
    if (tanyaJejak) AlertDialog(
        { tanyaJejak = false },
        confirmButton = { TextButton({ a.sesi.setujuJejak = true; tanyaJejak = false; LayananJejak.mulai(k) }) { Text("Setuju") } },
        dismissButton = { TextButton({ tanyaJejak = false }) { Text("Tidak") } },
        title = { Text("Catat lokasi selama jam kerja?") },
        text = { Text("Perusahaan meminta lokasi Anda dicatat setiap 5 menit, mulai absen masuk sampai absen pulang. Selama berjalan ada pemberitahuan di HP Anda, dan setelah absen pulang pencatatan berhenti.") },
    )
}

private suspend fun LifecycleCameraController.potret(k: Context): String {
    val gambar = suspendCancellableCoroutine { l ->
        takePicture(
            ContextCompat.getMainExecutor(k),
            object : ImageCapture.OnImageCapturedCallback() {
                override fun onCaptureSuccess(image: ImageProxy) = image.use { if (l.isActive) l.resume(it.toBitmap().tegak(it.imageInfo.rotationDegrees)) }
                override fun onError(e: ImageCaptureException) { if (l.isActive) l.resumeWithException(e) }
            },
        )
    }
    val o = ByteArrayOutputStream()
    gambar.compress(Bitmap.CompressFormat.JPEG, 75, o)
    return "data:image/jpeg;base64," + Base64.encodeToString(o.toByteArray(), Base64.NO_WRAP)
}

private fun Bitmap.tegak(putar: Int): Bitmap {
    val s = 640f / maxOf(width, height)
    return Bitmap.createBitmap(this, 0, 0, width, height, Matrix().apply { postScale(s, s); postRotate(putar.toFloat()) }, true)
}

/** Halaman pencocokan wajah dari server yang sama. Hitungannya berjalan di HP, hasilnya diserahkan ke aplikasi. */
@SuppressLint("SetJavaScriptEnabled")
@Composable
private fun CocokkanWajah(server: String, tutup: () -> Unit, terima: (JSONObject) -> Unit) {
    BackHandler(onBack = tutup)
    Dialog(tutup, DialogProperties(usePlatformDefaultWidth = false)) {
        Column(Modifier.fillMaxSize().background(Warna.Tinta).safeDrawingPadding()) {
            AndroidView(
                { k ->
                    WebView(k).apply {
                        settings.javaScriptEnabled = true
                        settings.mediaPlaybackRequiresUserGesture = false
                        settings.allowFileAccess = false
                        settings.allowContentAccess = false
                        webViewClient = object : WebViewClient() {
                            // Jembatan ke aplikasi hanya untuk halaman ini; pindah alamat tidak diizinkan.
                            override fun shouldOverrideUrlLoading(v: WebView, r: android.webkit.WebResourceRequest) = true
                        }
                        webChromeClient = object : WebChromeClient() {
                            override fun onPermissionRequest(r: PermissionRequest) {
                                if (PermissionRequest.RESOURCE_VIDEO_CAPTURE in r.resources && server.startsWith(r.origin.toString().trimEnd('/'))) r.grant(arrayOf(PermissionRequest.RESOURCE_VIDEO_CAPTURE)) else r.deny()
                            }
                        }
                        addJavascriptInterface(object {
                            @JavascriptInterface
                            fun hasil(teks: String) {
                                val j = runCatching { JSONObject(teks) }.getOrNull() ?: return
                                post { terima(j) }
                            }
                        }, "HP")
                        loadUrl("$server/wajah-hp")
                    }
                },
                Modifier.weight(1f).fillMaxWidth(), onRelease = { it.destroy() },
            )
            Tombol("Batal", Modifier.fillMaxWidth().padding(16.dp), tekan = tutup)
        }
    }
}
