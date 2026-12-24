package id.vibetool.hris

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.annotation.DrawableRes
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContent { Tema { Aplikasi() } }
    }
}

sealed interface Layar {
    data object Beranda : Layar
    data object Pengajuan : Layar
    data object Slip : Layar
    data object Lainnya : Layar
    data class Isi(val jenis: String) : Layar
    data class RincianSlip(val id: Int) : Layar
    data object Persetujuan : Layar
    data object Kehadiran : Layar
    data object Kabar : Layar
}

private enum class Tab(val layar: Layar, val nama: String, @param:DrawableRes val ikon: Int) {
    Beranda(Layar.Beranda, "Absen", R.drawable.ic_rumah),
    Pengajuan(Layar.Pengajuan, "Pengajuan", R.drawable.ic_ajukan),
    Slip(Layar.Slip, "Slip gaji", R.drawable.ic_slip),
    Lainnya(Layar.Lainnya, "Lainnya", R.drawable.ic_lain),
}

@Composable
fun Aplikasi() {
    val k = LocalContext.current
    val sesi = k.hris.sesi
    var masuk by remember { mutableStateOf(sesi.kunci != null) }
    var pesan by remember { mutableStateOf<String?>(null) }
    if (!masuk) {
        MasukLayar(pesan) {
            masuk = true
            pesan = null
            k.hris.antrean.jadwalkan()
        }
        return
    }
    val keluar: (String?) -> Unit = {
        sesi.kunci = null
        LayananJejak.berhenti(k)
        pesan = it
        masuk = false
    }
    val habis = { keluar("Sesi Anda habis. Masuk lagi.") }
    var tab by remember { mutableStateOf(Tab.Beranda) }
    val tumpuk = remember { mutableStateListOf<Layar>() }
    val buka: (Layar) -> Unit = { tumpuk += it }
    val kembali: () -> Unit = { tumpuk.removeLastOrNull() }
    BackHandler(tumpuk.isNotEmpty() || tab != Tab.Beranda) { if (tumpuk.isNotEmpty()) kembali() else tab = Tab.Beranda }
    LaunchedEffect(Unit) {
        CekKabar.jadwalkan(k)
        if (k.hris.antrean.jumlah() > 0) k.hris.antrean.jadwalkan()
    }
    Scaffold(
        containerColor = Warna.Latar,
        bottomBar = {
            NavigationBar(containerColor = Color.White) {
                Tab.entries.forEach { t ->
                    NavigationBarItem(tab == t && tumpuk.isEmpty(), { tumpuk.clear(); tab = t }, { Ikon(t.ikon) }, label = { Text(t.nama, maxLines = 1) })
                }
            }
        },
    ) { p ->
        Box(Modifier.fillMaxSize().padding(bottom = p.calculateBottomPadding()).consumeWindowInsets(p).imePadding()) {
            when (val l = tumpuk.lastOrNull() ?: tab.layar) {
                Layar.Beranda -> BerandaLayar(habis, buka)
                Layar.Pengajuan -> PengajuanLayar(habis, buka)
                is Layar.Isi -> FormulirLayar(l.jenis, habis, kembali)
                Layar.Slip -> SlipLayar(habis, buka)
                is Layar.RincianSlip -> RincianSlipLayar(l.id, habis, kembali)
                Layar.Persetujuan -> PersetujuanLayar(habis, kembali)
                Layar.Kehadiran -> KehadiranLayar(habis, kembali)
                Layar.Kabar -> KabarLayar(habis, kembali)
                Layar.Lainnya -> LainnyaLayar(buka) { keluar(null) }
            }
        }
    }
}
