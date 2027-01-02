package eu.galaxyofdrones.wear

import android.content.Context
import androidx.core.content.edit

/** What the watch remembers. It never leaves the watch, see no_backup.xml. */
class Store(context: Context) {
    private val values = context.applicationContext.getSharedPreferences("galaxy", Context.MODE_PRIVATE)

    /** The key which the server gave to this watch. */
    var token: String?
        get() = values.getString("token", null)
        set(value) = values.edit { putString("token", value) }

    /** The last answer, so the tile and the first picture do not have to wait. */
    var state: String?
        get() = values.getString("state", null)
        set(value) = values.edit { putString("state", value) }

    var loadedAt: Long
        get() = values.getLong("loaded_at", 0)
        set(value) = values.edit { putLong("loaded_at", value) }

    var hasAttacks: Boolean
        get() = values.getBoolean("attacks", true)
        set(value) = values.edit { putBoolean("attacks", value) }

    var hasNews: Boolean
        get() = values.getBoolean("news", true)
        set(value) = values.edit { putBoolean("news", value) }

    /** An attack rings until somebody looks at it. */
    var isLoud: Boolean
        get() = values.getBoolean("loud", false)
        set(value) = values.edit { putBoolean("loud", value) }

    /** The attacks which are already shown. */
    var alerts: Set<String>
        get() = values.getStringSet("alerts", emptySet())!!.toSet()
        set(value) = values.edit { putStringSet("alerts", value) }

    /** The saved fleets which are already shown. */
    var rescues: Set<String>
        get() = values.getStringSet("rescues", emptySet())!!.toSet()
        set(value) = values.edit { putStringSet("rescues", value) }

    /** The address for the messages, as the server wants it. */
    var push: String?
        get() = values.getString("push", null)
        set(value) = values.edit { putString("push", value) }

    var pushKey: String?
        get() = values.getString("push_key", null)
        set(value) = values.edit { putString("push_key", value) }

    /** What the server knows about the address. */
    var sentPush: String?
        get() = values.getString("sent_push", null)
        set(value) = values.edit { putString("sent_push", value) }

    fun clear() = values.edit { clear() }
}
