package eu.galaxyofdrones.wear

import android.content.Context
import androidx.wear.phone.interactions.notifications.BridgingConfig
import androidx.wear.phone.interactions.notifications.BridgingManager
import org.json.JSONArray
import org.json.JSONObject
import org.unifiedpush.android.connector.FailedReason
import org.unifiedpush.android.connector.PushService
import org.unifiedpush.android.connector.UnifiedPush
import org.unifiedpush.android.connector.data.PushEndpoint
import org.unifiedpush.android.connector.data.PushMessage

/**
 * The own address of the watch for the messages, so an attack arrives without
 * the phone. The server encrypts them, nobody between can read them.
 */
object Push {
    private val NEWS = listOf("battle", "message", "research", "build", "market", "daily", "event")

    /** Tell the server where the messages have to go, but only if something is new. */
    suspend fun sync(context: Context, game: Game, empire: Empire) {
        val store = game.store
        val key = empire.pushKey ?: return

        if (store.pushKey != key) {
            store.pushKey = key
            store.push = null
        }

        val address = store.push

        if (address == null) {
            runCatching {
                UnifiedPush.saveDistributor(context, context.packageName)
                UnifiedPush.register(context, vapid = key)
            }

            return
        }

        val types = (if (store.hasAttacks) listOf("attack") else emptyList()) + (if (store.hasNews) NEWS else emptyList())
        val body = JSONObject(address).put("types", JSONArray(types))

        if (store.sentPush != body.toString()) {
            runCatching { game.send("PUT", "push", body) }.onSuccess {
                store.sentPush = body.toString()
                bridge(context, false)
            }
        }
    }

    /** With an own address the watch would show the messages of the phone twice. */
    private fun bridge(context: Context, isEnabled: Boolean) {
        runCatching { BridgingManager.fromContext(context).setConfig(BridgingConfig.Builder(context, isEnabled).build()) }
    }

    fun stop(context: Context) {
        runCatching { UnifiedPush.unregister(context) }
        bridge(context, true)
    }
}

class GamePushService : PushService() {
    override fun onNewEndpoint(endpoint: PushEndpoint, instance: String) {
        val keys = endpoint.pubKeySet

        if (keys != null && !endpoint.temporary) {
            Game.get(this).store.push = JSONObject()
                .put("endpoint", endpoint.url)
                .put("public_key", keys.pubKey)
                .put("auth_token", keys.auth)
                .toString()
            RefreshWorker.now(this)
        }
    }

    // The watch still looks for news every quarter of an hour.
    override fun onRegistrationFailed(reason: FailedReason, instance: String) = Unit

    override fun onUnregistered(instance: String) {
        Game.get(this).store.push = null
    }

    override fun onMessage(message: PushMessage, instance: String) {
        if (message.decrypted) {
            runCatching { JSONObject(message.content.decodeToString()) }.getOrNull()?.let { Alerts.receive(this, it) }
        }
    }
}
