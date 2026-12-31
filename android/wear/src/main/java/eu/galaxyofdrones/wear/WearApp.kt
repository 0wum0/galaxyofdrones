package eu.galaxyofdrones.wear

import android.app.Application

class WearApp : Application() {
    /** The tests put their own server in here. */
    var game: Game
        get() = instance ?: Game(this).also { instance = it }
        set(value) { instance = value }

    @Volatile
    private var instance: Game? = null

    override fun onCreate() {
        super.onCreate()
        Alerts.createChannels(this)
    }
}
