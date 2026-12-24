package id.vibetool.hris

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import androidx.core.content.edit
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/** Alamat server dan kunci masuk. Kuncinya disandikan dengan Android Keystore. */
class Sesi(konteks: Context) {
    private val simpan = konteks.getSharedPreferences("sesi", Context.MODE_PRIVATE)

    var server: String
        get() = simpan.getString("server", null) ?: BuildConfig.SERVER
        set(v) = simpan.edit { putString("server", v) }

    var akun: String
        get() = simpan.getString("akun", "") ?: ""
        set(v) = simpan.edit { putString("akun", v) }

    var nama: String
        get() = simpan.getString("nama", "") ?: ""
        set(v) = simpan.edit { putString("nama", v) }

    var kunci: String?
        get() = simpan.getString("kunci", null)?.let { runCatching { buka(it) }.getOrNull() }
        set(v) = simpan.edit { if (v == null) remove("kunci") else putString("kunci", tutup(v)) }

    var kabarTerakhir: Long
        get() = simpan.getLong("kabar", 0)
        set(v) = simpan.edit { putLong("kabar", v) }

    /** Jejak lokasi hanya dicatat setelah karyawan membaca dan menyetujui penjelasannya. */
    var setujuJejak: Boolean
        get() = simpan.getBoolean("setuju_jejak", false)
        set(v) = simpan.edit { putBoolean("setuju_jejak", v) }

    private fun rahasia(): SecretKey {
        val gudang = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (gudang.getKey("sesi", null) as? SecretKey)?.let { return it }
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore").run {
            init(
                KeyGenParameterSpec.Builder("sesi", KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                    .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                    .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                    .build(),
            )
            generateKey()
        }
    }

    private fun tutup(teks: String): String {
        val c = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.ENCRYPT_MODE, rahasia()) }
        return Base64.encodeToString(c.iv + c.doFinal(teks.toByteArray()), Base64.NO_WRAP)
    }

    private fun buka(teks: String): String {
        val b = Base64.decode(teks, Base64.NO_WRAP)
        val c = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.DECRYPT_MODE, rahasia(), GCMParameterSpec(128, b, 0, 12)) }
        return String(c.doFinal(b, 12, b.size - 12))
    }

    companion object {
        /** Alamat yang diketik karyawan dirapikan. Hanya https, kecuali emulator saat pengembangan. */
        fun rapikanServer(ketikan: String): String? {
            var a = ketikan.trim().trimEnd('/')
            if (a.isEmpty() || a.any { it.isWhitespace() }) return null
            if (!a.contains("://")) a = "https://$a"
            val sah = Regex("^https://[A-Za-z0-9.-]+(:\\d+)?(/[\\w./-]*)?$").matches(a) ||
                Regex("^http://(10\\.0\\.2\\.2|localhost)(:\\d+)?$").matches(a)
            return if (sah) a else null
        }
    }
}
