package eu.galaxyofdrones.wear

import android.Manifest
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.BitmapFactory
import android.os.Build
import androidx.annotation.DrawableRes
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import androidx.core.net.toUri
import androidx.work.ForegroundInfo
import org.json.JSONObject

/** Warns of attacks, with buttons which answer them at once. */
object Alerts {
    private const val ATTACK = "attack"
    private const val NEWS = "news"
    private const val WORK = 3
    private const val MAX = 3
    private const val COLOR = 0xFF3C84DB.toInt()
    private const val RED = 0xFFFF4D4D.toInt()

    fun createChannels(context: Context) {
        val manager = context.getSystemService(NotificationManager::class.java)

        manager.createNotificationChannels(listOf(
            NotificationChannel(ATTACK, context.getString(R.string.channel_attack), NotificationManager.IMPORTANCE_HIGH).apply {
                enableVibration(true)
                vibrationPattern = longArrayOf(0, 250, 120, 250, 120, 250, 300, 600)
            },
            NotificationChannel(NEWS, context.getString(R.string.channel_news), NotificationManager.IMPORTANCE_DEFAULT),
        ))
    }

    /** A message of the server. */
    fun receive(context: Context, data: JSONObject) {
        val store = Game.get(context).store
        val isAttack = data.optBoolean("is_urgent")

        if (if (isAttack) !store.hasAttacks else !store.hasNews) {
            return
        }

        // At first only the message, the buttons follow as soon as the watch knows the ships.
        show(context, data.optString("tag").ifEmpty { "galaxy" }, build(context, if (isAttack) ATTACK else NEWS,
            data.optString("title").ifEmpty { context.getString(R.string.app_name) }, data.optString("text"),
            if (isAttack) "alarm" else screen(data.optString("tag"))).build())

        RefreshWorker.now(context)
    }

    private fun screen(tag: String) = when (tag.substringAfterLast('-')) {
        "message" -> "messages"
        "battle" -> "battles"
        "build", "research" -> "progress"
        "daily" -> "tasks"
        else -> null
    }

    /** Show the buttons for all attacks which are new. */
    suspend fun check(context: Context, game: Game, empire: Empire) {
        val attacks = if (game.store.hasAttacks) empire.attacks.take(MAX) else emptyList()
        val ids = attacks.map { it.id.toString() }.toSet()
        val known = game.store.alerts

        (known - ids).forEach { NotificationManagerCompat.from(context).cancel(tag(ATTACK, it.toInt()), 1) }

        val shown = attacks.filter { it.id.toString() !in known }.filter { attack ->
            val defense = runCatching { Defense(game.send("GET", "threat/${attack.id}")) }.getOrNull() ?: return@filter false

            // The attack now has its own message with buttons.
            listOf("galaxy-attack", "season-attack").forEach { NotificationManagerCompat.from(context).cancel(it, 1) }
            show(context, tag(ATTACK, attack.id), attack(context, empire, attack, defense))
            true
        }.map { it.id.toString() }

        // Without the buttons it tries again next time.
        game.store.alerts = (known intersect ids) + shown

        // Right after the attack it is time to call the ships back.
        empire.attacks.forEach { RefreshWorker.after(context, it.id, empire.left(it.remaining)) }
        checkRescues(context, game, empire)
    }

    private fun checkRescues(context: Context, game: Game, empire: Empire) {
        val rescues = if (game.store.hasAttacks) empire.rescues.take(MAX) else emptyList()
        val ids = rescues.map { it.id.toString() }.toSet()
        val known = game.store.rescues

        (known - ids).forEach { NotificationManagerCompat.from(context).cancel(tag(OrderWorker.BACK, it.toInt()), 1) }
        rescues.filter { it.id.toString() !in known }.forEach { show(context, tag(OrderWorker.BACK, it.id), rescue(context, it)) }
        game.store.rescues = ids
    }

    private fun rescue(context: Context, rescue: Rescue) = build(
        context, NEWS, context.getString(R.string.back_title),
        context.getString(R.string.back_text, Format.number(rescue.ships), rescue.to) + " · " + Format.time(rescue.seconds), null,
    ).setLargeIcon(picture(context, R.drawable.menu_save)).addAction(
        NotificationCompat.Action.Builder(
            R.drawable.ic_save, context.getString(R.string.back), order(context, OrderWorker.BACK, rescue.id),
        ).build(),
    ).build()

    fun attack(context: Context, empire: Empire, attack: Fleet, defense: Defense): Notification {
        val lines = listOfNotNull(
            context.getString(R.string.attack_on, attack.to) + " · " +
                context.getString(R.string.attack_ships, Format.number(attack.quantity)),
            context.getString(R.string.arrives_at, Format.clock(context, empire.endsAt(attack.remaining))),
            defense.outlook?.let { context.getString(outlook(it)) },
        )
        val builder = build(context, ATTACK, context.getString(R.string.attack_from, attack.username), lines.joinToString("\n"), "threat/${attack.id}")
            .setColor(RED)
            .setWhen(empire.endsAt(attack.remaining))
            .setUsesChronometer(true)
            .setChronometerCountDown(true)
            .setTimeoutAfter(empire.left(attack.remaining) * 1000L + 1000)
        val target = defense.targets.firstOrNull()
        val defend = NotificationCompat.Action.Builder(
            R.drawable.ic_defend, context.getString(R.string.defend), order(context, OrderWorker.DEFEND, attack.id),
        ).build().takeIf { defense.canDefend }
        val save = target?.let {
            NotificationCompat.Action.Builder(
                R.drawable.ic_save, context.getString(R.string.save), order(context, OrderWorker.SAVE, attack.id, it.id),
            ).build()
        }

        // The better answer is the first one.
        (if (defense.outlook == "bad") listOf(save, defend) else listOf(defend, save)).filterNotNull().forEach { builder.addAction(it) }

        return builder.build().apply {
            // It rings until somebody touches the message.
            if (Game.get(context).store.isLoud) flags = flags or Notification.FLAG_INSISTENT
        }
    }

    fun outlook(value: String) = when (value) {
        "good" -> R.string.outlook_good
        "close" -> R.string.outlook_close
        else -> R.string.outlook_bad
    }

    fun sending(context: Context, order: String, fleet: Int) = show(
        context, tag(order, fleet),
        build(context, NEWS, context.getString(R.string.app_name), context.getString(R.string.working), screen(order, fleet))
            .setProgress(0, 0, true).setSilent(true).build(),
    )

    fun answer(context: Context, order: String, fleet: Int, text: String, isDone: Boolean) = show(
        context, tag(order, fleet),
        build(context, if (isDone) NEWS else ATTACK, context.getString(R.string.app_name), text, screen(order, fleet)).build(),
    )

    /** Only the old watches show this while they work. */
    fun working(context: Context): ForegroundInfo = ForegroundInfo(
        WORK, build(context, NEWS, context.getString(R.string.app_name), context.getString(R.string.working), null).setSilent(true).build(),
    )

    fun clear(context: Context) = NotificationManagerCompat.from(context).cancelAll()

    private fun tag(order: String, fleet: Int) = if (order == OrderWorker.BACK) "rescue-$fleet" else "threat-$fleet"

    private fun screen(order: String, fleet: Int) = if (order == OrderWorker.BACK) null else "threat/$fleet"

    private fun build(context: Context, channel: String, title: String, text: String, screen: String?) =
        NotificationCompat.Builder(context, channel)
            .setSmallIcon(R.drawable.ic_notification)
            .setColor(COLOR)
            .setContentTitle(title)
            .setContentText(text)
            .setStyle(NotificationCompat.BigTextStyle().bigText(text))
            .setLargeIcon(picture(context, if (channel == ATTACK) R.drawable.menu_alert else R.drawable.menu_radar))
            .setPriority(if (channel == ATTACK) NotificationCompat.PRIORITY_MAX else NotificationCompat.PRIORITY_DEFAULT)
            .setCategory(if (channel == ATTACK) NotificationCompat.CATEGORY_ALARM else NotificationCompat.CATEGORY_STATUS)
            .setAutoCancel(true)
            .setLocalOnly(true)
            .setContentIntent(open(context, screen))

    private fun picture(context: Context, @DrawableRes image: Int) = BitmapFactory.decodeResource(context.resources, image)

    fun open(context: Context, screen: String?): PendingIntent = PendingIntent.getActivity(
        context, 0,
        Intent(context, MainActivity::class.java)
            // The address makes the intents different from each other.
            .setData("galaxy://${screen ?: "home"}".toUri()),
        PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
    )

    private fun order(context: Context, order: String, fleet: Int, planet: Int = 0): PendingIntent = PendingIntent.getBroadcast(
        context, 0,
        Intent(context, ActionReceiver::class.java)
            .setData("galaxy://$order/$fleet".toUri())
            .putExtra(OrderWorker.ORDER, order)
            .putExtra(OrderWorker.FLEET, fleet)
            .putExtra(OrderWorker.PLANET, planet),
        PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
    )

    private fun show(context: Context, tag: String, notification: Notification) {
        if (Build.VERSION.SDK_INT >= 33 && ContextCompat.checkSelfPermission(
                context, Manifest.permission.POST_NOTIFICATIONS,
            ) != PackageManager.PERMISSION_GRANTED) {
            return
        }

        NotificationManagerCompat.from(context).notify(tag, 1, notification)
    }
}
