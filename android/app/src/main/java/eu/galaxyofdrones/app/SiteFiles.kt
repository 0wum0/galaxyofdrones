package eu.galaxyofdrones.app

import android.content.Context
import android.net.Uri
import android.webkit.WebResourceResponse
import org.json.JSONObject
import java.io.File
import java.io.InputStream
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest
import java.util.concurrent.ConcurrentHashMap

/**
 * Gives the pictures, films, styles and scripts of the website from the app, so
 * the server does not have to send them. If a file has changed since the app
 * was built, it is loaded once and kept.
 */
class SiteFiles private constructor(context: Context) {
    private val assets = context.assets
    private val folder = File(context.filesDir, "site").apply { mkdirs() }
    private val list = File(context.filesDir, "files.json")
    private val bundled: Map<String, String> by lazy {
        assets.open("files.json").use { parse(it.readBytes().decodeToString()) }
    }
    private val locks = ConcurrentHashMap<String, Any>()

    @Volatile
    private var current: Map<String, String> = emptyMap()

    init {
        runCatching { current = parse(list.readText()) }
    }

    private fun parse(text: String): Map<String, String> = JSONObject(text).let { json ->
        json.keys().asSequence().associateWith { json.getString(it) }
    }

    /**
     * Ask the website which files are new. It only answers with the list if it
     * has changed.
     */
    fun refresh() {
        val state = File(list.path + ".etag")

        runCatching {
            val connection = connect("${BuildConfig.GAME_URL}/android/files.json")

            if (list.exists() && state.exists()) {
                connection.setRequestProperty("If-None-Match", state.readText())
            }

            if (connection.responseCode == HttpURLConnection.HTTP_OK) {
                val text = connection.inputStream.use { it.readBytes().decodeToString() }

                current = parse(text)
                state.delete()
                list.writeText(text)
                connection.getHeaderField("ETag")?.let { state.writeText(it) }
                clean()
            }

            connection.disconnect()
        }
    }

    private fun clean() {
        val hashes = current.values.toSet()

        folder.listFiles()?.filter { it.name !in hashes }?.forEach { it.delete() }
    }

    /**
     * Get the answer for the view, or nothing if the website has to answer.
     */
    fun answer(uri: Uri): WebResourceResponse? {
        val path = uri.path?.trimStart('/') ?: return null

        if (!PATH.matches(path) || ".." in path) {
            return null
        }

        val type = TYPES[path.substringAfterLast('.')] ?: return null
        // The page already knows the newest version of some files.
        val version = uri.getQueryParameter("id")?.takeIf { HASH.matches(it) }
        val stream = open(path, version) ?: return null

        return WebResourceResponse(
            type, if (type.startsWith("text/")) "utf-8" else null, 200, "OK",
            mapOf("Cache-Control" to "max-age=86400"), stream,
        )
    }

    /**
     * Get a file for a message, it can also come from the website.
     */
    fun open(path: String, version: String? = null): InputStream? {
        val own = bundled[path]
        val hash = version ?: current[path] ?: own ?: return null

        if (hash == own) {
            return runCatching { assets.open("site/$path") }.getOrNull()
        }

        // The view can load films in parts, so it does this itself.
        if (path.startsWith("videos/")) {
            return null
        }

        return synchronized(locks.getOrPut(hash) { Any() }) { stored(path, hash) }
    }

    private fun stored(path: String, hash: String): InputStream? {
        val file = File(folder, hash)

        if (!file.exists()) {
            val bytes = runCatching {
                val connection = connect("${BuildConfig.GAME_URL}/$path?id=$hash")

                if (connection.responseCode == HttpURLConnection.HTTP_OK) {
                    connection.inputStream.use { it.readBytes() }
                } else {
                    null
                }
            }.getOrNull() ?: return null

            // The website is even newer than the list, so nothing is kept.
            if (md5(bytes) != hash) {
                return bytes.inputStream()
            }

            val part = File.createTempFile("part", null, folder)

            runCatching { part.writeBytes(bytes) }

            if (part.length() != bytes.size.toLong() || !part.renameTo(file)) {
                part.delete()

                return bytes.inputStream()
            }
        }

        return runCatching { file.inputStream() }.getOrNull()
    }

    private fun connect(address: String) = (URL(address).openConnection() as HttpURLConnection).apply {
        connectTimeout = 10_000
        readTimeout = 20_000
        instanceFollowRedirects = false
        setRequestProperty("User-Agent", "$USER_AGENT/${BuildConfig.VERSION_CODE}")
    }

    companion object {
        const val USER_AGENT = "GalaxyOfDronesApp"

        private val PATH = Regex("^(css|fonts|images|js|videos|voice)/[\\w./-]+$")
        private val HASH = Regex("^[0-9a-f]{32}$")
        private val TYPES = mapOf(
            "css" to "text/css", "js" to "text/javascript", "json" to "application/json",
            "png" to "image/png", "jpg" to "image/jpeg", "webp" to "image/webp",
            "gif" to "image/gif", "svg" to "image/svg+xml", "ico" to "image/x-icon",
            "woff" to "font/woff", "woff2" to "font/woff2", "ttf" to "font/ttf",
            "mp3" to "audio/mpeg", "m4a" to "audio/mp4", "ogg" to "audio/ogg",
            "mp4" to "video/mp4", "webm" to "video/webm",
        )

        @Volatile
        private var instance: SiteFiles? = null

        fun get(context: Context): SiteFiles = instance ?: synchronized(this) {
            instance ?: SiteFiles(context.applicationContext).also { instance = it }
        }

        private fun md5(bytes: ByteArray) = MessageDigest.getInstance("MD5").digest(bytes)
            .joinToString("") { "%02x".format(it) }
    }
}
