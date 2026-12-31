package eu.galaxyofdrones.wear

import android.content.Context
import android.text.format.DateFormat
import java.text.NumberFormat
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.TimeZone

object Format {
    /** 12345 becomes 12.3K, a watch has no room for more. */
    fun number(value: Long): String {
        val format = NumberFormat.getNumberInstance()

        format.maximumFractionDigits = 1
        format.roundingMode = java.math.RoundingMode.DOWN

        return when {
            value >= 1_000_000_000 -> "${format.format(value / 1e9)}G"
            value >= 1_000_000 -> "${format.format(value / 1e6)}M"
            value >= 10_000 -> "${format.format(value / 1e3)}K"
            else -> format.format(value)
        }
    }

    fun time(seconds: Int): String {
        val days = seconds / 86400
        val hours = seconds % 86400 / 3600
        val minutes = seconds % 3600 / 60

        return when {
            days > 0 -> "${days}d ${hours}h"
            hours > 0 -> String.format(Locale.ROOT, "%d:%02d:%02d", hours, minutes, seconds % 60)
            else -> String.format(Locale.ROOT, "%d:%02d", minutes, seconds % 60)
        }
    }

    /** The clock of the player, for texts which cannot count. */
    fun clock(context: Context, at: Long): String = DateFormat.getTimeFormat(context).format(Date(at))

    /** The server writes its times in UTC. */
    fun day(value: String): String = runCatching {
        val date = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.ROOT).apply { timeZone = TimeZone.getTimeZone("UTC") }.parse(value)!!

        java.text.DateFormat.getDateTimeInstance(java.text.DateFormat.SHORT, java.text.DateFormat.SHORT).format(date)
    }.getOrDefault(value)
}
