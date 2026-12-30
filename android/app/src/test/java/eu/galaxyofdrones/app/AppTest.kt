package eu.galaxyofdrones.app

import android.content.Intent
import android.net.Uri
import android.os.Looper
import android.view.View
import android.view.ViewGroup
import android.webkit.WebView
import android.widget.TextView
import okhttp3.mockwebserver.Dispatcher
import okhttp3.mockwebserver.MockResponse
import okhttp3.mockwebserver.MockWebServer
import okhttp3.mockwebserver.RecordedRequest
import okio.Buffer
import org.json.JSONObject
import org.junit.After
import org.junit.Assert.assertArrayEquals
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.Robolectric
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.Shadows.shadowOf
import org.robolectric.annotation.Config
import java.security.MessageDigest

/**
 * The network tests need their own address: ./gradlew testDebugUnitTest -PgameUrl=http://localhost:8099
 */
@RunWith(RobolectricTestRunner::class)
@Config(sdk = [35])
class AppTest {
    private val context get() = RuntimeEnvironment.getApplication()
    private val game = Uri.parse(BuildConfig.GAME_URL)
    private val requests = mutableListOf<String>()
    private var server: MockWebServer? = null
    private var hashes = mapOf<String, String>()
    private val newStyle = "body{color:gold}".toByteArray()

    @After
    fun stop() {
        server?.shutdown()
        SiteFiles::class.java.getDeclaredField("instance").apply { isAccessible = true }.set(null, null)
    }

    private fun md5(bytes: ByteArray) =
        MessageDigest.getInstance("MD5").digest(bytes).joinToString("") { "%02x".format(it) }

    private fun serve() {
        assumeTrue(game.host == "localhost" && game.port > 0)
        server = MockWebServer().apply {
            dispatcher = object : Dispatcher() {
                override fun dispatch(request: RecordedRequest): MockResponse {
                    val path = request.requestUrl!!.encodedPath
                    val answer = MockResponse().setHeader("ETag", "\"one\"")

                    requests += "$path ${request.getHeader("User-Agent")}"

                    return when {
                        path != "/android/files.json" -> answer.setBody(Buffer().write(newStyle))
                        request.getHeader("If-None-Match") == "\"one\"" -> answer.setResponseCode(304)
                        else -> answer.setBody(JSONObject(hashes).toString())
                    }
                }
            }
            start(game.port)
        }
    }

    private fun answer(path: String) = SiteFiles.get(context).answer(Uri.parse("${BuildConfig.GAME_URL}/$path"))

    @Test
    fun picturesComeFromTheApp() {
        val bytes = context.assets.open("site/images/art/android.jpg").readBytes()
        val answer = answer("images/art/android.jpg?id=${md5(bytes)}")!!

        assertEquals("image/jpeg", answer.mimeType)
        assertArrayEquals(bytes, answer.data.readBytes())
        assertEquals("text/css", answer("css/app.css")!!.mimeType)
        assertEquals("text/javascript", answer("js/galaxy.js")!!.mimeType)
        assertEquals("video/mp4", answer("videos/${context.assets.list("site/videos")!!.first()}")!!.mimeType)
    }

    @Test
    fun nothingElseComesFromTheApp() {
        listOf("", "api/sync", "css/../files.json", "images/%2e%2e/files.json", "admin", "images/none.png", "js/app.php")
            .forEach { assertNull(it, answer(it)) }
    }

    @Test
    fun changedFilesAreLoadedOnce() {
        serve()
        hashes = mapOf("css/app.css" to md5(newStyle))
        SiteFiles.get(context).refresh()
        assertArrayEquals(newStyle, answer("css/app.css")!!.data.readBytes())
        assertArrayEquals(newStyle, answer("css/app.css")!!.data.readBytes())
        // The list has not changed, so the website does not send it again.
        SiteFiles.get(context).refresh()
        assertArrayEquals(newStyle, answer("css/app.css")!!.data.readBytes())
        assertEquals(listOf("/android/files.json", "/css/app.css", "/android/files.json")
            .map { "$it GalaxyOfDronesApp/${BuildConfig.VERSION_CODE}" }, requests)
    }

    private fun texts(view: View): List<String> = when (view) {
        is TextView -> if (view.isShown) listOf(view.text.toString()) else listOf()
        is ViewGroup -> (0 until view.childCount).flatMap { texts(view.getChildAt(it)) }
        else -> listOf()
    }

    private fun page(view: View): WebView? = when (view) {
        is WebView -> view
        is ViewGroup -> (0 until view.childCount).firstNotNullOfOrNull { page(view.getChildAt(it)) }
        else -> null
    }

    @Test
    @Config(qualifiers = "de", sdk = [35])
    fun theGameStarts() {
        val activity = Robolectric.buildActivity(MainActivity::class.java).setup().get()
        val root = activity.window.decorView
        val view = page(root)!!

        assertEquals("${BuildConfig.GAME_URL}/", shadowOf(view).lastLoadedUrl)
        assertTrue(view.settings.userAgentString.endsWith("GalaxyOfDronesApp/${BuildConfig.VERSION_CODE}"))
        assertTrue(texts(root).toString(), texts(root).any { it.startsWith("Galaxie wird geladen") })
    }

    @Test
    fun googlePlayHasItsOwnRules() {
        shadowOf(context.packageManager).setInstallSourceInfo(context.packageName, "com.android.vending", "com.android.vending")

        val activity = Robolectric.buildActivity(MainActivity::class.java).setup().get()

        assertTrue(page(activity.window.decorView)!!.settings.userAgentString.endsWith(" GooglePlay"))
    }

    @Test
    fun nothingOfGoogleIsNeeded() {
        val activity = Robolectric.buildActivity(MainActivity::class.java).setup().get()
        var state: Any? = null

        // Without a project Play Games stays off, and the start asks nobody.
        PlayGame(activity).state { answer, _ -> state = answer }
        assertEquals(false, (state as JSONObject).getBoolean("is_configured"))

        var result = ""

        PlayAds(activity).show("", "", true) { result = it }
        repeat(100) {
            shadowOf(Looper.getMainLooper()).idle()
            if (result.isEmpty()) Thread.sleep(50)
        }
        assertEquals("unavailable", result)
    }

    @Test
    fun onlyLinksToTheGameOpenInTheApp() {
        val open = { address: String ->
            val intent = Intent(Intent.ACTION_VIEW, Uri.parse(address))

            shadowOf(page(Robolectric.buildActivity(MainActivity::class.java, intent).setup().get()
                .window.decorView)!!).lastLoadedUrl
        }

        assertEquals("${BuildConfig.GAME_URL}/forum", open("${BuildConfig.GAME_URL}/forum"))
        assertEquals("${BuildConfig.GAME_URL}/", open("https://example.com/forum"))
        assertNotNull(page(Robolectric.buildActivity(MainActivity::class.java).setup().get().window.decorView))
    }
}
