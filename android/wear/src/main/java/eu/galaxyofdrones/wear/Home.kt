package eu.galaxyofdrones.wear

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.DrawScope
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.wear.compose.material3.MaterialTheme
import androidx.wear.compose.material3.Text
import kotlin.math.PI
import kotlin.math.cos
import kotlin.math.sin
import kotlin.random.Random

private class Star(val x: Float, val y: Float, val size: Float, val speed: Float, val phase: Float)

/** Twinkling stars and a few drones on their way around the planet. */
@Composable
private fun Space(seconds: () -> Float, share: Float, isAlarm: Boolean) {
    val stars = remember {
        val random = Random(7)

        List(46) { Star(random.nextFloat(), random.nextFloat(), 0.5f + random.nextFloat() * 1.3f, 0.6f + random.nextFloat() * 1.8f, random.nextFloat() * 6f) }
    }

    Canvas(Modifier.fillMaxSize()) {
        val time = seconds()

        stars.forEach {
            drawCircle(
                Color.White.copy(alpha = 0.35f + 0.3f * sin(time * it.speed + it.phase)), it.size.dp.toPx() / 2,
                Offset(it.x * size.width, it.y * size.height),
            )
        }

        ring(share, if (isAlarm) Red.copy(alpha = 0.65f + 0.35f * sin(time * 5f)) else Blue)
    }
}

private fun DrawScope.ring(share: Float, color: Color) {
    val width = 5.dp.toPx()
    val inset = width / 2 + 1.dp.toPx()
    val area = Size(size.width - 2 * inset, size.height - 2 * inset)

    // The top belongs to the clock.
    drawArc(Color(0xFF1D2B42), -50f, 280f, false, Offset(inset, inset), area, style = Stroke(width, cap = StrokeCap.Round))
    drawArc(color, 230f, -280f * share.coerceIn(0.01f, 1f), false, Offset(inset, inset), area, style = Stroke(width, cap = StrokeCap.Round))
}

@Composable
private fun Orbit(seconds: () -> Float, isFront: Boolean) = Canvas(Modifier.fillMaxSize()) {
    val center = Offset(size.width / 2, size.height * 0.40f)

    repeat(3) { i ->
        val angle = seconds() * (0.55f - i * 0.13f) + i * 2.2f
        val radius = size.width * (0.27f + i * 0.045f)
        val depth = sin(angle)

        if ((depth > 0) == isFront) {
            repeat(9) { tail ->
                val past = angle - tail * 0.045f

                drawCircle(
                    (if (i == 1) Gold else LightBlue).copy(alpha = (1f - tail / 9f) * 0.8f), (2.1f - tail * 0.18f).dp.toPx(),
                    center + Offset(cos(past) * radius, sin(past) * radius * 0.3f - cos(past) * radius * 0.22f),
                )
            }
        }
    }
}

@Composable
fun HomeScreen(empire: Empire, command: Command, open: (String) -> Unit) = ListScreen(background = null, isFull = true) { spec ->
    item { Hero(empire, command, open) }

    if (command.failure != null) {
        note(spec, Gold) { command.failure.orEmpty() + "\n" + stringResource(R.string.offline) }
    }

    empire.rescues.forEach { rescue ->
        item(key = "rescue-${rescue.id}") {
            val done = stringResource(R.string.back_done)

            Line(
                spec, stringResource(R.string.back),
                stringResource(R.string.back_text, Format.number(rescue.ships), rescue.to) + " · " + Format.time(rescue.seconds),
                R.drawable.menu_save, true, Color(0xFF17406F), LightBlue,
            ) { command.order("rescue/${rescue.id}", done) }
        }
    }

    val lines = listOf(
        Entry("radar", R.string.radar, R.drawable.menu_radar, empire.fleets.size + empire.threats.size, empire.threats.isNotEmpty()),
        Entry("progress", R.string.progress, R.drawable.menu_progress, empire.progress.size),
        Entry("tasks", R.string.tasks, R.drawable.menu_tasks, empire.claimable, true),
        Entry("yards", R.string.yards, R.drawable.menu_yard, 0),
        Entry("research", R.string.research, R.drawable.menu_research, 0),
        Entry("planets", R.string.planets, R.drawable.menu_planets, empire.planets.size),
        Entry("missions", R.string.missions, R.drawable.menu_missions, empire.missions.count { it.canFinish }, true),
        Entry("battles", R.string.battles, R.drawable.menu_battle, empire.player.battles, true),
        Entry("messages", R.string.messages, R.drawable.menu_messages, empire.player.unread, true),
        Entry("alliance", R.string.alliance, R.drawable.menu_alliance, empire.alliance?.unread ?: 0, true),
        Entry("officers", R.string.officers, R.drawable.menu_officers, empire.officers.count { it.isActive }),
        Entry("advices", R.string.advices, R.drawable.menu_advices, 0),
        Entry("settings", R.string.settings, R.drawable.menu_settings, 0),
    )

    lines.filter {
        when (it.screen) {
            "officers" -> empire.officers.isNotEmpty()
            "alliance" -> empire.alliance != null
            else -> true
        }
    }.forEach { entry ->
        item(key = entry.screen) {
            Line(spec, stringResource(entry.title), image = entry.image, isRound = true, end = {
                if (entry.count > 0) {
                    Text(
                        entry.count.toString(),
                        Modifier.background(if (entry.isHot) Red else Blue, CircleShape).padding(horizontal = 9.dp, vertical = 3.dp),
                        style = MaterialTheme.typography.labelSmall,
                    )
                }
            }) { open(entry.screen) }
        }
    }
}

private class Entry(val screen: String, val title: Int, val image: Int, val count: Int, val isHot: Boolean = false)

@Composable
private fun Hero(empire: Empire, command: Command, open: (String) -> Unit) {
    val now = rememberNow()
    val seconds = rememberSeconds()
    val time = { seconds.floatValue }
    var index by rememberSaveable { mutableIntStateOf(empire.planets.indexOfFirst { it.isCurrent }.coerceAtLeast(0)) }
    val planet = empire.planets.getOrNull(index % empire.planets.size.coerceAtLeast(1))
    val attack = empire.attacks.firstOrNull()
    val rescue = empire.rescues.firstOrNull()
    val height = screenHeight()

    Box(Modifier.fillMaxWidth().height(height), contentAlignment = Alignment.TopCenter) {
        Space(time, empire.player.share, attack != null)
        Orbit(time, false)

        if (planet != null) {
            Box(Modifier.padding(top = height * 0.17f).size(height * 0.46f).clip(CircleShape).clickable {
                // The next planet, like turning a globe.
                if (empire.planets.size > 1) index = (index + 1) % empire.planets.size else open("planet/${planet.id}")
            }) { Globe(planet.image, time, Modifier.fillMaxSize()) }
        }

        Orbit(time, true)

        Column(
            Modifier.padding(top = height * 0.615f).fillMaxWidth(),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(1.dp),
        ) {
            if (attack != null) {
                Row(
                    Modifier.clip(CircleShape).background(Red).clickable { open("threat/${attack.id}") }.padding(horizontal = 14.dp, vertical = 8.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Image(painterResource(R.drawable.ic_defend), null, Modifier.padding(end = 6.dp).size(18.dp))
                    Text(Format.time(empire.left(attack.remaining, now)), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                }
            } else if (rescue != null) {
                val done = stringResource(R.string.back_done)

                Row(
                    Modifier.clip(CircleShape).background(Blue).clickable { command.order("rescue/${rescue.id}", done) }
                        .padding(horizontal = 12.dp, vertical = 6.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Image(painterResource(R.drawable.ic_save), null, Modifier.padding(end = 5.dp).size(15.dp))
                    Text(stringResource(R.string.back), maxLines = 1, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.labelSmall)
                }
            } else {
                Text(
                    planet?.name ?: empire.player.name, Modifier.fillMaxWidth(0.6f), color = Muted, maxLines = 1, overflow = TextOverflow.Ellipsis,
                    textAlign = androidx.compose.ui.text.style.TextAlign.Center, style = MaterialTheme.typography.labelSmall,
                )
            }

            Row(verticalAlignment = Alignment.CenterVertically) {
                Image(painterResource(R.drawable.ic_energy), null, Modifier.size(17.dp), colorFilter = androidx.compose.ui.graphics.ColorFilter.tint(Gold))
                Text(Format.number(empire.energy(now)), fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleLarge)
            }

            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(3.dp)) {
                Text(stringResource(R.string.level, empire.player.level), color = LightBlue, style = MaterialTheme.typography.labelSmall)
                Image(painterResource(R.drawable.solarion), null, Modifier.size(17.dp))
                Text(empire.player.solarion.toString(), color = Gold, style = MaterialTheme.typography.labelSmall)
            }
        }
    }
}

/** The sweep of the radar and all fleets around the own planets: the nearer, the sooner they arrive. */
@Composable
private fun Radar(empire: Empire, planet: PlanetRow?) {
    val seconds = rememberSeconds()
    val now = rememberNow()
    val height = screenHeight()

    Box(Modifier.fillMaxWidth().height(height), contentAlignment = Alignment.Center) {
        Canvas(Modifier.fillMaxSize()) {
            val center = Offset(size.width / 2, size.height / 2)
            val full = size.minDimension / 2 * 0.97f
            val sweep = (seconds.floatValue * 80f) % 360f

            repeat(4) { drawCircle(Green.copy(alpha = 0.28f), full * (it + 1) / 4, center, style = Stroke(1.dp.toPx())) }
            drawLine(Green.copy(alpha = 0.18f), center - Offset(full, 0f), center + Offset(full, 0f), 1.dp.toPx())
            drawLine(Green.copy(alpha = 0.18f), center - Offset(0f, full), center + Offset(0f, full), 1.dp.toPx())

            repeat(36) {
                drawArc(
                    Green.copy(alpha = 0.34f * (1f - it / 36f)), sweep - (it + 1) * 2.4f, 2.5f, true,
                    center - Offset(full, full), Size(2 * full, 2 * full),
                )
            }

            fun blip(fleet: Fleet, color: Color) {
                val left = empire.left(fleet.remaining, now)
                val share = (left / fleet.duration.toFloat()).coerceIn(0f, 1f)
                // Every fleet keeps its direction.
                val degrees = (fleet.id * 137.5f) % 360f
                val angle = degrees * PI.toFloat() / 180f
                val position = center + Offset(cos(angle), sin(angle)) * (full * (0.24f + 0.68f * share))
                val age = ((sweep - degrees + 720f) % 360f) / 360f
                val light = 1f - age * 0.55f

                drawCircle(color.copy(alpha = 0.35f * light), (5f + 7f * (1f - age)).dp.toPx(), position)
                drawCircle(color.copy(alpha = light), 4.dp.toPx(), position)
            }

            empire.friends.forEach { blip(it, Gold) }
            empire.fleets.forEach { blip(it, LightBlue) }
            empire.threats.forEach { blip(it, Red) }
        }

        planet?.let { Globe(it.image, { seconds.floatValue }, Modifier.size(height * 0.24f)) }

        val next = empire.attacks.firstOrNull()

        Text(
            next?.let { Format.time(empire.left(it.remaining, now)) } ?: stringResource(R.string.radar_quiet),
            Modifier.align(Alignment.BottomCenter).padding(bottom = height * 0.13f)
                .background(Color(0xCC000000), CircleShape).padding(horizontal = 10.dp, vertical = 2.dp),
            color = if (next == null) Green else Red, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleSmall,
        )
    }
}

@Composable
fun RadarScreen(empire: Empire, open: (String) -> Unit) = ListScreen(background = null, isFull = true) { spec ->
    item { Radar(empire, empire.planets.firstOrNull { it.isCurrent } ?: empire.planets.firstOrNull()) }

    listOf(
        Triple(R.string.attacks, empire.threats, Color(0xFF4A1420)),
        Triple(R.string.fleets_own, empire.fleets, Panel),
        Triple(R.string.fleets_friends, empire.friends, Panel),
    ).forEach { (title, fleets, color) ->
        if (fleets.isNotEmpty()) {
            header(spec) { stringResource(title) }

            items(fleets.size) {
                val fleet = fleets[it]
                val now = rememberNow()

                Line(
                    spec, "${fleet.title} · ${Format.time(empire.left(fleet.remaining, now))}",
                    "${fleet.username}: ${Format.number(fleet.quantity)} → ${fleet.to}",
                    fleet.image.takeIf { id -> id > 0 }?.let(Picture::unit) ?: R.drawable.menu_radar, color = color,
                ) { if (fleet.isMine) open("threat/${fleet.id}") }
            }
        }
    }
}
