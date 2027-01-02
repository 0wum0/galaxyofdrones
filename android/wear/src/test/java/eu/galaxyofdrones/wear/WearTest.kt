package eu.galaxyofdrones.wear

import android.Manifest
import android.app.Activity
import android.app.NotificationManager
import android.graphics.Bitmap
import android.graphics.BitmapShader
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.Shader
import android.os.Handler
import android.os.Looper
import android.view.PixelCopy
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.ViewRootForTest
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onAllNodesWithText
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.onRoot
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performTouchInput
import androidx.compose.ui.test.swipe
import androidx.compose.ui.test.swipeUp
import androidx.wear.compose.material3.AppScaffold
import androidx.wear.protolayout.LayoutElementBuilders
import androidx.wear.watchface.complications.data.ComplicationType
import androidx.wear.watchface.complications.datasource.ComplicationRequest
import androidx.work.Configuration
import androidx.work.ListenableWorker
import androidx.work.testing.SynchronousExecutor
import androidx.work.testing.TestListenableWorkerBuilder
import androidx.work.testing.WorkManagerTestInitHelper
import androidx.work.workDataOf
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.runBlocking
import okhttp3.mockwebserver.Dispatcher
import okhttp3.mockwebserver.MockResponse
import okhttp3.mockwebserver.MockWebServer
import okhttp3.mockwebserver.RecordedRequest
import org.json.JSONObject
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.Robolectric
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.Shadows.shadowOf
import org.robolectric.annotation.Config
import java.io.File
import java.util.Collections

/** The size of the Pixel Watch. */
@RunWith(RobolectricTestRunner::class)
@Config(sdk = [35], qualifiers = "de-w228dp-h228dp-small-notlong-round-watch-xhdpi")
class WearTest {
    @get:Rule val compose = createComposeRule()

    private val context get() = RuntimeEnvironment.getApplication() as WearApp
    private val requests = Collections.synchronizedList(mutableListOf<RecordedRequest>())
    private val answers = mutableMapOf<String, MockResponse>()
    private lateinit var server: MockWebServer
    private lateinit var game: Game

    private fun file(name: String) = javaClass.getResource("/$name.json")!!.readText()

    private fun json(text: String, status: Int = 200) =
        MockResponse().setResponseCode(status).setHeader("Content-Type", "application/json").setBody(text)

    private val attack get() = game.empire.value!!.attacks.first()

    @Before
    fun start() {
        WorkManagerTestInitHelper.initializeTestWorkManager(
            context, Configuration.Builder().setExecutor(SynchronousExecutor()).build(),
        )
        shadowOf(context).grantPermissions(Manifest.permission.POST_NOTIFICATIONS)

        val ids = JSONObject(file("state")).getJSONObject("fleets").getJSONArray("threats").objects { it.getInt("id") }

        answers["GET /api/wear/state"] = json(file("state"))
        answers["GET /api/wear/threat/${ids[0]}"] = json(file("threat"))
        answers["GET /api/wear/threat/${ids[1]}"] = json(file("threat2"))
        answers["GET /api/wear/planet/39"] = json(file("planet"))
        answers["GET /api/wear/conversation"] = json(file("conversation"))
        answers["GET /api/wear/conversation/Void_Raider"] = json(file("chat"))

        mapOf(
            "battle" to "battle", "yard" to "yards", "yard/7" to "yard", "technology" to "technology", "alliance" to "alliance",
        ).forEach { (path, name) -> answers["GET /api/wear/$path"] = json(file(name)) }

        server = MockWebServer().apply {
            dispatcher = object : Dispatcher() {
                override fun dispatch(request: RecordedRequest): MockResponse {
                    requests += request
                    return answers["${request.method} ${request.path}"]
                        ?: if (request.method == "GET") json("{}", 404) else MockResponse().setResponseCode(204)
                }
            }
            start()
        }
        game = Game(context, server.url("/").toString().trimEnd('/'), Dispatchers.Unconfined)
        game.store.clear()
        context.game = game
        game.connect("key")
    }

    @After
    fun stop() = server.shutdown()

    private fun posts() = requests.filter { it.method == "POST" }.map { it.path }

    private fun notifications() = shadowOf(context.getSystemService(NotificationManager::class.java)).allNotifications

    @Test
    fun api() = runBlocking {
        val empire = game.refresh()

        assertEquals("Captain_Nova", empire.player.name)
        assertEquals("Bearer key", requests.first().getHeader("Authorization"))
        assertEquals(2, empire.attacks.size)
        // The energy grows without a new request, the time runs out.
        assertEquals(empire.player.energy + empire.player.rate, empire.energy(empire.loadedAt + 3_600_000))
        assertEquals(0, empire.left(10, empire.loadedAt + 20_000))
        // The last state survives the end of the app.
        assertEquals("Captain_Nova", Game(context).empire.value!!.player.name)

        answers["POST /api/wear/shield/39"] = json("""{"message":"x"}""", 402)
        answers["POST /api/wear/login"] = json("""{"errors":{"x":["Schon abgeholt"]}}""", 422)
        assertEquals("Nicht genug Solarion", failure { game.order("shield/39") })
        assertEquals("Schon abgeholt", failure { game.order("login") })

        // Disconnected in the settings of the game.
        answers["GET /api/wear/state"] = json("{}", 401)
        failure { game.refresh() }
        assertFalse(game.isConnected.value)
        assertNull(game.store.token)
        assertNull(game.store.state)
    }

    private suspend fun failure(block: suspend () -> Unit): String? = try {
        block()
        null
    } catch (e: ApiError) {
        game.message(e)
    }

    @Test
    fun alarm() = runBlocking {
        val worker = TestListenableWorkerBuilder<RefreshWorker>(context).build()

        assertEquals(ListenableWorker.Result.success(), worker.doWork())
        assertEquals(2, notifications().size)

        val first = notifications().first { "Phodrios" in it.extras.getCharSequence("android.text").toString() }
        assertEquals(listOf("Abwehren", "Flotte retten"), first.actions.map { it.title.toString() })
        val second = notifications().first { "Klaklios" in it.extras.getCharSequence("android.text").toString() }
        // With bad chances saving the ships is the first answer.
        assertEquals(listOf("Flotte retten", "Abwehren"), second.actions.map { it.title.toString() })

        // The same attack does not ring twice.
        context.getSystemService(NotificationManager::class.java).cancelAll()
        worker.doWork()
        assertEquals(0, notifications().size)

        // The button gives the order.
        val intent = shadowOf(first.actions[0].actionIntent).savedIntent
        assertEquals("defend", intent.getStringExtra(OrderWorker.ORDER))
        ActionReceiver().onReceive(context, intent)
        assertEquals("Jäger gestartet!", notifications().single().extras.getCharSequence("android.text").toString())

        val order = TestListenableWorkerBuilder<OrderWorker>(context)
        order.setInputData(workDataOf(OrderWorker.ORDER to "save", OrderWorker.FLEET to attack.id, OrderWorker.PLANET to 19623)).build().doWork()
        val request = requests.last { it.method == "POST" }
        assertEquals("/api/wear/threat/${attack.id}/save", request.path)
        assertEquals(19623, JSONObject(request.body.readUtf8()).getInt("planet_id"))
        assertEquals("Flotte ist in Sicherheit unterwegs!", notifications().single().extras.getCharSequence("android.text").toString())

        // A refused order is told, not sent again.
        answers["POST /api/wear/threat/${attack.id}/defend"] = json("""{"errors":{"fleet":["Zu spät"]}}""", 422)
        order.setInputData(workDataOf(OrderWorker.ORDER to "defend", OrderWorker.FLEET to attack.id)).build().doWork()
        assertEquals("Zu spät", notifications().single().extras.getCharSequence("android.text").toString())
        assertEquals(2, posts().count { it!!.endsWith("/defend") })
    }

    @Test
    fun push() = runBlocking {
        val address = JSONObject().put("endpoint", "https://push.example/1").put("public_key", "a").put("auth_token", "b")

        game.store.pushKey = JSONObject(file("state")).getString("push_key")
        game.store.push = address.toString()
        game.refresh()
        game.refresh()

        val sent = requests.filter { it.method == "PUT" }
        assertEquals(1, sent.size)
        assertEquals("attack", JSONObject(sent[0].body.readUtf8()).getJSONArray("types").getString(0))

        game.store.hasAttacks = false
        game.refresh()
        assertEquals(2, requests.count { it.method == "PUT" })
        Alerts.receive(context, JSONObject("""{"title":"Angriff","text":"x","tag":"galaxy-attack","is_urgent":true}"""))
        assertEquals(0, notifications().size)
        Alerts.receive(context, JSONObject("""{"title":"Neue Nachricht","text":"Hallo","tag":"galaxy-message"}"""))
        assertEquals("Neue Nachricht", notifications().first().extras.getCharSequence("android.title").toString())
    }

    @Test
    fun surfaces() = runBlocking {
        fun texts(element: Any?): List<String> = when (element) {
            is LayoutElementBuilders.Box -> element.contents.flatMap(::texts)
            is LayoutElementBuilders.Column -> element.contents.flatMap(::texts)
            is LayoutElementBuilders.Row -> element.contents.flatMap(::texts)
            is LayoutElementBuilders.Text -> listOf(element.text!!.value)
            else -> emptyList()
        }

        val tiles = listOf(EmpireTile::class.java, FleetTile::class.java, WorkTile::class.java)
            .map { Robolectric.buildService(it).create().get() }
        val complications = Surfaces.COMPLICATIONS.map { Robolectric.buildService(it).create().get() }
        suspend fun data(type: ComplicationType) = complications.map {
            it.onComplicationRequest(ComplicationRequest(1, type, false)).also { data -> if (data != null) assertEquals(type, data.type) }
        }

        // Before the first connection there is something to see everywhere.
        game.store.clear()
        tiles.forEach { assertTrue("Uhr verbinden" in texts(it.layout(null))) }
        assertTrue(data(ComplicationType.SHORT_TEXT).all { it != null })

        val empire = game.refresh()
        assertTrue(texts(tiles[0].layout(empire)).any { it.startsWith("Angriff um") })
        assertTrue(texts(tiles[1].layout(empire)).any { it == "neu30716 → Phodrios" })
        assertTrue("Belohnungen: 4" in texts(tiles[2].layout(empire)))

        listOf(ComplicationType.SHORT_TEXT, ComplicationType.LONG_TEXT).forEach { type ->
            assertTrue(data(type).all { it != null })
            assertTrue(complications.all { it.getPreviewData(type) != null })
        }
        // The storage, the level and the tasks can also draw a bar.
        assertEquals(3, data(ComplicationType.RANGED_VALUE).count { it != null })
        assertNull(complications[0].onComplicationRequest(ComplicationRequest(1, ComplicationType.SMALL_IMAGE, false)))
    }

    /** The watch face names these classes, they must be there. */
    @Test
    fun watchFace() {
        val face = File("../watchface/src/main/res/raw/watchface.xml").readText()
        val names = Regex("primaryProvider=\"eu\\.galaxyofdrones\\.app/([^\"]+)\"").findAll(face).map { it.groupValues[1] }.toList()

        assertEquals(5, names.size)
        names.forEach { name -> assertTrue(name, Surfaces.COMPLICATIONS.any { it.name == name }) }
    }

    @Test
    fun loud() = runBlocking {
        game.store.isLoud = true
        TestListenableWorkerBuilder<RefreshWorker>(context).build().doWork()
        assertTrue(notifications().all { it.flags and android.app.Notification.FLAG_INSISTENT != 0 })
    }

    @Test
    fun formats() {
        assertEquals("9.999", Format.number(9999))
        assertEquals("12,3K", Format.number(12_399))
        assertEquals("1M", Format.number(1_000_000))
        assertEquals("1:05", Format.time(65))
        assertEquals("1:00:05", Format.time(3605))
        assertEquals("2d 3h", Format.time(2 * 86400 + 3 * 3600))
        assertEquals("kein Datum", Format.day("kein Datum"))
    }

    private lateinit var command: Command

    private fun show(content: @Composable () -> Unit) {
        compose.mainClock.autoAdvance = false
        compose.setContent {
            val scope = rememberCoroutineScope()

            command = androidx.compose.runtime.remember { Command(game, scope) }
            GalaxyTheme {
                Box(Modifier.fillMaxSize().background(Color.Black)) {
                    AppScaffold { content() }
                    CommandOverlay(command)
                }
            }
        }
        compose.mainClock.advanceTimeBy(1500)
    }

    /** Save a round picture of the screen. */
    private fun picture(name: String) {
        val view = (compose.onRoot().fetchSemanticsNode().root as ViewRootForTest).view
        val image = Bitmap.createBitmap(view.width, view.height, Bitmap.Config.ARGB_8888)

        PixelCopy.request((view.context as Activity).window, image, { assertEquals(PixelCopy.SUCCESS, it) }, Handler(Looper.getMainLooper()))
        shadowOf(Looper.getMainLooper()).idle()

        val directory = System.getProperty("screens") ?: return
        val round = Bitmap.createBitmap(image.width, image.height, Bitmap.Config.ARGB_8888)

        Canvas(round).drawCircle(image.width / 2f, image.height / 2f, image.width / 2f, Paint(Paint.ANTI_ALIAS_FLAG).apply {
            shader = BitmapShader(image, Shader.TileMode.CLAMP, Shader.TileMode.CLAMP)
        })
        File(directory).mkdirs()
        File(directory, "$name.png").outputStream().use { round.compress(Bitmap.CompressFormat.PNG, 100, it) }
    }

    private fun scroll(times: Int = 1) = repeat(times) {
        compose.onRoot().performTouchInput { swipeUp(durationMillis = 300) }
        compose.mainClock.advanceTimeBy(1500)
    }

    private fun screen(name: String, pictures: Int = 2, content: @Composable (Empire) -> Unit) {
        val empire = runBlocking { game.refresh() }

        show { content(empire) }
        picture("$name-1")
        repeat(pictures - 1) {
            scroll()
            picture("$name-${it + 2}")
        }
    }

    @Test fun home() = screen("home", 4) { HomeScreen(it, command) {} }

    @Test fun peace() {
        val state = JSONObject(file("state"))
        state.getJSONObject("fleets").put("threats", org.json.JSONArray())
        answers["GET /api/wear/state"] = json(state.toString())
        screen("peace", 1) { HomeScreen(it, command) {} }
    }

    private fun rescued() {
        val state = JSONObject(file("state"))
        state.getJSONObject("fleets").put("threats", org.json.JSONArray())
        state.put("rescues", org.json.JSONArray("""[{"id":5,"from":"Klaklios","to":"Phodrios","ships":1240,"is_flying":true,"seconds":95}]"""))
        answers["GET /api/wear/state"] = json(state.toString())
    }

    @Test fun rescue() {
        rescued()
        screen("rescue", 1) { HomeScreen(it, command) {} }
        compose.onRoot().performTouchInput { swipe(center, center.copy(y = 20f), 1200) }
        compose.mainClock.advanceTimeBy(1500)
        picture("rescue-2")
        compose.onAllNodesWithText("Flotte zurückholen")[0].performClick()
        compose.mainClock.advanceTimeBy(600)
        assertEquals(listOf("/api/wear/rescue/5"), posts())
        compose.onNodeWithText("Deine Flotte kommt nach Hause!").assertExists()
    }

    @Test
    fun comeBack() = runBlocking {
        rescued()
        val worker = TestListenableWorkerBuilder<RefreshWorker>(context).build()
        worker.doWork()
        val back = notifications().single()
        assertEquals("Flotte zurückholen", back.actions.single().title.toString())

        ActionReceiver().onReceive(context, shadowOf(back.actions[0].actionIntent).savedIntent)
        assertEquals(listOf("/api/wear/rescue/5"), posts())
        assertEquals("Deine Flotte kommt nach Hause!", notifications().single().extras.getCharSequence("android.text").toString())

        // It is told only once.
        context.getSystemService(NotificationManager::class.java).cancelAll()
        worker.doWork()
        assertEquals(0, notifications().size)
    }

    @Test fun radar() = screen("radar") { RadarScreen(it) {} }

    @Test fun planets() = screen("planets") { PlanetsScreen(it) {} }

    @Test fun planet() = screen("planet", 4) { PlanetScreen(it, command, 39) }

    @Test fun threat() {
        screen("threat", 3) { ThreatScreen(it, command, attack.id) }
    }

    @Test fun hopeless() = screen("hopeless") { ThreatScreen(it, command, it.attacks[1].id) }

    @Test fun defend() {
        screen("defend", 1) { ThreatScreen(it, command, attack.id) }
        compose.onNodeWithText("Abwehren").performClick()
        compose.mainClock.advanceTimeBy(600)
        assertEquals(listOf("/api/wear/threat/${attack.id}/defend"), posts())
        compose.onNodeWithText("Jäger gestartet!").assertExists()
        picture("defend-2")
    }

    @Test fun shield() {
        screen("shield", 1) { PlanetScreen(it, command, 19623) }
        compose.onNodeWithText("Schild").performClick()
        compose.mainClock.advanceTimeBy(600)
        // It costs something, so it asks first.
        assertEquals(emptyList<String>(), posts())
        picture("shield-2")
        compose.onNodeWithText("Ja").performClick()
        compose.mainClock.advanceTimeBy(600)
        assertEquals(listOf("/api/wear/shield/19623"), posts())
    }

    @Test fun progress() = screen("progress", 1) { ProgressScreen(it, command) }

    @Test fun tasks() = screen("tasks") { TasksScreen(it, command) }

    @Test fun missions() = screen("missions") { MissionsScreen(it, command) }

    @Test fun officers() = screen("officers") { OfficersScreen(it) {} }

    @Test fun officer() = screen("officer") { OfficerScreen(it, command, "guard") }

    @Test fun messages() = screen("messages") { MessagesScreen(command) {} }

    @Test fun chat() = screen("chat") { ChatScreen(command, "Void_Raider") }

    @Test fun battles() {
        screen("battles", 1) { BattlesScreen(command) }
        compose.onNodeWithText("● Sieg").performClick()
        compose.mainClock.advanceTimeBy(600)
        scroll()
        picture("battles-2")
        assertTrue(compose.onAllNodesWithText("240 × Jäger").fetchSemanticsNodes().isNotEmpty())
    }

    @Test fun yards() {
        var opened = ""
        screen("yards", 1) { YardsScreen(it, command) { path -> opened = path } }
        compose.onNodeWithText("Drohnenfabrik 6").performClick()
        assertEquals("yard/7", opened)
    }

    @Test fun yard() = screen("yard") { YardScreen(it, command, 7) {} }

    @Test fun build() {
        var isBack = false
        screen("build", 1) { BuildScreen(it, command, 7, 3) { isBack = true } }
        // 736 free places, each takes two of them.
        compose.onNodeWithText("Max").performClick()
        compose.mainClock.advanceTimeBy(300)
        compose.onNodeWithText("368").assertExists()
        compose.onNodeWithText("10").performClick()
        compose.onNodeWithText("+").performClick()
        compose.mainClock.advanceTimeBy(300)
        compose.onNodeWithText("Jetzt bauen").performClick()
        compose.mainClock.advanceTimeBy(600)
        val request = requests.last { it.method == "POST" }
        assertEquals("/api/wear/yard/7/3", request.path)
        assertEquals(11, JSONObject(request.body.readUtf8()).getInt("quantity"))
        assertTrue(isBack)
    }

    @Test fun queue() {
        answers["GET /api/wear/yard/7"] = json(JSONObject(file("yard")).put("remaining", 900).put("text", "25 × Jäger").put("queue", 1).toString())
        screen("queue", 1) { BuildScreen(it, command, 7, 1) {} }
        compose.onNodeWithText("In die Warteschlange").performClick()
        compose.mainClock.advanceTimeBy(600)
        assertEquals(listOf("/api/wear/queue/7/1"), posts())
    }

    @Test fun research() {
        screen("research", 1) { TechnologyScreen(it, command) }
        compose.onNodeWithText("Schutzbunker 3").performClick()
        compose.mainClock.advanceTimeBy(600)
        assertEquals(emptyList<String>(), posts())
        compose.onNodeWithText("Ja").performClick()
        compose.mainClock.advanceTimeBy(600)
        assertEquals(listOf("/api/wear/technology/shelter"), posts())
    }

    @Test fun alliance() = screen("alliance") { AllianceScreen(it, command) }

    @Test fun claimAll() {
        screen("claim", 1) { TasksScreen(it, command) }
        compose.onNodeWithText("Alles abholen (4)").performClick()
        compose.mainClock.advanceTimeBy(600)
        assertEquals(listOf("login", "daily/52", "daily/53", "daily/54").map { "/api/wear/$it" }, posts())
    }

    @Test fun advices() = screen("advices") { AdvicesScreen(it) }

    @Test fun settings() = screen("settings") { SettingsScreen(command) }

    @Test fun loading() = show { LoadingScreen(command) }.also { picture("loading") }

    @Test fun connect() {
        game.store.token = null
        answers["POST /api/wear/code"] = json("""{"code":"K7M2QX","secret":"s","seconds":600}""")
        answers["POST /api/wear/token"] = json("""{"token":null}""")
        show { ConnectScreen(game) }
        picture("connect-1")
        compose.onNodeWithText("Uhr verbinden").performClick()
        compose.mainClock.advanceTimeBy(1500)
        picture("connect-2")
        compose.onNodeWithText("K7M 2QX").assertExists()

        answers["POST /api/wear/token"] = json("""{"token":"new"}""")
        compose.mainClock.advanceTimeBy(7000)
        assertEquals("new", game.store.token)
    }
}
