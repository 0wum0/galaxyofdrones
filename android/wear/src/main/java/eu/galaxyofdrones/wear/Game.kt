package eu.galaxyofdrones.wear

import android.content.ComponentName
import android.content.Context
import android.os.Build
import androidx.wear.tiles.TileService
import androidx.wear.watchface.complications.datasource.ComplicationDataSourceUpdateRequester
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import org.json.JSONObject

/** The empire of the player, the same for the app, the tile, the watch face and the alarm. */
class Game(private val context: Context, base: String = BuildConfig.GAME_URL, private val io: CoroutineDispatcher = Dispatchers.IO) {
    val store = Store(context)
    val api = Api({ store.token }, base)

    private val mutex = Mutex()
    private val current = MutableStateFlow(read())
    private val connected = MutableStateFlow(store.token != null)

    val empire: StateFlow<Empire?> = current
    val isConnected: StateFlow<Boolean> = connected

    private fun read(): Empire? = store.state?.let { runCatching { Empire(JSONObject(it), store.loadedAt) }.getOrNull() }

    suspend fun refresh(): Empire = mutex.withLock {
        val json = send("GET", "state")
        val now = System.currentTimeMillis()
        val empire = Empire(json, now)

        store.state = json.toString()
        store.loadedAt = now
        current.value = empire
        updateSurfaces()
        Push.sync(context, this, empire)
        empire
    }

    /** Send an order and load what has changed. */
    suspend fun order(path: String, body: JSONObject? = null): JSONObject {
        val answer = send("POST", path, body)

        // The order worked, even if the connection is lost now.
        runCatching { refresh() }

        return answer
    }

    suspend fun send(method: String, path: String, body: JSONObject? = null): JSONObject = withContext(io) {
        try {
            api.call(method, path, body)
        } catch (e: ApiError) {
            if (e.status == 401) {
                forget()
            }

            throw e
        }
    }

    fun connect(token: String) {
        store.token = token
        connected.value = true
        RefreshWorker.schedule(context)
    }

    suspend fun disconnect() {
        // Without a connection the player can still do it in the settings of the game.
        runCatching { send("DELETE", "device") }
        forget()
    }

    private fun forget() {
        Push.stop(context)
        Alerts.clear(context)
        RefreshWorker.cancel(context)
        store.clear()
        current.value = null
        connected.value = false
        updateSurfaces()
    }

    private fun updateSurfaces() {
        // Not every watch has them.
        runCatching { TileService.getUpdater(context).requestUpdate(EmpireTile::class.java) }

        listOf(EnergyComplication::class.java, NextComplication::class.java).forEach {
            runCatching { ComplicationDataSourceUpdateRequester.create(context, ComponentName(context, it)).requestUpdateAll() }
        }
    }

    fun message(error: Throwable): String {
        val status = (error as? ApiError)?.status ?: -1

        return error.message?.takeIf { status == 422 } ?: context.getString(when (status) {
            0 -> R.string.error_offline
            402 -> R.string.error_solarion
            403 -> R.string.error_vacation
            else -> R.string.error_impossible
        })
    }

    companion object {
        /** The model, so the player recognizes the own watch. */
        val watchName: String get() = "${Build.MANUFACTURER} ${Build.MODEL}".take(60)

        fun get(context: Context) = (context.applicationContext as WearApp).game
    }
}
