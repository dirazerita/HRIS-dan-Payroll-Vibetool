package id.vibetool.hris

import android.os.Build
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.io.IOException

@Composable
fun MasukLayar(pesanAwal: String?, berhasil: () -> Unit) {
    val a = LocalContext.current.hris
    val lingkup = rememberCoroutineScope()
    var server by rememberSaveable { mutableStateOf(a.sesi.server.removePrefix("https://")) }
    var email by rememberSaveable { mutableStateOf("") }
    var sandi by remember { mutableStateOf("") }
    var kode by remember { mutableStateOf("") }
    var perluKode by rememberSaveable { mutableStateOf(false) }
    var galat by remember { mutableStateOf(pesanAwal) }
    var sibuk by remember { mutableStateOf(false) }

    fun masuk() {
        val alamat = Sesi.rapikanServer(server)
        if (alamat == null) {
            galat = "Alamat aplikasi belum benar. Tanyakan ke HR, contohnya hr.perusahaan.co.id."
            return
        }
        a.sesi.server = alamat
        a.sesi.kunci = null
        sibuk = true
        galat = null
        lingkup.launch {
            try {
                val isi = JSONObject().put("email", email.trim()).put("password", sandi).put("perangkat", "${Build.MANUFACTURER} ${Build.MODEL}".take(110))
                if (perluKode) isi.put("kode", kode.trim())
                val r = a.api.pos("masuk", isi)
                a.sesi.akun = email.trim().lowercase()
                a.sesi.nama = r.optString("nama")
                a.sesi.kunci = r.getString("token")
                berhasil()
            } catch (e: Ditolak) {
                if (e.isi.optBoolean("perlu_kode")) perluKode = true
                galat = e.message
            } catch (_: IOException) {
                galat = "Server tidak bisa dihubungi. Periksa alamat dan internet Anda."
            } finally {
                sibuk = false
            }
        }
    }

    Column(Modifier.fillMaxSize().background(Warna.DaunTua).safeDrawingPadding().imePadding().verticalScroll(rememberScrollState()).padding(20.dp), Arrangement.spacedBy(16.dp, androidx.compose.ui.Alignment.CenterVertically)) {
        Text("HRIS & Payroll Vibetool", color = Color.White, style = MaterialTheme.typography.headlineSmall)
        Kartu {
            Judul("Masuk")
            galat?.let { Catatan(it, true) }
            val lebar = Modifier.fillMaxWidth()
            OutlinedTextField(server, { server = it }, lebar, label = { Text("Alamat aplikasi") }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri))
            OutlinedTextField(email, { email = it }, lebar, label = { Text("Email") }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email))
            OutlinedTextField(sandi, { sandi = it }, lebar, label = { Text("Kata sandi") }, singleLine = true, visualTransformation = PasswordVisualTransformation(), keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password))
            if (perluKode) OutlinedTextField(kode, { kode = it }, lebar, label = { Text("Kode verifikasi 6 angka") }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number))
            Tombol(if (sibuk) "Sedang masuk" else "Masuk", lebar, !sibuk && email.isNotBlank() && sandi.isNotEmpty(), tekan = ::masuk)
        }
        Merek(warna = Color.White.copy(alpha = .75f))
    }
}
