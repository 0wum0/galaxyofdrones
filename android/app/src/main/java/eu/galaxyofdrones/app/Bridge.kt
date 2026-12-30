package eu.galaxyofdrones.app

import android.Manifest
import android.content.ClipData
import android.content.ContentValues
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Environment
import android.provider.MediaStore
import android.util.Base64
import android.webkit.WebView
import android.widget.Toast
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import androidx.webkit.JavaScriptReplyProxy
import androidx.webkit.WebMessageCompat
import androidx.webkit.WebViewCompat
import androidx.webkit.WebViewFeature
import org.json.JSONObject
import java.io.File
import kotlin.concurrent.thread

/**
 * Lets the website share, save films and show messages. The view only gives it
 * to pages of the own address.
 */
class Bridge(private val activity: MainActivity) : WebViewCompat.WebMessageListener {
    private val folder = File(activity.cacheDir, "shared")
    private var file: File? = null
    private var type = ""
    private val shop = PlayShop(activity)
    private val ads = PlayAds(activity)
    private val game = PlayGame(activity)

    fun connect(view: WebView) {
        if (WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) {
            WebViewCompat.addWebMessageListener(view, "GalaxyBridge", setOf(BuildConfig.GAME_URL), this)
        }
    }

    override fun onPostMessage(
        view: WebView, message: WebMessageCompat, sourceOrigin: Uri, isMainFrame: Boolean,
        replyProxy: JavaScriptReplyProxy,
    ) {
        val data = runCatching { JSONObject(message.data.orEmpty()) }.getOrNull() ?: return

        if (!isMainFrame) {
            return
        }

        val id = data.optInt("id")
        val answer = { result: Any?, error: String? ->
            val json = JSONObject().put("id", id).put("result", result ?: JSONObject.NULL)

            error?.let { json.put("error", it) }
            activity.runOnUiThread { runCatching { replyProxy.postMessage(json.toString()) } }
            Unit
        }

        runCatching { run(data, answer) }.onFailure { answer(null, "UnknownError") }
    }

    private fun run(data: JSONObject, answer: (Any?, String?) -> Unit) {
        when (data.getString("action")) {
            "share" -> {
                share(Intent(Intent.ACTION_SEND).setType("text/plain"), data)
                answer(null, null)
            }
            "file-start" -> {
                start(data.optString("name"), data.optString("type"))
                answer(null, null)
            }
            "file-part" -> {
                val target = requireNotNull(file)
                val bytes = Base64.decode(data.getString("data"), Base64.DEFAULT)

                check(target.length() + bytes.size <= MAX_SIZE)
                target.appendBytes(bytes)
                answer(null, null)
            }
            "file-save" -> save(requireNotNull(file), answer)
            "share-file" -> {
                val uri = FileProvider.getUriForFile(
                    activity, "${activity.packageName}.files", requireNotNull(file),
                )
                val intent = Intent(Intent.ACTION_SEND).setType(type)
                    .putExtra(Intent.EXTRA_STREAM, uri)
                    .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)

                intent.clipData = ClipData.newRawUri(null, uri)
                share(intent, data)
                answer(null, null)
            }
            "push-permission" -> answer(permission(), null)
            "push-request" -> request(answer)
            "push-subscription" -> answer(Push.subscription(activity), null)
            "push-subscribe" -> Push.subscribe(activity, data.getString("key")) {
                answer(it, if (it == null) "AbortError" else null)
            }
            "push-unsubscribe" -> {
                Push.unsubscribe(activity)
                answer(null, null)
            }
            "shop-products" -> shop.load(strings(data, "products"), answer)
            "shop-buy" -> shop.buy(
                data.getString("product"), data.getString("account"), data.getString("token"), answer,
            )
            "shop-open" -> shop.open(answer)
            "ad-show" -> ads.show(
                data.getString("app"), data.getString("unit"), data.optBoolean("is_test"),
            ) { answer(it, null) }
            "ad-privacy" -> ads.showPrivacy(data.getString("app")) { answer(it, null) }
            "games-state" -> game.state(answer)
            "games-connect" -> game.connect(answer)
            "games-sync" -> {
                game.sync(data)
                answer(null, null)
            }
            "games-achievements" -> game.showAchievements(answer)
            "games-scores" -> game.showScores(answer)
            else -> answer(null, "NotSupportedError")
        }
    }

    private fun strings(data: JSONObject, name: String) =
        data.getJSONArray(name).let { list -> List(list.length()) { list.getString(it) } }

    fun close() = shop.close()

    private fun share(intent: Intent, data: JSONObject) {
        intent.putExtra(Intent.EXTRA_TEXT, data.optString("text"))
        data.optString("title").ifEmpty { null }?.let { intent.putExtra(Intent.EXTRA_SUBJECT, it) }
        activity.startActivity(Intent.createChooser(intent, activity.getString(R.string.share)))
    }

    private fun start(name: String, mime: String) {
        val safe = name.replace(Regex("[^\\w.-]"), "-").trim('.', '-').takeLast(80)

        type = mime.substringBefore(';').lowercase()
        // The website only sends films and pictures.
        require(safe.isNotEmpty() && (type.startsWith("video/") || type.startsWith("image/")))
        folder.deleteRecursively()
        folder.mkdirs()
        file = File(folder, safe).apply { createNewFile() }
    }

    /**
     * Put the film into the gallery. Old systems would need the permission for
     * all files, so there the player chooses the place.
     */
    private fun save(source: File, answer: (Any?, String?) -> Unit) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.Q) {
            run(JSONObject().put("action", "share-file"), answer)

            return
        }

        val isVideo = type.startsWith("video/")

        thread {
            val isSaved = runCatching {
                val resolver = activity.contentResolver
                val target = if (isVideo) Environment.DIRECTORY_MOVIES else Environment.DIRECTORY_PICTURES
                val values = ContentValues().apply {
                    put(MediaStore.MediaColumns.DISPLAY_NAME, source.name)
                    put(MediaStore.MediaColumns.MIME_TYPE, type)
                    put(MediaStore.MediaColumns.RELATIVE_PATH, "$target/Galaxy of Drones")
                    put(MediaStore.MediaColumns.IS_PENDING, 1)
                }
                val uri = requireNotNull(resolver.insert(
                    if (isVideo) {
                        MediaStore.Video.Media.EXTERNAL_CONTENT_URI
                    } else {
                        MediaStore.Images.Media.EXTERNAL_CONTENT_URI
                    },
                    values,
                ))

                requireNotNull(resolver.openOutputStream(uri)).use { output ->
                    source.inputStream().use { it.copyTo(output) }
                }
                resolver.update(uri, ContentValues().apply {
                    put(MediaStore.MediaColumns.IS_PENDING, 0)
                }, null, null)
            }.isSuccess

            activity.runOnUiThread {
                val text = if (isSaved) R.string.saved else R.string.not_saved

                Toast.makeText(activity, text, Toast.LENGTH_LONG).show()
            }
            answer(null, if (isSaved) null else "UnknownError")
        }
    }

    /**
     * The same words as in a browser.
     */
    private fun permission(): String {
        if (Build.VERSION.SDK_INT >= 33 && ContextCompat.checkSelfPermission(
                activity, Manifest.permission.POST_NOTIFICATIONS,
            ) != PackageManager.PERMISSION_GRANTED) {
            return if (activity.wasAsked()
                && !activity.shouldShowRequestPermissionRationale(Manifest.permission.POST_NOTIFICATIONS)) {
                "denied"
            } else {
                "default"
            }
        }

        return if (NotificationManagerCompat.from(activity).areNotificationsEnabled()) "granted" else "denied"
    }

    private fun request(answer: (Any?, String?) -> Unit) {
        if (Build.VERSION.SDK_INT >= 33 && permission() == "default") {
            activity.askForMessages { answer(permission(), null) }
        } else {
            answer(permission(), null)
        }
    }

    private companion object {
        const val MAX_SIZE = 200L * 1024 * 1024
    }
}
