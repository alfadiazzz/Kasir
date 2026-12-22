import java.util.Properties

// Kunci tanda tangan APK rilis (K-618), dipakai Gudang dan Manajemen. Panduan: docs/panduan-kunci-apk.md.
// Build rilis berhenti kalau kuncinya tidak ada, supaya APK bertanda tangan debug tidak pernah terpasang di toko.
val berkas = rootProject.file("key.properties")
val kunci = Properties().apply { if (berkas.exists()) berkas.inputStream().use { load(it) } }
val kurang = listOf("storeFile", "storePassword", "keyAlias", "keyPassword").filter { kunci.getProperty(it).isNullOrBlank() }
val masalah = when {
    !berkas.exists() -> "Berkas ${berkas.path} tidak ada."
    kurang.isNotEmpty() -> "Isian berikut kosong di ${berkas.path}: ${kurang.joinToString()}."
    !rootProject.file(kunci.getProperty("storeFile")).isFile -> "Berkas kunci ${rootProject.file(kunci.getProperty("storeFile")).path} tidak ditemukan."
    else -> null
}

val proyek = project
gradle.taskGraph.whenReady {
    val rilis = allTasks.any { it.project == proyek && Regex("(assemble|bundle|package|validateSigning).*Release").matches(it.name) }
    if (rilis && masalah != null) {
        throw GradleException("APK rilis tidak dibuat: kunci tanda tangan belum siap. $masalah Ikuti docs/panduan-kunci-apk.md.")
    }
}

extra["kunciRilis"] = if (masalah == null) kunci else Properties()
