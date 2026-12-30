package eu.galaxyofdrones.app

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.net.Uri
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import org.json.JSONObject
import org.unifiedpush.android.connector.FailedReason
import org.unifiedpush.android.connector.PushService
import org.unifiedpush.android.connector.data.PushEndpoint
import org.unifiedpush.android.connector.data.PushMessage
import kotlin.concurrent.thread

/**
 * Shows the messages of the game, also if the app is closed.
 */
class GamePushService : PushService() {
    override fun onNewEndpoint(endpoint: PushEndpoint, instance: String) {
        val keys = endpoint.pubKeySet

        if (keys == null || endpoint.temporary) {
            Push.failed(this)
        } else {
            Push.changed(this, endpoint.url, keys.pubKey, keys.auth)
        }
    }

    override fun onRegistrationFailed(reason: FailedReason, instance: String) = Push.failed(this)

    override fun onUnregistered(instance: String) = Push.failed(this)

    override fun onMessage(message: PushMessage, instance: String) {
        // Only the website can encrypt a message for this device.
        if (!message.decrypted) {
            return
        }

        val data = runCatching { JSONObject(message.content.decodeToString()) }.getOrNull() ?: return

        // The picture is not always on the device.
        thread { show(applicationContext, data) }
    }

    companion object {
        private const val ATTACK = "attack"
        private const val NEWS = "news"
        private const val COLOR = 0xFF3C84DB.toInt()

        fun createChannels(context: Context) {
            if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) {
                return
            }

            val manager = context.getSystemService(NotificationManager::class.java)
            val channel = { id: String, name: Int, text: Int, importance: Int ->
                NotificationChannel(id, context.getString(name), importance).apply {
                    description = context.getString(text)
                    enableLights(true)
                    lightColor = COLOR
                    enableVibration(true)
                }
            }

            manager.createNotificationChannels(listOf(
                channel(
                    ATTACK, R.string.channel_attack, R.string.channel_attack_text,
                    NotificationManager.IMPORTANCE_HIGH,
                ).apply { vibrationPattern = longArrayOf(0, 200, 100, 200, 100, 400) },
                channel(
                    NEWS, R.string.channel_news, R.string.channel_news_text,
                    NotificationManager.IMPORTANCE_DEFAULT,
                ),
            ))
        }

        fun show(context: Context, data: JSONObject) {
            if (Build.VERSION.SDK_INT >= 33 && ContextCompat.checkSelfPermission(
                    context, Manifest.permission.POST_NOTIFICATIONS,
                ) != PackageManager.PERMISSION_GRANTED) {
                return
            }

            createChannels(context)

            val isUrgent = data.optBoolean("is_urgent")
            val text = data.optString("text")
            val picture = picture(context, data.optString("image"))
            val open = PendingIntent.getActivity(
                context, 0,
                Intent(context, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
                PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
            )
            val notification = NotificationCompat.Builder(context, if (isUrgent) ATTACK else NEWS)
                .setSmallIcon(R.drawable.ic_notification)
                .setColor(COLOR)
                .setContentTitle(data.optString("title").ifEmpty { context.getString(R.string.app_name) })
                .setContentText(text)
                .setStyle(NotificationCompat.BigTextStyle().bigText(text))
                .setLargeIcon(picture)
                .setPriority(if (isUrgent) NotificationCompat.PRIORITY_MAX else NotificationCompat.PRIORITY_DEFAULT)
                .setCategory(if (isUrgent) NotificationCompat.CATEGORY_ALARM else NotificationCompat.CATEGORY_STATUS)
                .setAutoCancel(true)
                .setContentIntent(open)
                .build()

            // A newer message of the same kind replaces the old one.
            NotificationManagerCompat.from(context)
                .notify(data.optString("tag").ifEmpty { "galaxy" }, 1, notification)
        }

        private fun picture(context: Context, address: String): Bitmap? = runCatching {
            SiteFiles.get(context).open(Uri.parse(address).path.orEmpty().trimStart('/'))?.use {
                BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = 2 })
            }
        }.getOrNull()
    }
}
