package id.vibetool.hris

import android.content.ActivityNotFoundException
import android.content.Intent
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.core.content.FileProvider
import androidx.core.net.toUri
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.io.File
import java.io.IOException
import java.time.YearMonth

@Composable
fun PengajuanLayar(habis: () -> Unit, buka: (Layar) -> Unit) {
    val a = LocalContext.current.hris
    val lingkup = rememberCoroutineScope()
    var galat by remember { mutableStateOf<String?>(null) }
    var pilih by rememberSaveable { mutableStateOf(false) }
    var batal by remember { mutableStateOf<JSONObject?>(null) }
    Halaman("Pengajuan") {
        Muat("pengajuan", habis, { a.api.ambil("pengajuan") }) { d, ulang ->
            galat?.let { Catatan(it, true) }
            Tombol(if (pilih) "Tutup pilihan" else "Buat pengajuan", Modifier.fillMaxWidth(), kedua = pilih) { pilih = !pilih }
            if (pilih) Kartu { d.optJSONArray("jenis").daftar().forEach { j -> TextButton({ pilih = false; buka(Layar.Isi(j.getString("kunci"))) }) { Text(j.optString("nama")) } } }
            val daftar = d.optJSONArray("daftar").daftar()
            if (daftar.isEmpty()) Kartu { Text("Belum ada pengajuan.") }
            daftar.forEach { p ->
                Kartu {
                    Row(Modifier.fillMaxWidth(), Arrangement.SpaceBetween, Alignment.CenterVertically) {
                        Judul(p.optString("nama"))
                        Lencana(p.optString("status"))
                    }
                    Text(p.optString("ringkas"))
                    Redup("Dibuat ${p.optString("dibuat")}")
                    if (p.optString("status") == "diajukan") TextButton({ batal = p }) { Text("Batalkan") }
                }
            }
            batal?.let { p ->
                AlertDialog(
                    { batal = null },
                    confirmButton = {
                        TextButton({
                            batal = null
                            lingkup.launch {
                                galat = coba(habis) { a.api.pos("pengajuan/${p.optString("jenis")}/${p.optInt("id")}/batal") }
                                ulang()
                            }
                        }) { Text("Batalkan pengajuan") }
                    },
                    dismissButton = { TextButton({ batal = null }) { Text("Kembali") } },
                    title = { Text("Batalkan ${p.optString("nama")}?") }, text = { Text(p.optString("ringkas")) },
                )
            }
        }
    }
}

/** Jalankan satu permintaan. Hasilnya pesan galat, atau null bila berhasil. */
suspend fun coba(habis: () -> Unit, kerja: suspend () -> Unit): String? = try {
    kerja()
    null
} catch (e: Ditolak) {
    if (e.kode == 401) habis()
    e.message
} catch (_: IOException) {
    "Tidak bisa menghubungi server. Periksa internet Anda."
}

@Composable
fun SlipLayar(habis: () -> Unit, buka: (Layar) -> Unit) {
    val a = LocalContext.current.hris
    Halaman("Slip gaji") {
        Muat("slip", habis, { a.api.ambil("slip") }) { d, _ ->
            val s = d.optJSONArray("daftar").daftar()
            if (s.isEmpty()) Kartu { Text("Belum ada slip. Slip muncul setelah gaji dibayar.") }
            s.forEach {
                Kartu(tekan = { buka(Layar.RincianSlip(it.getInt("id"))) }) {
                    Judul(it.optString("nama"))
                    BarisNilai("Dibayar ${it.optString("tanggal")}", rupiah(it.optLong("bersih")))
                }
            }
        }
    }
}

@Composable
fun RincianSlipLayar(id: Int, habis: () -> Unit, kembali: () -> Unit) {
    val k = LocalContext.current
    val a = k.hris
    val lingkup = rememberCoroutineScope()
    var galat by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    Halaman("Rincian slip", kembali) {
        Muat(id, habis, { a.api.ambil("slip/$id") }) { d, _ ->
            galat?.let { Catatan(it, true) }
            Kartu {
                Judul(d.optString("nama"))
                Redup("Diterima")
                Text(rupiah(d.optLong("bersih")), style = androidx.compose.material3.MaterialTheme.typography.headlineSmall)
            }
            listOf("pendapatan" to "Pendapatan", "potongan" to "Potongan").forEach { (jenis, judul) ->
                Kartu {
                    Judul(judul)
                    d.optJSONArray("rincian").daftar().filter { it.optString("jenis") == jenis }.forEach { BarisNilai(it.optString("nama"), rupiah(it.optLong("nominal"))) }
                    BarisNilai("Jumlah", rupiah(d.optLong(jenis)), true)
                }
            }
            Tombol(if (sibuk) "Mengunduh" else "Buka PDF", Modifier.fillMaxWidth(), !sibuk) {
                sibuk = true
                lingkup.launch {
                    galat = coba(habis) {
                        val f = File(k.cacheDir, "slip").apply { mkdirs(); listFiles()?.forEach { it.delete() } }.resolve("slip-$id.pdf")
                        f.writeBytes(a.api.unduh("slip/$id/pdf"))
                        val u = FileProvider.getUriForFile(k, "${k.packageName}.berkas", f)
                        try {
                            k.startActivity(Intent(Intent.ACTION_VIEW).setDataAndType(u, "application/pdf").addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION))
                        } catch (_: ActivityNotFoundException) {
                            throw Ditolak("HP ini belum punya aplikasi pembuka PDF.", 0)
                        }
                    }
                    sibuk = false
                }
            }
            Redup("PDF dikunci. Sandinya tanggal lahir Anda, delapan angka: tanggal, bulan, tahun.")
        }
    }
}

@Composable
fun PersetujuanLayar(habis: () -> Unit, kembali: () -> Unit) {
    val a = LocalContext.current.hris
    val lingkup = rememberCoroutineScope()
    var galat by remember { mutableStateOf<String?>(null) }
    var tolak by remember { mutableStateOf<Int?>(null) }
    var alasan by remember { mutableStateOf("") }
    var sibuk by remember { mutableStateOf(false) }
    Halaman("Persetujuan", kembali) {
        Muat("setuju", habis, { a.api.ambil("persetujuan") }) { d, ulang ->
            fun putuskan(id: Int, setuju: Boolean, catatan: String?) {
                sibuk = true
                lingkup.launch {
                    galat = coba(habis) { a.api.pos("persetujuan/$id", JSONObject().put("setuju", setuju).put("catatan", catatan ?: JSONObject.NULL)) }
                    sibuk = false
                    ulang()
                }
            }
            galat?.let { Catatan(it, true) }
            val s = d.optJSONArray("daftar").daftar()
            if (s.isEmpty()) Kartu { Text("Tidak ada yang menunggu keputusan Anda.") }
            s.forEach { p ->
                val id = p.getInt("id")
                Kartu {
                    Judul("${p.optString("jenis")}, ${p.teks("nama") ?: ""}")
                    Text(p.optString("ringkas"))
                    p.teks("alasan")?.let { Redup(it) }
                    Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp)) {
                        Tombol("Setujui", Modifier.weight(1f), !sibuk) { putuskan(id, true, null) }
                        Tombol("Tolak", Modifier.weight(1f), !sibuk, true) { alasan = ""; tolak = id }
                    }
                }
            }
            tolak?.let { id ->
                AlertDialog(
                    { tolak = null },
                    confirmButton = { TextButton({ tolak = null; putuskan(id, false, alasan) }, enabled = alasan.isNotBlank()) { Text("Tolak pengajuan") } },
                    dismissButton = { TextButton({ tolak = null }) { Text("Kembali") } },
                    title = { Text("Alasan penolakan") }, text = { OutlinedTextField(alasan, { alasan = it.take(500) }, label = { Text("Alasan untuk karyawan") }) },
                )
            }
        }
    }
}

@Composable
fun KehadiranLayar(habis: () -> Unit, kembali: () -> Unit) {
    val a = LocalContext.current.hris
    var geser by rememberSaveable { mutableStateOf(0L) }
    val bulan = YearMonth.now().minusMonths(geser).toString()
    Halaman("Kehadiran", kembali) {
        Row(Modifier.fillMaxWidth(), Arrangement.SpaceBetween) {
            TextButton({ geser++ }) { Text("Bulan sebelumnya") }
            TextButton({ geser-- }, enabled = geser > 0) { Text("Bulan berikutnya") }
        }
        Muat(bulan, habis, { a.api.ambil("kehadiran?bulan=$bulan") }) { d, _ ->
            Kartu {
                Judul(d.optString("bulan"))
                listOf("hadir" to "Hadir", "telat" to "Telat", "cuti" to "Cuti", "alpa" to "Tanpa keterangan").forEach { (n, l) -> BarisNilai(l, d.opt(n).toString().removeSuffix(".0")) }
            }
            Kartu {
                d.optJSONArray("harian").daftar().forEach {
                    val waktu = listOfNotNull(it.teks("masuk"), it.teks("pulang")).joinToString(" sampai ")
                    BarisNilai(it.optString("tanggal"), waktu.ifEmpty { it.teks("ket") ?: it.optString("status").replace('_', ' ').replaceFirstChar { c -> c.uppercase() } })
                }
            }
        }
    }
}

@Composable
fun KabarLayar(habis: () -> Unit, kembali: () -> Unit) {
    val a = LocalContext.current.hris
    Halaman("Kabar", kembali) {
        Muat("kabar", habis, { a.api.ambil("notifikasi") }) { d, _ ->
            val s = d.optJSONArray("daftar").daftar()
            if (s.isEmpty()) Kartu { Text("Belum ada kabar.") }
            s.forEach {
                Kartu {
                    Judul(it.optString("judul"))
                    it.teks("isi")?.let { t -> Text(t) }
                    Redup(it.optString("waktu"))
                }
            }
        }
    }
}

@Composable
fun LainnyaLayar(buka: (Layar) -> Unit, keluar: () -> Unit) {
    val k = LocalContext.current
    val a = k.hris
    val lingkup = rememberCoroutineScope()
    var tanya by remember { mutableStateOf(false) }
    Halaman("Lainnya") {
        Kartu {
            Judul(a.sesi.nama)
            Redup(a.sesi.server)
        }
        Kartu {
            listOf("Kehadiran" to Layar.Kehadiran, "Persetujuan" to Layar.Persetujuan, "Kabar" to Layar.Kabar).forEach { (n, l) -> TextButton({ buka(l) }) { Text(n) } }
            TextButton({ runCatching { k.startActivity(Intent(Intent.ACTION_VIEW, "${a.sesi.server}/saya/lainnya".toUri())) } }) { Text("Semua layanan di web") }
        }
        Tombol("Keluar", Modifier.fillMaxWidth(), kedua = true) { tanya = true }
        Merek()
    }
    if (tanya) AlertDialog(
        { tanya = false },
        confirmButton = {
            TextButton({
                tanya = false
                lingkup.launch {
                    coba({}) { a.api.pos("keluar") }
                    keluar()
                }
            }) { Text("Keluar") }
        },
        dismissButton = { TextButton({ tanya = false }) { Text("Kembali") } },
        title = { Text("Keluar dari aplikasi?") },
        text = { if (a.antrean.jumlah() > 0) Text("${a.antrean.jumlah()} absen belum terkirim. Absen itu baru dikirim setelah Anda masuk lagi di HP ini.") else Text("Anda perlu masuk lagi untuk absen.") },
    )
}
