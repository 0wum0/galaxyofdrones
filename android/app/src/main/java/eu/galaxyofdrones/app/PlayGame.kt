package eu.galaxyofdrones.app

import android.content.Intent
import com.google.android.gms.games.PlayGames
import com.google.android.gms.games.PlayGamesSdk
import com.google.android.gms.tasks.Task
import org.json.JSONObject

/**
 * Shows the achievements and scores of the player in Google Play Games. The
 * server knows them, the app only passes them on.
 */
class PlayGame(private val activity: MainActivity) {
    private val isConfigured = activity.getString(R.string.game_services_project_id).toLongOrNull()?.let { it > 0 } == true

    init {
        if (isConfigured) {
            PlayGamesSdk.initialize(activity.applicationContext)
        }
    }

    fun state(answer: (Any?, String?) -> Unit) {
        if (!isConfigured) {
            answer(state(isConnected = false), null)

            return
        }

        PlayGames.getGamesSignInClient(activity).isAuthenticated.addOnCompleteListener {
            answer(state(it.isSuccessful && it.result.isAuthenticated), null)
        }
    }

    fun connect(answer: (Any?, String?) -> Unit) {
        check(isConfigured)
        PlayGames.getGamesSignInClient(activity).signIn().addOnCompleteListener {
            answer(state(it.isSuccessful && it.result.isAuthenticated), null)
        }
    }

    private fun state(isConnected: Boolean) =
        JSONObject().put("is_configured", isConfigured).put("is_connected", isConnected)

    /**
     * Google ignores what it already knows.
     */
    fun sync(data: JSONObject) {
        check(isConfigured)

        val achievements = PlayGames.getAchievementsClient(activity)
        val scores = PlayGames.getLeaderboardsClient(activity)

        data.getJSONArray("achievements").let { ids ->
            repeat(ids.length()) { achievements.unlock(ids.getString(it)) }
        }
        data.getJSONObject("scores").let { list ->
            list.keys().forEach { scores.submitScore(it, list.getLong(it)) }
        }
    }

    fun showAchievements(answer: (Any?, String?) -> Unit) {
        check(isConfigured)
        show(PlayGames.getAchievementsClient(activity).achievementsIntent, answer)
    }

    fun showScores(answer: (Any?, String?) -> Unit) {
        check(isConfigured)
        show(PlayGames.getLeaderboardsClient(activity).allLeaderboardsIntent, answer)
    }

    private fun show(task: Task<Intent>, answer: (Any?, String?) -> Unit) {
        task.addOnCompleteListener {
            if (it.isSuccessful) {
                activity.openResult(it.result)
                answer(null, null)
            } else {
                answer(null, "NotAllowedError")
            }
        }
    }
}
