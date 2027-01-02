package eu.galaxyofdrones.wear

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.wear.compose.foundation.lazy.TransformingLazyColumnScope
import androidx.wear.compose.material3.MaterialTheme
import androidx.wear.compose.material3.Text
import androidx.wear.compose.material3.lazy.TransformationSpec
import androidx.wear.compose.material3.lazy.transformedHeight
import org.json.JSONObject

private val Won = Color(0xFF12402A)
private val Lost = Color(0xFF471722)

/** What only one screen needs is loaded by this screen, again whenever the key changes. */
private class Loaded<T>(val value: T?, val failure: String?, val at: Long) {
    fun left(remaining: Int, now: Long) = (remaining - ((now - at) / 1000).toInt()).coerceAtLeast(0)
}

@Composable
private fun <T> load(command: Command, path: String, key: Any?, read: (JSONObject) -> T): Loaded<T> {
    var loaded by remember { mutableStateOf(Loaded<T>(null, null, 0)) }

    LaunchedEffect(path, key) {
        loaded = try {
            Loaded(read(command.game.send("GET", path)), null, System.currentTimeMillis())
        } catch (e: ApiError) {
            Loaded(loaded.value, command.game.message(e), loaded.at)
        }
    }

    return loaded
}

/** Tells that it is loading or why it did not work. */
private fun TransformingLazyColumnScope.waiting(spec: TransformationSpec, loaded: Loaded<*>) {
    if (loaded.failure != null) {
        note(spec, Gold) { loaded.failure }
    } else if (loaded.value == null) {
        note(spec) { stringResource(R.string.loading) }
    }
}

@Composable
fun BattlesScreen(command: Command) {
    val loaded = load(command, "battle", Unit) { json -> json.list("battles") { Battle(it) } }
    var open by rememberSaveable { mutableIntStateOf(0) }

    // The reports are read now, the number on the start screen has to go.
    LaunchedEffect(loaded.value) {
        if (loaded.value?.any { it.isNew } == true) command.reload()
    }

    ListScreen(R.drawable.back_alert) { spec ->
        header(spec) { stringResource(R.string.battles) }
        waiting(spec, loaded)

        val battles = loaded.value ?: return@ListScreen

        if (battles.isEmpty()) {
            note(spec) { stringResource(R.string.battles_empty) }
        }

        battles.forEach { battle ->
            item(key = battle.id) {
                Line(
                    spec, (if (battle.isNew) "● " else "") + stringResource(if (battle.isWon) R.string.battle_won else R.string.battle_lost),
                    stringResource(if (battle.isAttack) R.string.battle_attack else R.string.battle_defense, battle.enemy) +
                        "\n${battle.place} · " + stringResource(R.string.ago, Format.time(battle.seconds)),
                    if (battle.isAttack) R.drawable.menu_battle else R.drawable.menu_shield, true, if (battle.isWon) Won else Lost,
                    if (battle.isWon) Green else Color(0xFFFFA3A3),
                ) { open = if (open == battle.id) 0 else battle.id }
            }

            if (open == battle.id) {
                note(spec, Color.White) { battle.text }
                losses(spec, R.string.battle_own, battle.own)
                losses(spec, R.string.battle_foes, battle.foes)

                if (battle.loot.isNotEmpty()) {
                    header(spec) { stringResource(R.string.battle_loot) }
                    items(battle.loot.size) {
                        val loot = battle.loot[it]

                        Line(spec, loot.name, Format.number(loot.quantity), Picture.resource(loot.image), textColor = Gold)
                    }
                }
            }
        }
    }
}

private fun TransformingLazyColumnScope.losses(spec: TransformationSpec, title: Int, ships: List<Loss>) {
    if (ships.isEmpty()) {
        return
    }

    header(spec) { stringResource(title) }
    items(ships.size) {
        val ship = ships[it]

        Line(
            spec, "${Format.number(ship.quantity)} × ${ship.name}",
            if (ship.losses > 0) "− ${Format.number(ship.losses)}" else stringResource(R.string.battle_safe),
            Picture.unit(ship.image), textColor = if (ship.losses > 0) Color(0xFFFF9A9A) else Green,
        )
    }
}

@Composable
fun YardsScreen(empire: Empire, command: Command, open: (String) -> Unit) {
    val loaded = load(command, "yard", empire) { json -> json.list("yards") { Yard(it) } }

    ListScreen { spec ->
        header(spec) { stringResource(R.string.yards) }
        waiting(spec, loaded)

        val yards = loaded.value ?: return@ListScreen

        if (yards.isEmpty()) {
            note(spec) { stringResource(R.string.yards_empty) }
        }

        items(yards.size) {
            val yard = yards[it]
            val now = rememberNow()

            Line(
                spec, "${yard.name} ${yard.level}",
                "${yard.planet}\n" + (yard.remaining?.let { time -> "${yard.text} · ${Format.time(loaded.left(time, now))}" } ?: stringResource(R.string.yard_free)),
                Picture.building(yard.image), textColor = if (yard.remaining == null) Green else LightBlue,
            ) { open("yard/${yard.id}") }
        }
    }
}

@Composable
fun YardScreen(empire: Empire, command: Command, id: Int, open: (String) -> Unit) {
    val loaded = load(command, "yard/$id", empire) { Yard(it) }

    ListScreen { spec ->
        val yard = loaded.value

        header(spec) { yard?.name ?: stringResource(R.string.yards) }
        waiting(spec, loaded)

        if (yard == null) {
            return@ListScreen
        }

        yard.remaining?.let { time ->
            note(spec, LightBlue) {
                "${yard.text} · ${Format.time(loaded.left(time, rememberNow()))}" +
                    if (yard.queue > 0) "\n" + stringResource(R.string.yard_queue, yard.queue) else ""
            }
        }
        note(spec) { "${yard.planet} · " + stringResource(R.string.yard_places, Format.number(yard.supply)) }

        items(yard.units.size) {
            val unit = yard.units[it]
            val most = unit.most(empire.energy(rememberNow()), yard.supply)

            Line(
                spec, unit.name, "${Format.number(unit.cost)} ⚡ · ${Format.time(unit.time)}", Picture.unit(unit.image),
                textColor = if (most > 0) Green else Muted, isEnabled = most > 0,
            ) { open("yard/$id/${unit.id}") }
        }
    }
}

/** How many drones? */
@Composable
fun BuildScreen(empire: Empire, command: Command, yardId: Int, unitId: Int, back: () -> Unit) {
    val done = stringResource(R.string.upgrade_done)
    val planned = stringResource(R.string.yard_planned)
    val loaded = load(command, "yard/$yardId", Unit) { Yard(it) }
    val yard = loaded.value
    val unit = yard?.units?.firstOrNull { it.id == unitId }
    val most = unit?.most(empire.energy(rememberNow()), yard.supply) ?: 0
    var wanted by rememberSaveable { mutableIntStateOf(1) }
    val quantity = wanted.coerceIn(1, most.coerceAtLeast(1))

    ListScreen { spec ->
        if (yard == null || unit == null) {
            waiting(spec, loaded)
            return@ListScreen
        }

        item {
            Column(Modifier.fillMaxWidth().transformedHeight(this, spec), horizontalAlignment = Alignment.CenterHorizontally) {
                Image(painterResource(Picture.unit(unit.image)), null, Modifier.size(40.dp))
                Text(unit.name, textAlign = TextAlign.Center, maxLines = 1, style = MaterialTheme.typography.labelMedium)
                Row(Modifier.padding(vertical = 2.dp), verticalAlignment = Alignment.CenterVertically) {
                    Key("−") { wanted = (quantity - 1).coerceAtLeast(1) }
                    Text(
                        Format.number(quantity.toLong()), Modifier.size(width = 84.dp, height = 38.dp), color = Color.White,
                        fontWeight = FontWeight.Black, fontSize = 28.sp, textAlign = TextAlign.Center,
                    )
                    Key("+") { wanted = (quantity + 1).coerceAtMost(most) }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    listOf(10, 100).filter { it < most }.forEach { Key(it.toString()) { wanted = it } }
                    Key("Max") { wanted = most }
                }
            }
        }
        item {
            val isBusy = yard.remaining != null
            val isPossible = most > 0 && !(isBusy && yard.isFull)

            Line(
                spec, stringResource(if (isBusy) R.string.yard_plan else R.string.yard_build),
                when {
                    isBusy && yard.isFull -> stringResource(R.string.yard_full)
                    else -> "${Format.number(unit.cost * quantity)} ⚡ · ${Format.time(unit.time * quantity)}"
                },
                R.drawable.menu_yard, true, Color(0xFF14613A), Color.White, isPossible,
            ) {
                command.order(
                    "${if (isBusy) "queue" else "yard"}/$yardId/$unitId", if (isBusy) planned else done, JSONObject().put("quantity", quantity), back,
                )
            }
        }
    }
}

@Composable
private fun Key(text: String, onClick: () -> Unit) = Box(
    Modifier.clip(CircleShape).background(Color(0xFF17406F)).clickable(onClick = onClick).padding(horizontal = 15.dp, vertical = 8.dp),
    contentAlignment = Alignment.Center,
) { Text(text, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.labelMedium) }

@Composable
fun TechnologyScreen(empire: Empire, command: Command) {
    val context = LocalContext.current
    val loaded = load(command, "technology", empire) { json -> json.list("technologies") { Technology(it) } }

    ListScreen { spec ->
        header(spec) { stringResource(R.string.research) }
        waiting(spec, loaded)

        val technologies = loaded.value ?: return@ListScreen

        if (technologies.isEmpty()) {
            note(spec) { stringResource(R.string.research_empty) }
        }

        items(technologies.size) {
            val technology = technologies[it]
            val canPay = empire.energy(rememberNow()) >= technology.cost

            Line(
                spec, "${technology.name} ${technology.level + 1}",
                "${technology.text}\n${Format.number(technology.cost)} ⚡ · ${Format.time(technology.time)}".trim(),
                R.drawable.menu_research, true, textColor = if (canPay) Green else Muted, isEnabled = canPay,
            ) {
                command.ask(
                    context.getString(R.string.research_ask, technology.name, Format.number(technology.cost)), R.drawable.menu_research,
                ) { command.order("technology/${technology.type}", context.getString(R.string.research_done)) }
            }
        }
    }
}

/** One message, the own ones are on the right. */
@Composable
fun Bubble(line: ChatLine, modifier: Modifier) = Box(
    modifier.padding(horizontal = 6.dp),
    contentAlignment = if (line.isEvent) Alignment.Center else if (line.isOwn) Alignment.CenterEnd else Alignment.CenterStart,
) {
    if (line.isEvent) {
        Text(line.text, color = Muted, textAlign = TextAlign.Center, style = MaterialTheme.typography.bodyExtraSmall)
    } else {
        Column(
            Modifier.fillMaxWidth(0.88f).background(if (line.isOwn) Color(0xFF17406F) else Panel, RoundedCornerShape(16.dp))
                .padding(horizontal = 12.dp, vertical = 7.dp),
        ) {
            line.username?.takeIf { !line.isOwn }?.let {
                Text(it, color = Gold, maxLines = 1, style = MaterialTheme.typography.labelSmall)
            }
            Text(line.text, style = MaterialTheme.typography.bodySmall)
        }
    }
}
