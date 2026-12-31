package eu.galaxyofdrones.wear

import android.app.PendingIntent
import android.content.ComponentName
import android.graphics.drawable.Icon
import androidx.concurrent.futures.CallbackToFutureAdapter
import androidx.wear.protolayout.ActionBuilders
import androidx.wear.protolayout.ColorBuilders.argb
import androidx.wear.protolayout.DimensionBuilders.dp
import androidx.wear.protolayout.DimensionBuilders.expand
import androidx.wear.protolayout.DimensionBuilders.sp
import androidx.wear.protolayout.LayoutElementBuilders
import androidx.wear.protolayout.LayoutElementBuilders.Box
import androidx.wear.protolayout.LayoutElementBuilders.Column
import androidx.wear.protolayout.LayoutElementBuilders.FontStyle
import androidx.wear.protolayout.LayoutElementBuilders.Image
import androidx.wear.protolayout.LayoutElementBuilders.LayoutElement
import androidx.wear.protolayout.LayoutElementBuilders.Spacer
import androidx.wear.protolayout.LayoutElementBuilders.Text
import androidx.wear.protolayout.ModifiersBuilders
import androidx.wear.protolayout.ResourceBuilders
import androidx.wear.protolayout.TimelineBuilders
import androidx.wear.tiles.RequestBuilders
import androidx.wear.tiles.TileBuilders
import androidx.wear.tiles.TileService
import androidx.wear.watchface.complications.data.ComplicationData
import androidx.wear.watchface.complications.data.ComplicationType
import androidx.wear.watchface.complications.data.CountDownTimeReference
import androidx.wear.watchface.complications.data.LongTextComplicationData
import androidx.wear.watchface.complications.data.MonochromaticImage
import androidx.wear.watchface.complications.data.PlainComplicationText
import androidx.wear.watchface.complications.data.ShortTextComplicationData
import androidx.wear.watchface.complications.data.TimeDifferenceComplicationText
import androidx.wear.watchface.complications.data.TimeDifferenceStyle
import androidx.wear.watchface.complications.datasource.ComplicationRequest
import androidx.wear.watchface.complications.datasource.SuspendingComplicationDataSourceService
import com.google.common.util.concurrent.ListenableFuture
import java.time.Instant

private fun <T> ready(value: T): ListenableFuture<T> = CallbackToFutureAdapter.getFuture { it.set(value); "tile" }

/** The empire at one swipe from the watch face. */
class EmpireTile : TileService() {
    override fun onTileRequest(request: RequestBuilders.TileRequest): ListenableFuture<TileBuilders.Tile> {
        val game = Game.get(this)

        // The picture is there at once, the new numbers follow.
        if (game.store.token != null && System.currentTimeMillis() - game.store.loadedAt > 5 * 60_000) {
            RefreshWorker.now(this)
        }

        return ready(TileBuilders.Tile.Builder()
            .setResourcesVersion(VERSION)
            .setFreshnessIntervalMillis(15 * 60_000)
            .setTileTimeline(TimelineBuilders.Timeline.fromLayoutElement(layout(game.empire.value)))
            .build())
    }

    @Deprecated("The older watches ask for the pictures like this.")
    override fun onTileResourcesRequest(request: RequestBuilders.ResourcesRequest): ListenableFuture<ResourceBuilders.Resources> {
        val resources = ResourceBuilders.Resources.Builder().setVersion(VERSION)

        IMAGES.forEach { (id, image) ->
            resources.addIdToImageMapping(id, ResourceBuilders.ImageResource.Builder().setAndroidResourceByResId(
                ResourceBuilders.AndroidImageResourceByResId.Builder().setResourceId(image).build(),
            ).build())
        }

        return ready(resources.build())
    }

    fun layout(empire: Empire?): LayoutElement {
        val attack = empire?.attacks?.firstOrNull()
        val next = empire?.next
        val planet = empire?.planets?.let { list -> list.firstOrNull { it.isCurrent } ?: list.firstOrNull() }
        val column = Column.Builder()
            .addContent(image(if (attack != null) "alert" else "planet-${planet?.image ?: 2}", 62f))
            .addContent(gap(3f))

        if (empire == null) {
            column.addContent(text(getString(R.string.connect_title), 16f, 0xFFFFFFFF.toInt()))
        } else {
            column.addContent(text("⚡ ${Format.number(empire.energy())}", 26f, 0xFFFFC94D.toInt(), true))
            column.addContent(text(getString(R.string.level, empire.player.level) + " · ${empire.player.solarion} Solarion", 13f, 0xFF9CC7FF.toInt()))
            column.addContent(gap(4f))

            // A clock never gets old, a countdown would.
            when {
                attack != null -> column.addContent(pill(
                    getString(R.string.arrives_at, Format.clock(this, empire.endsAt(attack.remaining))), 0xFFD93636.toInt(), "threat/${attack.id}",
                ))
                next != null -> {
                    column.addContent(text(next.title, 13f, 0xFFFFFFFF.toInt()))
                    column.addContent(text(getString(R.string.ready_at, Format.clock(this, empire.endsAt(next.remaining!!))), 13f, 0xFFA9B8CC.toInt()))
                }
                else -> column.addContent(text(getString(R.string.radar_quiet), 13f, 0xFF4DD08A.toInt()))
            }

            if (empire.claimable > 0 && attack == null) {
                column.addContent(gap(3f))
                column.addContent(pill(getString(R.string.claim), 0xFF14613A.toInt(), "tasks"))
            }
        }

        return Box.Builder()
            .setWidth(expand())
            .setHeight(expand())
            .setModifiers(click(if (attack != null) "threat/${attack.id}" else "home").build())
            .addContent(column.build())
            .build()
    }

    private fun gap(height: Float) = Spacer.Builder().setHeight(dp(height)).build()

    private fun image(id: String, size: Float) = Image.Builder().setResourceId(id).setWidth(dp(size)).setHeight(dp(size)).build()

    private fun text(value: String, size: Float, color: Int, isBold: Boolean = false) = Text.Builder()
        .setText(value)
        .setMaxLines(1)
        .setOverflow(LayoutElementBuilders.TEXT_OVERFLOW_ELLIPSIZE)
        .setModifiers(ModifiersBuilders.Modifiers.Builder().setPadding(
            ModifiersBuilders.Padding.Builder().setStart(dp(18f)).setEnd(dp(18f)).build(),
        ).build())
        .setFontStyle(FontStyle.Builder().setSize(sp(size)).setColor(argb(color)).setWeight(
            if (isBold) LayoutElementBuilders.FONT_WEIGHT_BOLD else LayoutElementBuilders.FONT_WEIGHT_NORMAL,
        ).build())
        .build()

    private fun pill(value: String, color: Int, screen: String) = Box.Builder()
        .setHeight(dp(34f))
        .setModifiers(click(screen).setBackground(
            ModifiersBuilders.Background.Builder().setColor(argb(color)).setCorner(
                ModifiersBuilders.Corner.Builder().setRadius(dp(17f)).build(),
            ).build(),
        ).build())
        .addContent(text(value, 14f, 0xFFFFFFFF.toInt(), true))
        .build()

    private fun click(screen: String) = ModifiersBuilders.Modifiers.Builder().setClickable(
        ModifiersBuilders.Clickable.Builder().setId(screen).setOnClick(
            ActionBuilders.LaunchAction.Builder().setAndroidActivity(
                ActionBuilders.AndroidActivity.Builder()
                    .setPackageName(packageName)
                    .setClassName(MainActivity::class.java.name)
                    .addKeyToExtraMapping(SCREEN, ActionBuilders.AndroidStringExtra.Builder().setValue(screen).build())
                    .build(),
            ).build(),
        ).build(),
    )

    companion object {
        /** A tile cannot send an address, so it sends a word. */
        const val SCREEN = "screen"
        private const val VERSION = "1"
        private val IMAGES = (1..7).associate { "planet-$it" to Picture.planet(it) } + ("alert" to R.drawable.menu_alert)
    }
}

abstract class GalaxyComplication : SuspendingComplicationDataSourceService() {
    protected fun image() = MonochromaticImage.Builder(Icon.createWithResource(this, R.drawable.ic_notification)).build()

    protected fun plain(text: String) = PlainComplicationText.Builder(text).build()

    protected fun data(
        type: ComplicationType, short: androidx.wear.watchface.complications.data.ComplicationText,
        long: androidx.wear.watchface.complications.data.ComplicationText, title: String, action: PendingIntent,
    ): ComplicationData? = when (type) {
        ComplicationType.SHORT_TEXT -> ShortTextComplicationData.Builder(short, long).setMonochromaticImage(image()).setTapAction(action).build()
        ComplicationType.LONG_TEXT -> LongTextComplicationData.Builder(long, long).setTitle(plain(title)).setMonochromaticImage(image()).setTapAction(action).build()
        else -> null
    }
}

class EnergyComplication : GalaxyComplication() {
    override fun getPreviewData(type: ComplicationType) = create(type, 12_500, 48)

    override suspend fun onComplicationRequest(request: ComplicationRequest): ComplicationData? {
        val empire = Game.get(this).empire.value ?: return data(
            request.complicationType, plain("–"), plain(getString(R.string.connect_title)), "Galaxy of Drones", Alerts.open(this, null),
        )

        return create(request.complicationType, empire.energy(), empire.player.solarion)
    }

    private fun create(type: ComplicationType, energy: Long, solarion: Int) = data(
        type, plain(Format.number(energy)), plain("${Format.number(energy)} ⚡ · $solarion Solarion"),
        getString(R.string.energy), Alerts.open(this, null),
    )
}

/** The next attack or whatever is ready next, the watch face counts by itself. */
class NextComplication : GalaxyComplication() {
    override fun getPreviewData(type: ComplicationType) = data(
        type, plain("12m"), plain("12m"), getString(R.string.complication_next), Alerts.open(this, null),
    )

    override suspend fun onComplicationRequest(request: ComplicationRequest): ComplicationData? {
        val empire = Game.get(this).empire.value
        val attack = empire?.attacks?.firstOrNull()
        val next = empire?.next

        if (empire == null || (attack == null && next == null)) {
            return data(
                request.complicationType, plain("✓"), plain(getString(R.string.radar_quiet)), getString(R.string.radar), Alerts.open(this, "radar"),
            )
        }

        val end = Instant.ofEpochMilli(empire.endsAt(attack?.remaining ?: next!!.remaining!!))
        val count = TimeDifferenceComplicationText.Builder(TimeDifferenceStyle.SHORT_SINGLE_UNIT, CountDownTimeReference(end))
            .apply { if (attack != null) setText("⚔ ^1") }.build()

        return data(
            request.complicationType, count, count, attack?.let { getString(R.string.attack_from, it.username) } ?: next!!.title,
            Alerts.open(this, attack?.let { "threat/${it.id}" } ?: "progress"),
        )
    }
}
