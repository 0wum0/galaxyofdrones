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
import androidx.wear.protolayout.LayoutElementBuilders.Row
import androidx.wear.protolayout.LayoutElementBuilders.Spacer
import androidx.wear.protolayout.LayoutElementBuilders.Text
import androidx.wear.protolayout.ModifiersBuilders
import androidx.wear.protolayout.ResourceBuilders
import androidx.wear.protolayout.TimelineBuilders
import androidx.wear.tiles.RequestBuilders
import androidx.wear.tiles.TileBuilders
import androidx.wear.tiles.TileService
import androidx.wear.watchface.complications.data.ComplicationData
import androidx.wear.watchface.complications.data.ComplicationText
import androidx.wear.watchface.complications.data.ComplicationType
import androidx.wear.watchface.complications.data.CountDownTimeReference
import androidx.wear.watchface.complications.data.LongTextComplicationData
import androidx.wear.watchface.complications.data.MonochromaticImage
import androidx.wear.watchface.complications.data.PlainComplicationText
import androidx.wear.watchface.complications.data.RangedValueComplicationData
import androidx.wear.watchface.complications.data.ShortTextComplicationData
import androidx.wear.watchface.complications.data.TimeDifferenceComplicationText
import androidx.wear.watchface.complications.data.TimeDifferenceStyle
import androidx.wear.watchface.complications.datasource.ComplicationRequest
import androidx.wear.watchface.complications.datasource.SuspendingComplicationDataSourceService
import com.google.common.util.concurrent.ListenableFuture
import java.time.Instant

private fun <T> ready(value: T): ListenableFuture<T> = CallbackToFutureAdapter.getFuture { it.set(value); "tile" }

/** What all tiles of the game have in common. */
abstract class GalaxyTile : TileService() {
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

    abstract fun layout(empire: Empire?): LayoutElement

    protected fun screen(screen: String, column: Column) = Box.Builder()
        .setWidth(expand())
        .setHeight(expand())
        .setModifiers(click(screen).build())
        .addContent(column)
        .build()

    /** The same for each tile as long as the watch is not connected. */
    protected fun stranger() = screen("home", Column.Builder()
        .addContent(image("planet-2", 62f)).addContent(gap(3f))
        .addContent(text(getString(R.string.connect_title), 16f, 0xFFFFFFFF.toInt())).build())

    /** A picture, a title and a second line, the whole line opens a screen. */
    protected fun line(picture: String, title: String, text: String, color: Int, screen: String, background: Int = 0xFF111C2E.toInt()) = Box.Builder()
        .setWidth(dp(166f))
        .setHeight(dp(42f))
        .setHorizontalAlignment(LayoutElementBuilders.HORIZONTAL_ALIGN_START)
        .setModifiers(click(screen).setBackground(
            ModifiersBuilders.Background.Builder().setColor(argb(background)).setCorner(
                ModifiersBuilders.Corner.Builder().setRadius(dp(21f)).build(),
            ).build(),
        ).setPadding(ModifiersBuilders.Padding.Builder().setStart(dp(9f)).setEnd(dp(6f)).build()).build())
        .addContent(Row.Builder()
            .setVerticalAlignment(LayoutElementBuilders.VERTICAL_ALIGN_CENTER)
            .addContent(image(picture, 30f))
            .addContent(Column.Builder()
                .setWidth(dp(120f))
                .setHorizontalAlignment(LayoutElementBuilders.HORIZONTAL_ALIGN_START)
                .addContent(text(title, 13f, 0xFFFFFFFF.toInt(), true, 7f))
                .addContent(text(text, 12f, color, false, 7f))
                .build())
            .build())
        .build()

    protected fun gap(height: Float) = Spacer.Builder().setHeight(dp(height)).build()

    protected fun image(id: String, size: Float) = Image.Builder().setResourceId(id).setWidth(dp(size)).setHeight(dp(size)).build()

    protected fun text(value: String, size: Float, color: Int, isBold: Boolean = false, side: Float = 18f) = Text.Builder()
        .setText(value)
        .setMaxLines(1)
        .setOverflow(LayoutElementBuilders.TEXT_OVERFLOW_ELLIPSIZE)
        .setModifiers(ModifiersBuilders.Modifiers.Builder().setPadding(
            ModifiersBuilders.Padding.Builder().setStart(dp(side)).setEnd(dp(side)).build(),
        ).build())
        .setFontStyle(FontStyle.Builder().setSize(sp(size)).setColor(argb(color)).setWeight(
            if (isBold) LayoutElementBuilders.FONT_WEIGHT_BOLD else LayoutElementBuilders.FONT_WEIGHT_NORMAL,
        ).build())
        .build()

    protected fun pill(value: String, color: Int, screen: String) = Box.Builder()
        .setHeight(dp(34f))
        .setModifiers(click(screen).setBackground(
            ModifiersBuilders.Background.Builder().setColor(argb(color)).setCorner(
                ModifiersBuilders.Corner.Builder().setRadius(dp(17f)).build(),
            ).build(),
        ).build())
        .addContent(text(value, 14f, 0xFFFFFFFF.toInt(), true))
        .build()

    protected fun click(screen: String) = ModifiersBuilders.Modifiers.Builder().setClickable(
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
        private const val VERSION = "2"
        private val IMAGES = (1..7).associate { "planet-$it" to Picture.planet(it) } +
            (1..7).associate { "resource-$it" to Picture.resource(it) } +
            (1..10).associate { "building-$it" to Picture.building(it) } +
            (1..19).associate { "unit-$it" to Picture.unit(it) } +
            ("alert" to R.drawable.menu_alert) + ("radar" to R.drawable.menu_radar) + ("tasks" to R.drawable.menu_tasks) +
            ("research" to R.drawable.menu_research)
    }
}

/** The empire at one swipe from the watch face. */
class EmpireTile : GalaxyTile() {
    override fun layout(empire: Empire?): LayoutElement {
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
}

/** All fleets on their way, the attacks are the first ones. */
class FleetTile : GalaxyTile() {
    override fun layout(empire: Empire?): LayoutElement {
        empire ?: return stranger()

        val fleets = (empire.attacks.map { it to true } + empire.fleets.filter { empire.left(it.remaining) > 0 }.sortedBy { it.remaining }.map { it to false })
        val column = Column.Builder().addContent(text(getString(R.string.radar), 14f, 0xFF9CC7FF.toInt(), true)).addContent(gap(4f))

        if (fleets.isEmpty()) {
            column.addContent(image("radar", 70f)).addContent(gap(5f)).addContent(text(getString(R.string.radar_quiet), 15f, 0xFF4DD08A.toInt(), true))
        }

        fleets.take(LINES).forEach { (fleet, isAttack) ->
            column.addContent(line(
                if (fleet.image in 1..19) "unit-${fleet.image}" else if (isAttack) "alert" else "radar",
                "${Format.clock(this, empire.endsAt(fleet.remaining))} · ${fleet.title}",
                if (isAttack) "${fleet.username} → ${fleet.to}" else "→ ${fleet.to}",
                if (isAttack) 0xFFFFC2C2.toInt() else 0xFFA9B8CC.toInt(),
                if (isAttack) "threat/${fleet.id}" else "radar",
                if (isAttack) 0xFF6B1622.toInt() else 0xFF111C2E.toInt(),
            )).addContent(gap(4f))
        }

        if (fleets.size > LINES) {
            column.addContent(text("+ ${fleets.size - LINES}", 13f, 0xFFA9B8CC.toInt()))
        }

        return screen("radar", column.build())
    }
}

/** What is being built, and the rewards of the day. */
class WorkTile : GalaxyTile() {
    override fun layout(empire: Empire?): LayoutElement {
        empire ?: return stranger()

        val works = empire.progress.filter { it.remaining == null || empire.left(it.remaining) > 0 }
        val column = Column.Builder().addContent(text(getString(R.string.progress), 14f, 0xFF9CC7FF.toInt(), true)).addContent(gap(4f))

        if (empire.claimable > 0) {
            column.addContent(line(
                "tasks", getString(R.string.claim), "${getString(R.string.tasks)}: ${empire.claimable}", 0xFFC9F5DC.toInt(), "tasks", 0xFF14613A.toInt(),
            )).addContent(gap(4f))
        }

        works.take(if (empire.claimable > 0) LINES - 1 else LINES).forEach { work ->
            column.addContent(line(
                if (work.picture in KINDS && work.image > 0) "${work.picture}-${work.image}" else "research", work.title,
                work.remaining?.let { getString(R.string.ready_at, Format.clock(this, empire.endsAt(it))) } ?: getString(R.string.progress_waits),
                if (work.remaining == null) 0xFFFFC94D.toInt() else 0xFFA9B8CC.toInt(), "progress",
            )).addContent(gap(4f))
        }

        if (works.isEmpty()) {
            column.addContent(line(
                "building-3", getString(R.string.yards), getString(R.string.yard_free), 0xFF4DD08A.toInt(), "yards",
            )).addContent(gap(4f))
        }

        return screen("progress", column.build())
    }

    private companion object {
        val KINDS = setOf("building", "unit", "resource")
    }
}

private const val LINES = 3

/** A number of the empire for any watch face. */
abstract class Complication : SuspendingComplicationDataSourceService() {
    /** What the watch face shows. With a share it can also draw a bar. */
    protected class Value(
        val short: ComplicationText, val long: ComplicationText, val title: String, val icon: Int, val screen: String?,
        val share: Float? = null,
    )

    protected abstract fun value(empire: Empire): Value

    /** For the list in which the player chooses. */
    protected abstract val preview: Value

    protected fun plain(text: String) = PlainComplicationText.Builder(text).build()

    protected fun number(text: String, long: String, title: String, icon: Int, screen: String?, share: Float? = null) =
        Value(plain(text), plain(long), title, icon, screen, share)

    override fun getPreviewData(type: ComplicationType) = data(type, preview)

    override suspend fun onComplicationRequest(request: ComplicationRequest): ComplicationData? = data(
        request.complicationType,
        Game.get(this).empire.value?.let(::value) ?: number("–", getString(R.string.connect_title), "Galaxy of Drones", R.drawable.ic_notification, null, 0f),
    )

    private fun data(type: ComplicationType, value: Value): ComplicationData? {
        val image = MonochromaticImage.Builder(Icon.createWithResource(this, value.icon)).build()
        val action: PendingIntent = Alerts.open(this, value.screen)

        return when (type) {
            ComplicationType.SHORT_TEXT -> ShortTextComplicationData.Builder(value.short, value.long)
                .setMonochromaticImage(image).setTapAction(action).build()
            ComplicationType.LONG_TEXT -> LongTextComplicationData.Builder(value.long, value.long)
                .setTitle(plain(value.title)).setMonochromaticImage(image).setTapAction(action).build()
            ComplicationType.RANGED_VALUE -> value.share?.let {
                RangedValueComplicationData.Builder(it * 100, 0f, 100f, value.long)
                    .setText(value.short).setMonochromaticImage(image).setTapAction(action).build()
            }
            else -> null
        }
    }

    /** The watch face counts by itself. */
    protected fun countdown(empire: Empire, remaining: Int, pattern: String? = null) = TimeDifferenceComplicationText.Builder(
        // With a name there is also place for the minutes.
        if (pattern == null) TimeDifferenceStyle.SHORT_SINGLE_UNIT else TimeDifferenceStyle.SHORT_DUAL_UNIT,
        CountDownTimeReference(Instant.ofEpochMilli(empire.endsAt(remaining))),
    ).apply { pattern?.let(::setText) }.build()
}

/** The most important thing right now. */
class GalaxyComplication : Complication() {
    override val preview get() = number("✓", getString(R.string.radar_quiet), getString(R.string.complication_situation), R.drawable.ic_notification, null)

    override fun value(empire: Empire): Value {
        val title = getString(R.string.complication_situation)
        val attack = empire.attacks.firstOrNull()
        val fleet = empire.fleets.filter { empire.left(it.remaining) > 0 }.minByOrNull { it.remaining }
        val next = empire.next
        // The name is a part of the pattern, a ^ in it would be a place for the time.
        val name = { text: String -> text.replace("^", "^^") }

        return when {
            attack != null -> Value(
                countdown(empire, attack.remaining), countdown(empire, attack.remaining, "^1 · " + name(getString(R.string.attack_on, attack.to))),
                getString(R.string.attack_from, attack.username), R.drawable.ic_defend, "threat/${attack.id}",
            )
            empire.rescues.isNotEmpty() -> number("!", getString(R.string.back), title, R.drawable.ic_save, null)
            empire.claimable > 0 -> number(
                empire.claimable.toString(), "${getString(R.string.tasks)}: ${empire.claimable}", title, R.drawable.ic_reward, "tasks",
            )
            fleet != null -> Value(
                countdown(empire, fleet.remaining), countdown(empire, fleet.remaining, "^1 → " + name(fleet.to)), fleet.title, R.drawable.ic_fleet, "radar",
            )
            next != null -> Value(
                countdown(empire, next.remaining!!), countdown(empire, next.remaining, "^1 · " + name(next.title)), title, R.drawable.ic_time, "progress",
            )
            else -> number("✓", getString(R.string.radar_quiet), title, R.drawable.ic_notification, null)
        }
    }
}

class EnergyComplication : Complication() {
    override val preview get() = create(12_500)

    override fun value(empire: Empire) = create(empire.energy())

    private fun create(energy: Long) = number(
        Format.number(energy), "${Format.number(energy)} ${getString(R.string.energy)}", getString(R.string.energy), R.drawable.ic_energy, null,
    )
}

class SolarionComplication : Complication() {
    override val preview get() = create(48)

    override fun value(empire: Empire) = create(empire.player.solarion)

    private fun create(solarion: Int) = number(
        Format.number(solarion.toLong()), "${Format.number(solarion.toLong())} Solarion", "Solarion", R.drawable.ic_solarion, "tasks",
    )
}

/** The next attack or whatever is ready next. */
class NextComplication : Complication() {
    override val preview get() = number("12m", "12m", getString(R.string.complication_next), R.drawable.ic_time, null)

    override fun value(empire: Empire): Value {
        val attack = empire.attacks.firstOrNull()
        val next = empire.next

        return when {
            attack != null -> countdown(empire, attack.remaining).let {
                Value(it, it, getString(R.string.attack_from, attack.username), R.drawable.ic_defend, "threat/${attack.id}")
            }
            next != null -> countdown(empire, next.remaining!!).let { Value(it, it, next.title, R.drawable.ic_time, "progress") }
            else -> number("✓", getString(R.string.radar_quiet), getString(R.string.radar), R.drawable.ic_time, "radar")
        }
    }
}

/** How full the fullest storage is. */
class StorageComplication : Complication() {
    override val preview get() = create(0.64f, "")

    override fun value(empire: Empire) = empire.fullest.let { create(it?.fill ?: 0f, it?.name.orEmpty()) }

    private fun create(fill: Float, planet: String) = "${(fill * 100).toInt()} %".let {
        number(it.replace(" ", ""), "${getString(R.string.storage)} $planet $it".replace("  ", " "), getString(R.string.storage), R.drawable.ic_storage, "planets", fill)
    }
}

/** The level and the way to the next one. */
class LevelComplication : Complication() {
    override val preview get() = create(12, 0.7f)

    override fun value(empire: Empire) = create(empire.player.level, empire.player.share)

    private fun create(level: Int, share: Float) = number(
        level.toString(), getString(R.string.level, level) + " · ${(share * 100).toInt()} %", getString(R.string.complication_level), R.drawable.ic_level, null, share,
    )
}

/** The tasks of the day, full when all of them are done. */
class TaskComplication : Complication() {
    override val preview get() = create(2, 3)

    override fun value(empire: Empire) = create(empire.tasks.count { it.isClaimed || it.isClaimable }, empire.tasks.size)

    private fun create(done: Int, all: Int) = number(
        "$done/$all", "${getString(R.string.tasks)}: $done/$all", getString(R.string.tasks), R.drawable.ic_reward, "tasks",
        if (all > 0) done / all.toFloat() else 0f,
    )
}

/** How many fleets are on their way. */
class FleetComplication : Complication() {
    override val preview get() = create(3)

    override fun value(empire: Empire) = create(empire.fleets.count { empire.left(it.remaining) > 0 })

    private fun create(fleets: Int) = number(
        fleets.toString(), "${getString(R.string.fleets_own)}: $fleets", getString(R.string.fleets_own), R.drawable.ic_fleet, "radar",
    )
}

/** Everything which has to be told when the state is new. */
object Surfaces {
    val TILES = listOf(EmpireTile::class.java, FleetTile::class.java, WorkTile::class.java)
    val COMPLICATIONS = listOf(
        GalaxyComplication::class.java, EnergyComplication::class.java, SolarionComplication::class.java, NextComplication::class.java,
        StorageComplication::class.java, LevelComplication::class.java, TaskComplication::class.java, FleetComplication::class.java,
    )
}
