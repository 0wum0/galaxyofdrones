package eu.galaxyofdrones.wear

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.OutOfQuotaPolicy
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import androidx.work.workDataOf
import org.json.JSONObject
import java.util.concurrent.TimeUnit

private val online = Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()

/** Loads the empire in the background and warns of attacks. */
class RefreshWorker(context: Context, parameters: WorkerParameters) : CoroutineWorker(context, parameters) {
    override suspend fun getForegroundInfo() = Alerts.working(applicationContext)

    override suspend fun doWork(): Result {
        val game = Game.get(applicationContext)

        if (game.store.token == null) {
            return Result.success()
        }

        return try {
            Alerts.check(applicationContext, game, game.refresh())
            Result.success()
        } catch (e: ApiError) {
            if (e.status == 0 && runAttemptCount < 3) Result.retry() else Result.success()
        }
    }

    companion object {
        private const val PERIODIC = "refresh"
        private const val NOW = "refresh-now"

        fun schedule(context: Context) {
            WorkManager.getInstance(context).enqueueUniquePeriodicWork(
                PERIODIC, ExistingPeriodicWorkPolicy.KEEP,
                PeriodicWorkRequestBuilder<RefreshWorker>(15, TimeUnit.MINUTES).setConstraints(online).build(),
            )
        }

        fun now(context: Context) {
            WorkManager.getInstance(context).enqueueUniqueWork(
                NOW, ExistingWorkPolicy.APPEND_OR_REPLACE,
                OneTimeWorkRequestBuilder<RefreshWorker>()
                    .setConstraints(online)
                    .setExpedited(OutOfQuotaPolicy.RUN_AS_NON_EXPEDITED_WORK_REQUEST)
                    .build(),
            )
        }

        /** Look again as soon as the attack is over. */
        fun after(context: Context, attack: Int, seconds: Int) {
            WorkManager.getInstance(context).enqueueUniqueWork(
                "refresh-$attack", ExistingWorkPolicy.KEEP,
                OneTimeWorkRequestBuilder<RefreshWorker>()
                    .setConstraints(online)
                    .setInitialDelay(seconds + 20L, TimeUnit.SECONDS)
                    .build(),
            )
        }

        fun cancel(context: Context) {
            runCatching { WorkManager.getInstance(context).cancelUniqueWork(PERIODIC) }
        }
    }
}

/** Sends the order of a button in a notification. */
class OrderWorker(context: Context, parameters: WorkerParameters) : CoroutineWorker(context, parameters) {
    override suspend fun getForegroundInfo() = Alerts.working(applicationContext)

    override suspend fun doWork(): Result {
        val game = Game.get(applicationContext)
        val fleet = inputData.getInt(FLEET, 0)
        val order = inputData.getString(ORDER) ?: return Result.failure()
        val body = inputData.getInt(PLANET, 0).takeIf { it > 0 }?.let { JSONObject().put("planet_id", it) }

        try {
            game.order(if (order == BACK) "rescue/$fleet" else "threat/$fleet/$order", body)
            Alerts.answer(applicationContext, order, fleet, applicationContext.getString(when (order) {
                DEFEND -> R.string.defend_done
                SAVE -> R.string.save_done
                BACK -> R.string.back_done
                else -> R.string.call_done
            }), true)
        } catch (e: ApiError) {
            // It is not sent again: nobody knows whether the first order arrived.
            Alerts.answer(applicationContext, order, fleet, game.message(e), false)
        }

        return Result.success()
    }

    companion object {
        const val DEFEND = "defend"
        const val SAVE = "save"
        const val BACK = "back"
        const val ORDER = "order"
        const val FLEET = "fleet"
        const val PLANET = "planet"

        fun start(context: Context, order: String, fleet: Int, planet: Int) {
            // A second tap on the same button does nothing.
            WorkManager.getInstance(context).enqueueUniqueWork(
                "$order-$fleet", ExistingWorkPolicy.KEEP,
                OneTimeWorkRequestBuilder<OrderWorker>()
                    .setInputData(workDataOf(ORDER to order, FLEET to fleet, PLANET to planet))
                    .setExpedited(OutOfQuotaPolicy.RUN_AS_NON_EXPEDITED_WORK_REQUEST)
                    .build(),
            )
        }
    }
}

class ActionReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        val order = intent.getStringExtra(OrderWorker.ORDER) ?: return
        val fleet = intent.getIntExtra(OrderWorker.FLEET, 0)

        Alerts.sending(context, order, fleet)
        OrderWorker.start(context, order, fleet, intent.getIntExtra(OrderWorker.PLANET, 0))
    }
}
