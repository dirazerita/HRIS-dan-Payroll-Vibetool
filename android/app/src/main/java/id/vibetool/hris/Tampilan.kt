package id.vibetool.hris

import androidx.annotation.DrawableRes
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LocalTextStyle
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.Typography
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import org.json.JSONObject
import java.io.IOException

object Warna {
    val Latar = Color(0xFFF3F5F2)
    val Tinta = Color(0xFF16231D)
    val Tinta2 = Color(0xFF51615A)
    val Garis = Color(0xFFDFE5E0)
    val Daun = Color(0xFF0F6B4F)
    val DaunTua = Color(0xFF0A4A37)
    val DaunMuda = Color(0xFFE4F1EB)
    val Kunyit = Color(0xFFB86E00)
    val KunyitMuda = Color(0xFFFDF0D5)
    val Bata = Color(0xFF8F2A20)
    val BataMuda = Color(0xFFFBE7E4)
}

private val warna = lightColorScheme(
    primary = Warna.Daun, onPrimary = Color.White, primaryContainer = Warna.DaunMuda, onPrimaryContainer = Warna.DaunTua,
    secondaryContainer = Warna.DaunMuda, onSecondaryContainer = Warna.DaunTua, background = Warna.Latar, onBackground = Warna.Tinta,
    surface = Color.White, onSurface = Warna.Tinta, onSurfaceVariant = Warna.Tinta2, surfaceContainer = Color.White, surfaceContainerHigh = Color.White,
    outline = Color(0xFFB4C0B8), outlineVariant = Warna.Garis, error = Warna.Bata,
)

private val huruf = Typography().run {
    copy(
        headlineSmall = headlineSmall.copy(fontWeight = FontWeight.Bold, fontSize = 24.sp, lineHeight = 30.sp),
        titleMedium = titleMedium.copy(fontWeight = FontWeight.Bold, fontSize = 17.sp),
        bodyMedium = bodyMedium.copy(fontSize = 15.sp, lineHeight = 22.sp),
    )
}

@Composable
fun Tema(isi: @Composable () -> Unit) = MaterialTheme(colorScheme = warna, typography = huruf, content = isi)

/** Kerangka satu halaman: judul, tombol kembali bila perlu, lalu isi yang bisa digulir. */
@Composable
fun Halaman(judul: String, kembali: (() -> Unit)? = null, gulir: Boolean = true, isi: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxSize().background(Warna.Latar).statusBarsPadding()) {
        Row(Modifier.fillMaxWidth().heightIn(min = 60.dp).padding(horizontal = if (kembali == null) 20.dp else 6.dp), verticalAlignment = Alignment.CenterVertically) {
            if (kembali != null) IconButton(kembali) { Icon(painterResource(R.drawable.ic_kembali), "Kembali", Modifier.size(24.dp)) }
            Text(judul, style = MaterialTheme.typography.headlineSmall, modifier = Modifier.semantics { heading() })
        }
        val m = Modifier.fillMaxSize().padding(horizontal = 16.dp)
        Column(if (gulir) m.verticalScroll(rememberScrollState()).padding(bottom = 24.dp) else m, Arrangement.spacedBy(14.dp), content = isi)
    }
}

@Composable
fun Kartu(modifier: Modifier = Modifier, tekan: (() -> Unit)? = null, isi: @Composable ColumnScope.() -> Unit) {
    Card(
        (if (tekan != null) modifier.clickable(onClick = tekan) else modifier).fillMaxWidth(),
        shape = RoundedCornerShape(14.dp), border = BorderStroke(1.dp, Warna.Garis),
        colors = CardDefaults.cardColors(containerColor = Color.White), content = { Column(Modifier.padding(16.dp), Arrangement.spacedBy(6.dp), content = isi) },
    )
}

@Composable
fun Judul(t: String) = Text(t, style = MaterialTheme.typography.titleMedium)

@Composable
fun Redup(t: String, gaya: TextStyle = LocalTextStyle.current) = Text(t, color = Warna.Tinta2, style = gaya.copy(fontSize = 14.sp, lineHeight = 20.sp))

@Composable
fun Catatan(t: String, bahaya: Boolean = false) = Text(
    t, color = if (bahaya) Warna.Bata else Warna.DaunTua, fontWeight = FontWeight.Medium, fontSize = 14.sp, lineHeight = 20.sp,
    modifier = Modifier.fillMaxWidth().background(if (bahaya) Warna.BataMuda else Warna.DaunMuda, RoundedCornerShape(10.dp)).padding(12.dp),
)

@Composable
fun Lencana(status: String) {
    val (latar, teks) = when (status) {
        "disetujui", "dibayar", "berjalan", "selesai", "hadir" -> Warna.DaunMuda to Warna.DaunTua
        "ditolak", "alpa" -> Warna.BataMuda to Warna.Bata
        "diajukan", "telat" -> Warna.KunyitMuda to Color(0xFF7A4900)
        else -> Warna.Latar to Warna.Tinta2
    }
    Text(status.replace('_', ' ').replaceFirstChar { it.uppercase() }, color = teks, fontSize = 12.sp, fontWeight = FontWeight.SemiBold, modifier = Modifier.background(latar, RoundedCornerShape(6.dp)).padding(horizontal = 8.dp, vertical = 3.dp))
}

@Composable
fun BarisNilai(kiri: String, kanan: String, tebal: Boolean = false) = Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(12.dp)) {
    Text(kiri, Modifier.weight(1f), fontWeight = if (tebal) FontWeight.Bold else null)
    Text(kanan, fontWeight = if (tebal) FontWeight.Bold else FontWeight.SemiBold)
}

@Composable
fun Tombol(teks: String, modifier: Modifier = Modifier, aktif: Boolean = true, kedua: Boolean = false, tekan: () -> Unit) {
    val m = modifier.heightIn(min = 50.dp)
    val bentuk = RoundedCornerShape(10.dp)
    if (kedua) OutlinedButton(tekan, m, aktif, bentuk) { Text(teks, fontWeight = FontWeight.SemiBold) } else Button(tekan, m, aktif, bentuk) { Text(teks, fontWeight = FontWeight.SemiBold) }
}

@Composable
fun Ikon(@DrawableRes gambar: Int, uraian: String? = null) = Icon(painterResource(gambar), uraian, Modifier.size(24.dp))

@Composable
fun Merek(modifier: Modifier = Modifier, warna: Color = Warna.Tinta2) = Text(AplikasiHris.MEREK, modifier, color = warna, fontSize = 12.sp, lineHeight = 17.sp)

/** Memuat data dari server, dengan keadaan menunggu dan gagal yang bisa diulang. */
@Composable
fun Muat(kunci: Any?, sesiHabis: () -> Unit, ambil: suspend () -> JSONObject, isi: @Composable (JSONObject, muatUlang: () -> Unit) -> Unit) {
    var data by remember(kunci) { mutableStateOf<JSONObject?>(null) }
    var galat by remember(kunci) { mutableStateOf<String?>(null) }
    var ulang by remember(kunci) { mutableIntStateOf(0) }
    LaunchedEffect(kunci, ulang) {
        galat = null
        try {
            data = ambil()
        } catch (e: Ditolak) {
            if (e.kode == 401) sesiHabis() else galat = e.message
        } catch (_: IOException) {
            galat = "Tidak bisa menghubungi server. Periksa internet Anda."
        }
    }
    val d = data
    when {
        d != null -> {
            galat?.let { Catatan(it, true) }
            isi(d) { ulang++ }
        }
        galat != null -> Kartu {
            Text(galat ?: "")
            Tombol("Coba lagi", kedua = true) { ulang++ }
        }
        else -> Box(Modifier.fillMaxWidth().padding(40.dp), Alignment.Center) { CircularProgressIndicator() }
    }
}
