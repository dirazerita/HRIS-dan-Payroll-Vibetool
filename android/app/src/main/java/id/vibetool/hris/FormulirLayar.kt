package id.vibetool.hris

import android.app.DatePickerDialog
import android.app.TimePickerDialog
import android.content.Context
import android.net.Uri
import android.provider.OpenableColumns
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.time.LocalDate

/** Formulir pengajuan. Isiannya datang dari server, jadi perubahan aturan tidak perlu versi aplikasi baru. */
@Composable
fun FormulirLayar(jenis: String, habis: () -> Unit, selesai: () -> Unit) {
    val k = LocalContext.current
    val a = k.hris
    val lingkup = rememberCoroutineScope()
    val nilai = remember(jenis) { mutableStateMapOf<String, String>() }
    val berkas = remember(jenis) { mutableStateMapOf<String, BerkasKirim>() }
    var galat by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    Halaman("Buat pengajuan", selesai) {
        Muat(jenis, habis, {
            a.api.ambil("formulir/$jenis").also { d ->
                d.optJSONArray("isian").daftar().forEach { i -> i.teks("bawaan")?.let { nilai.putIfAbsent(i.getString("nama"), it) } }
            }
        }) { d, _ ->
            val isian = d.optJSONArray("isian").daftar()
            Kartu {
                Judul(d.optString("judul"))
                d.teks("bantuan")?.let { Redup(it) }
                isian.forEach { i ->
                    val n = i.getString("nama")
                    Isian(i, nilai[n] ?: "", berkas[n]?.nama, { nilai[n] = it }) { berkas[n] = it }
                }
                galat?.let { Catatan(it, true) }
                Tombol(if (sibuk) "Mengirim" else "Kirim", Modifier.fillMaxWidth(), !sibuk) {
                    val kurang = isian.firstOrNull { it.optBoolean("wajib") && it.optString("tipe") != "ya" && nilai[it.getString("nama")].isNullOrBlank() && berkas[it.getString("nama")] == null }
                    if (kurang != null) {
                        galat = "${kurang.optString("label")} belum diisi."
                        return@Tombol
                    }
                    sibuk = true
                    lingkup.launch {
                        galat = coba(habis) {
                            val isi = nilai.filterValues { it.isNotBlank() }
                            if (berkas.isEmpty()) a.api.pos("pengajuan/$jenis", JSONObject(isi)) else a.api.posBerkas("pengajuan/$jenis", isi, berkas.toMap())
                        }
                        sibuk = false
                        if (galat == null) selesai()
                    }
                }
            }
        }
    }
}

@Composable
private fun Isian(i: JSONObject, nilai: String, namaBerkas: String?, ubah: (String) -> Unit, ubahBerkas: (BerkasKirim) -> Unit) {
    val k = LocalContext.current
    val lingkup = rememberCoroutineScope()
    val label = i.optString("label") + if (i.optBoolean("wajib")) "" else " (opsional)"
    val lebar = Modifier.fillMaxWidth()
    var buka by remember { mutableStateOf(false) }
    var galatBerkas by remember { mutableStateOf<String?>(null) }
    val pilihBerkas = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { u ->
        if (u != null) lingkup.launch {
            val b = withContext(Dispatchers.IO) { runCatching { k.bacaBerkas(u) }.getOrNull() }
            if (b == null) galatBerkas = "Berkas tidak bisa dibaca atau lebih dari 10 MB." else { galatBerkas = null; ubahBerkas(b) }
        }
    }
    when (val t = i.optString("tipe")) {
        "ya" -> Row(lebar.heightIn(min = 48.dp), Arrangement.SpaceBetween, Alignment.CenterVertically) {
            Text(i.optString("label"), Modifier.weight(1f), fontWeight = FontWeight.Medium)
            Switch(nilai == "1" || nilai == "true", { ubah(if (it) "1" else "0") })
        }
        "pilih", "relasi" -> {
            val pilihan = i.optJSONArray("pilihan").daftar()
            Pemicu(label, pilihan.firstOrNull { it.optString("nilai") == nilai }?.optString("label") ?: "Pilih") { buka = true }
            if (buka) Pilihan(i.optString("label"), pilihan, { buka = false }) { ubah(it); buka = false }
        }
        "tanggal" -> Pemicu(label, nilai.ifEmpty { "Pilih tanggal" }) {
            val s = runCatching { LocalDate.parse(nilai) }.getOrDefault(LocalDate.now())
            DatePickerDialog(k, { _, y, b, h -> ubah(LocalDate.of(y, b + 1, h).toString()) }, s.year, s.monthValue - 1, s.dayOfMonth).show()
        }
        "jam" -> Pemicu(label, nilai.ifEmpty { "Pilih jam" }) {
            TimePickerDialog(k, { _, j, m -> ubah("%02d:%02d".format(java.util.Locale.ROOT, j, m)) }, nilai.take(2).toIntOrNull() ?: 8, nilai.drop(3).take(2).toIntOrNull() ?: 0, true).show()
        }
        "berkas", "gambar" -> {
            Pemicu(label, namaBerkas ?: "Pilih berkas") { pilihBerkas.launch(if (t == "gambar") "image/*" else "*/*") }
            galatBerkas?.let { Catatan(it, true) }
        }
        else -> {
            val angka = t in listOf("angka", "uang", "desimal")
            OutlinedTextField(
                nilai, { v -> ubah(if (t == "angka" || t == "uang") v.filter(Char::isDigit) else if (t == "desimal") v.replace(',', '.') else v) }, lebar,
                label = { Text(label) }, singleLine = t != "teksarea", minLines = if (t == "teksarea") 3 else 1,
                prefix = if (t == "uang") ({ Text("Rp ") }) else null,
                keyboardOptions = KeyboardOptions(keyboardType = if (angka) KeyboardType.Decimal else KeyboardType.Text),
            )
        }
    }
}

@Composable
private fun Pemicu(label: String, isi: String, tekan: () -> Unit) = Column(Modifier.fillMaxWidth().clickable(onClick = tekan).heightIn(min = 52.dp).padding(vertical = 6.dp)) {
    Redup(label)
    Text(isi, fontWeight = FontWeight.SemiBold, color = Warna.Daun)
}

@Composable
private fun Pilihan(judul: String, pilihan: List<JSONObject>, tutup: () -> Unit, pilih: (String) -> Unit) {
    var cari by remember { mutableStateOf("") }
    AlertDialog(
        tutup, confirmButton = { TextButton(tutup) { Text("Tutup") } }, title = { Text(judul) },
        text = {
            Column {
                if (pilihan.size > 8) OutlinedTextField(cari, { cari = it }, Modifier.fillMaxWidth(), label = { Text("Cari") }, singleLine = true)
                LazyColumn(Modifier.heightIn(max = 380.dp)) {
                    items(pilihan.filter { it.optString("label").contains(cari, true) }) {
                        Text(it.optString("label"), Modifier.fillMaxWidth().clickable { pilih(it.optString("nilai")) }.padding(vertical = 13.dp))
                    }
                }
            }
        },
    )
}

private fun Context.bacaBerkas(u: Uri): BerkasKirim? {
    var nama = "lampiran"
    contentResolver.query(u, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use { if (it.moveToFirst()) nama = it.getString(0) ?: nama }
    val batas = 10 * 1024 * 1024
    val isi = contentResolver.openInputStream(u)?.use { masuk ->
        val h = java.io.ByteArrayOutputStream()
        val b = ByteArray(64 * 1024)
        while (true) {
            val n = masuk.read(b)
            if (n < 0) break
            h.write(b, 0, n)
            if (h.size() > batas) return null
        }
        h.toByteArray()
    } ?: return null
    return BerkasKirim(nama, contentResolver.getType(u) ?: "application/octet-stream", isi)
}
