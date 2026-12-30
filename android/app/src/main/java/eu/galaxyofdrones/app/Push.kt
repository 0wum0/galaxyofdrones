package eu.galaxyofdrones.app

import android.content.Context
import android.os.Handler
import android.os.Looper
import org.json.JSONObject
import org.unifiedpush.android.connector.UnifiedPush

/**
 * The address of this device for the messages. The website encrypts them, so
 * nobody between it and the device can read them.
 */
object Push {
    private const val NAME = "push"
    private const val KEY = "key"
    private const val SUBSCRIPTION = "subscription"

    private val main = Handler(Looper.getMainLooper())
    private var waiting = mutableListOf<(JSONObject?) -> Unit>()

    private fun store(context: Context) = context.getSharedPreferences(NAME, Context.MODE_PRIVATE)

    fun subscription(context: Context): JSONObject? =
        store(context).getString(SUBSCRIPTION, null)?.let { JSONObject(it) }

    /**
     * Get an address which belongs to the key of the website.
     */
    fun subscribe(context: Context, key: String, callback: (JSONObject?) -> Unit) {
        val store = store(context)

        if (store.getString(KEY, null) == key) {
            subscription(context)?.let { return callback(it) }
        } else {
            unsubscribe(context)
        }

        store.edit().putString(KEY, key).apply()
        waiting += callback

        runCatching {
            // The app itself talks to the service of the system.
            UnifiedPush.saveDistributor(context, context.packageName)
            UnifiedPush.register(context, vapid = key)
        }.onFailure { failed(context) }
    }

    fun unsubscribe(context: Context) {
        runCatching { UnifiedPush.unregister(context) }
        store(context).edit().clear().apply()
    }

    fun changed(context: Context, address: String, publicKey: String, secret: String) {
        val subscription = JSONObject()
            .put("endpoint", address)
            .put("public_key", publicKey)
            .put("auth_token", secret)

        store(context).edit().putString(SUBSCRIPTION, subscription.toString()).apply()
        finish(subscription)
    }

    fun failed(context: Context) {
        store(context).edit().remove(SUBSCRIPTION).apply()
        finish(null)
    }

    private fun finish(subscription: JSONObject?) = main.post {
        val callbacks = waiting

        waiting = mutableListOf()
        callbacks.forEach { it(subscription) }
    }
}
