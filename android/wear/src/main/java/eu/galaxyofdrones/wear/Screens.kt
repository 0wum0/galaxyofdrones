package eu.galaxyofdrones.wear

import android.app.Activity
import android.app.RemoteInput
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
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
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.wear.compose.material3.CircularProgressIndicator
import androidx.wear.compose.material3.MaterialTheme
import androidx.wear.compose.material3.Text
import androidx.wear.compose.material3.lazy.transformedHeight
import androidx.wear.input.RemoteInputIntentHelper
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.delay
import org.json.JSONObject

private val Alarm = Color(0xFF4A1420)
private val Go = Color(0xFF14613A)

@Composable
fun LoadingScreen(command: Command) = Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
    Image(painterResource(R.drawable.back_space), null, Modifier.fillMaxSize(), contentScale = ContentScale.Crop)

    Column(Modifier.padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        val failure = command.failure

        if (failure == null) {
            CircularProgressIndicator()
        }

        Text(failure ?: stringResource(R.string.loading), Modifier.padding(vertical = 10.dp), textAlign = TextAlign.Center)

        if (failure != null) {
            androidx.wear.compose.material3.CompactButton(onClick = { command.reload() }) { Text(stringResource(R.string.retry)) }
        }
    }
}

/** The watch shows a code, the player types it in the game, and that is all. */
@Composable
fun ConnectScreen(game: Game) {
    var attempt by remember { mutableIntStateOf(0) }
    var code by remember { mutableStateOf<String?>(null) }
    var failure by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(attempt) {
        if (attempt == 0) {
            return@LaunchedEffect
        }

        code = null
        failure = null

        try {
            val answer = game.send("POST", "code", JSONObject().put("name", Game.watchName))
            val proof = JSONObject().put("code", answer.getString("code")).put("secret", answer.getString("secret"))

            code = answer.getString("code")

            while (true) {
                delay(3000)

                val token = try {
                    game.send("POST", "token", proof).text("token")
                } catch (e: ApiError) {
                    // The code is still valid if only the connection was away.
                    if (e.status == 0 || e.status >= 500) null else throw e
                }

                if (token != null) {
                    game.connect(token)
                    break
                }
            }
        } catch (e: CancellationException) {
            throw e
        } catch (e: ApiError) {
            code = null
            failure = if (e.status == 410) null else game.message(e)
            // The code has expired: back to the start.
            attempt = 0
        }
    }

    val shown = code

    ListScreen(R.drawable.menu_wear) { spec ->
        item {
            Box(Modifier.fillMaxWidth().transformedHeight(this, spec), contentAlignment = Alignment.Center) {
                Image(painterResource(R.mipmap.ic_launcher_foreground), null, Modifier.size(if (shown == null) 64.dp else 40.dp).clip(CircleShape))
            }
        }

        if (shown != null) {
            item {
                Text(
                    "${shown.take(3)} ${shown.drop(3)}",
                    Modifier.fillMaxWidth().transformedHeight(this, spec).background(Color(0xCC0B1526), RoundedCornerShape(20.dp)).padding(vertical = 8.dp),
                    color = Gold, fontWeight = FontWeight.Bold, fontSize = 30.sp, textAlign = TextAlign.Center,
                )
            }
            note(spec, Color.White) { stringResource(R.string.connect_text) }
            note(spec) { stringResource(R.string.connect_wait) }
        } else {
            note(spec, Color.White) { failure ?: stringResource(R.string.welcome) }
            item {
                Line(
                    spec, stringResource(if (attempt > 0) R.string.loading else R.string.connect_title), color = Blue,
                    image = R.drawable.menu_wear, isRound = true, isEnabled = attempt == 0,
                ) { attempt++ }
            }
        }
    }
}

/** One tap against an attack. */
@Composable
fun ThreatScreen(empire: Empire, command: Command, id: Int) {
    val context = LocalContext.current
    val attack = empire.threats.firstOrNull { it.id == id }
    var defense by remember { mutableStateOf<Defense?>(null) }
    var failure by remember { mutableStateOf<String?>(null) }

    // The ships and the chances change with every order.
    LaunchedEffect(empire) {
        try {
            defense = Defense(command.game.send("GET", "threat/$id"))
            failure = null
        } catch (e: ApiError) {
            failure = command.game.message(e)
        }
    }

    ListScreen(R.drawable.back_alert) { spec ->
        val plan = defense

        if (attack != null) {
            item {
                val now = rememberNow()

                // Small enough that the first answer is visible at once.
                Column(Modifier.fillMaxWidth().transformedHeight(this, spec), horizontalAlignment = Alignment.CenterHorizontally) {
                    Text(
                        stringResource(R.string.attack_from, attack.username), Modifier.fillMaxWidth(0.84f), maxLines = 1,
                        overflow = TextOverflow.Ellipsis, textAlign = TextAlign.Center, style = MaterialTheme.typography.labelMedium,
                    )
                    Text(Format.time(empire.left(attack.remaining, now)), color = Red, fontWeight = FontWeight.Black, fontSize = 34.sp, lineHeight = 38.sp)
                    Text(
                        stringResource(R.string.attack_on, attack.to) + " · " + stringResource(R.string.attack_ships, Format.number(attack.quantity)),
                        Modifier.fillMaxWidth(0.94f), textAlign = TextAlign.Center, style = MaterialTheme.typography.bodySmall,
                    )
                }
            }
        }

        if (failure != null) {
            note(spec, Gold) { failure.orEmpty() }
        } else if (plan == null) {
            note(spec) { stringResource(R.string.loading) }
        } else {
            if (plan.flying > 0) {
                note(spec, Green) { stringResource(R.string.defend_flying, Format.number(plan.flying)) }
            }

            val defend = {
                if (plan.canDefend) {
                    item {
                        Line(
                            spec, stringResource(R.string.defend),
                            stringResource(R.string.defend_text, Format.number(plan.ships), Format.time(plan.seconds)) + "\n" +
                                stringResource(Alerts.outlook(plan.outlook!!)),
                            R.drawable.menu_intercept, true, if (plan.outlook == "bad") Panel else Go,
                            when (plan.outlook) { "good" -> Green; "close" -> Gold; else -> Color(0xFFFF9A9A) },
                        ) { command.order("threat/$id/defend", context.getString(R.string.defend_done)) }
                    }
                } else if (plan.flying == 0L) {
                    note(spec) { stringResource(R.string.defend_none) }
                }
            }
            val save = {
                if (plan.savedShips > 0) {
                    val fly = { planet: Defense.Target ->
                        command.order("threat/$id/save", context.getString(R.string.save_done), JSONObject().put("planet_id", planet.id))
                    }

                    plan.targets.firstOrNull()?.let { target ->
                        item {
                            Line(
                                spec, stringResource(R.string.save), stringResource(R.string.save_text, Format.number(target.ships), target.name) + " · " + Format.time(target.seconds) +
                                    if (target.resources > 0) "\n" + stringResource(R.string.save_resources, Format.number(target.resources)) else "",
                                R.drawable.menu_save, true, Color(0xFF17406F), LightBlue,
                            ) { fly(target) }
                        }
                        if (target.ships < plan.savedShips) {
                            note(spec, Gold) { stringResource(R.string.save_room, Format.number(target.ships), Format.number(plan.savedShips)) }
                        }
                    } ?: note(spec) { stringResource(R.string.save_none) }

                    if (plan.targets.size > 1) {
                        note(spec) { stringResource(R.string.save_other) }
                        plan.targets.drop(1).forEach { target ->
                            item {
                                Line(spec, target.name, Format.time(target.seconds), image = empire.planets.firstOrNull { it.id == target.id }?.let { Picture.planet(it.image) }) { fly(target) }
                            }
                        }
                    }
                }
            }

            // The better answer is the first one, as in the notification.
            if (plan.outlook == "bad" && plan.targets.isNotEmpty()) {
                save()
                defend()
            } else {
                defend()
                save()
            }

            plan.shieldPlanet?.let { planet ->
                item {
                    Line(
                        spec, stringResource(R.string.shield), stringResource(R.string.shield_buy, empire.shieldPrice),
                        R.drawable.menu_shield, true, isEnabled = plan.canBuyShield,
                    ) { buyShield(context, empire, command, planet) }
                }
            }

            if (plan.canCall) {
                item {
                    Line(spec, stringResource(R.string.call), image = R.drawable.menu_call, isRound = true) {
                        command.order("threat/$id/call", context.getString(R.string.call_done))
                    }
                }
            }
        }
    }
}

private fun buyShield(context: android.content.Context, empire: Empire, command: Command, planet: Int) =
    command.ask(context.getString(R.string.shield_ask, empire.shieldPrice), R.drawable.menu_shield) {
        command.order("shield/$planet", context.getString(R.string.shield_done))
    }

@Composable
fun PlanetsScreen(empire: Empire, open: (String) -> Unit) = ListScreen { spec ->
    header(spec) { stringResource(R.string.planets) }

    items(empire.planets.size) {
        val planet = empire.planets[it]

        Line(
            spec, planet.name,
            if (planet.isFull) stringResource(R.string.storage_full) else stringResource(R.string.storage) + " ${(planet.fill * 100).toInt()} %",
            Picture.planet(planet.image), color = if (planet.threats > 0) Alarm else Panel, textColor = if (planet.isFull) Gold else Muted,
            end = { Image(painterResource(Picture.resource(planet.image)), null, Modifier.size(24.dp)) },
        ) { open("planet/${planet.id}") }
    }
}

@Composable
fun PlanetScreen(empire: Empire, command: Command, id: Int) {
    val context = LocalContext.current
    val planet = empire.planets.firstOrNull { it.id == id } ?: return
    var detail by remember { mutableStateOf<PlanetDetail?>(null) }
    var loadedAt by remember { mutableStateOf(0L) }
    var failure by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(empire) {
        try {
            detail = PlanetDetail(command.game.send("GET", "planet/$id"))
            loadedAt = System.currentTimeMillis()
            failure = null
        } catch (e: ApiError) {
            failure = command.game.message(e)
        }
    }

    ListScreen { spec ->
        item {
            val seconds = rememberSeconds()

            Column(Modifier.fillMaxWidth().transformedHeight(this, spec), horizontalAlignment = Alignment.CenterHorizontally) {
                Globe(planet.image, { seconds.floatValue }, Modifier.size(92.dp))
                Text(planet.name, textAlign = TextAlign.Center, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleMedium)
                Text(stringResource(R.string.ships, Format.number(planet.ships)), color = Muted, style = MaterialTheme.typography.bodySmall)
                Bar(planet.fill, if (planet.isFull) Gold else Blue, Modifier.padding(horizontal = 30.dp, vertical = 6.dp))
            }
        }

        if (planet.shield > 0) {
            item {
                Line(
                    spec, stringResource(R.string.shield), stringResource(R.string.shield_active, Format.time(empire.left(planet.shield, rememberNow()))),
                    R.drawable.menu_shield, true, textColor = Green,
                ) { buyShield(context, empire, command, id) }
            }
        } else {
            item {
                Line(spec, stringResource(R.string.shield), stringResource(R.string.shield_buy, empire.shieldPrice), R.drawable.menu_shield, true) {
                    buyShield(context, empire, command, id)
                }
            }
        }

        failure?.let { note(spec, Gold) { it } }

        val loaded = detail ?: return@ListScreen

        loaded.resources.forEach {
            item { Line(spec, it.name, Format.number(it.quantity), Picture.resource(it.image), textColor = Color.White) }
        }

        header(spec) { stringResource(R.string.buildings) }

        items(loaded.buildings.size) { index ->
            val building = loaded.buildings[index]
            val now = rememberNow()
            val left = building.remaining?.let { (it - ((now - loadedAt) / 1000).toInt()).coerceAtLeast(0) }
            val cost = building.cost
            val canPay = cost != null && empire.energy(now) >= cost

            Line(
                spec, "${building.name} ${building.level}",
                when {
                    left != null -> "→ ${building.level + 1} · ${Format.time(left)}"
                    cost == null -> stringResource(R.string.upgrade_max)
                    else -> "→ ${building.level + 1} · ${Format.number(cost)} ⚡" + (if (building.time > 0) " · ${Format.time(building.time)}" else "")
                },
                Picture.building(building.image), textColor = if (left != null) LightBlue else if (canPay) Green else Muted,
                isEnabled = left == null && canPay,
            ) {
                command.ask(
                    context.getString(R.string.upgrade_ask, building.name, building.level + 1, Format.number(cost ?: 0)), Picture.building(building.image),
                ) { command.order("upgrade/${building.id}", context.getString(R.string.upgrade_done)) }
            }
        }
    }
}

@Composable
fun ProgressScreen(empire: Empire, command: Command) {
    val context = LocalContext.current

    ListScreen { spec ->
        header(spec) { stringResource(R.string.progress) }

        if (empire.progress.isEmpty()) {
            note(spec) { stringResource(R.string.progress_empty) }
        }

        items(empire.progress.size) {
            val item = empire.progress[it]
            val now = rememberNow()
            val left = item.remaining?.let { time -> empire.left(time, now) }

            Line(
                spec, item.title, "${item.text}\n" + (left?.let(Format::time) ?: stringResource(R.string.progress_waits)),
                Picture.progress(item), textColor = if (left == null) Gold else LightBlue,
                isEnabled = left != null && left > 0 && empire.speedupPrice > 0,
            ) {
                command.ask(
                    context.getString(R.string.speedup_ask, Format.time(empire.speedupSeconds), empire.speedupPrice), R.drawable.solarion,
                ) { command.order("speedup/${item.type}/${item.id}", context.getString(R.string.speedup_done)) }
            }
        }
    }
}

@Composable
fun TasksScreen(empire: Empire, command: Command) {
    val done = stringResource(R.string.claimed)

    ListScreen { spec ->
        header(spec) { stringResource(R.string.tasks) }

        // All of them with one tap.
        if (empire.rewards.size > 1) {
            item {
                Line(spec, stringResource(R.string.claim_all, empire.rewards.size), image = R.drawable.menu_tasks, isRound = true, color = Blue) {
                    command.run(done) {
                        empire.rewards.forEach { command.game.send("POST", it) }
                        runCatching { command.game.refresh() }
                    }
                }
            }
        }

        empire.login?.let { login ->
            item {
                Line(
                    spec, stringResource(R.string.login_reward),
                    if (login.isClaimable) stringResource(R.string.claim) else stringResource(R.string.streak, login.streak),
                    R.drawable.menu_tasks, true, if (login.isClaimable) Go else Panel, if (login.isClaimable) Color.White else Muted,
                ) { if (login.isClaimable) command.order("login", done) }
            }
        }

        items(empire.tasks.size) {
            val task = empire.tasks[it]

            Line(
                spec, task.title,
                when {
                    task.isClaimed -> done
                    task.isClaimable -> stringResource(R.string.claim)
                    else -> "${Format.number(task.count.toLong())} / ${Format.number(task.target.toLong())}"
                },
                if (task.isClaimed) R.drawable.ic_done else R.drawable.menu_missions, !task.isClaimed,
                if (task.isClaimable) Go else Panel, if (task.isClaimable) Color.White else Muted,
            ) { if (task.isClaimable) command.order("daily/${task.id}", done) }
        }
    }
}

@Composable
fun MissionsScreen(empire: Empire, command: Command) {
    val done = stringResource(R.string.finished)

    ListScreen { spec ->
        header(spec) { stringResource(R.string.missions) }

        if (empire.missions.isEmpty()) {
            note(spec) { stringResource(R.string.missions_empty) }
        }

        items(empire.missions.size) {
            val mission = empire.missions[it]
            val reward = if (mission.isExpedition) "+${mission.solarion} Solarion" else "+${Format.number(mission.energy)} ⚡"
            val needed = mission.items.joinToString("\n") { item -> "${item.name} ${Format.number(item.available)}/${Format.number(item.quantity)}" }

            Line(
                spec, "${stringResource(if (mission.isExpedition) R.string.expedition else R.string.mission)} $reward",
                if (mission.canFinish) stringResource(R.string.finish) else needed,
                if (mission.isExpedition) R.drawable.menu_expedition else R.drawable.menu_missions, true,
                if (mission.canFinish) Go else Panel, if (mission.canFinish) Color.White else Muted,
            ) {
                if (mission.canFinish) {
                    command.order("${if (mission.isExpedition) "expedition" else "mission"}/${mission.id}", done)
                }
            }
        }
    }
}

@Composable
fun OfficersScreen(empire: Empire, open: (String) -> Unit) = ListScreen { spec ->
    header(spec) { stringResource(R.string.officers) }

    items(empire.officers.size) {
        val officer = empire.officers[it]

        Line(
            spec, officer.name,
            officer.expiresAt?.let { time -> stringResource(R.string.officer_until, Format.day(time)) }
                ?: stringResource(if (officer.canTry) R.string.officer_try else R.string.officer_free),
            Picture.officer(officer.type), true, textColor = if (officer.isActive) Green else if (officer.canTry) Gold else Muted,
        ) { open("officer/${officer.type}") }
    }
}

@Composable
fun OfficerScreen(empire: Empire, command: Command, type: String) {
    val officer = empire.officers.firstOrNull { it.type == type } ?: return
    val done = stringResource(R.string.officer_hired)
    val hire = { days: Int, price: Int ->
        command.order("officer/$type", done, JSONObject().put("days", days).put("price", price).put("expires_at", officer.expiresAt ?: JSONObject.NULL))
    }

    ListScreen { spec ->
        item {
            Column(Modifier.fillMaxWidth().transformedHeight(this, spec), horizontalAlignment = Alignment.CenterHorizontally) {
                Image(painterResource(Picture.officer(type)), null, Modifier.size(84.dp).clip(CircleShape))
                Text(officer.name, Modifier.padding(top = 4.dp), textAlign = TextAlign.Center, style = MaterialTheme.typography.titleSmall)
            }
        }
        note(spec) { officer.text }
        officer.expiresAt?.let { time -> note(spec, Green) { stringResource(R.string.officer_until, Format.day(time)) } }

        if (officer.canTry) {
            item { Line(spec, stringResource(R.string.officer_try), color = Go) { hire(1, 0) } }
        }

        items(empire.offers.size) {
            val (days, price) = empire.offers[it]
            val title = if (days == 1) stringResource(R.string.officer_hire_one, price) else stringResource(R.string.officer_hire, days, price)

            Line(spec, title, image = R.drawable.solarion, isEnabled = empire.player.solarion >= price) {
                command.ask("${officer.name}\n$title", Picture.officer(type)) { hire(days, price) }
            }
        }
    }
}

@Composable
fun MessagesScreen(command: Command, open: (String) -> Unit) {
    var conversations by remember { mutableStateOf<List<Conversation>?>(null) }
    var failure by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(Unit) {
        try {
            conversations = command.game.send("GET", "conversation").list("data") { Conversation(it) }
        } catch (e: ApiError) {
            failure = command.game.message(e)
        }
    }

    ListScreen { spec ->
        header(spec) { stringResource(R.string.messages) }

        val loaded = conversations

        if (loaded.isNullOrEmpty()) {
            note(spec) { failure ?: stringResource(if (loaded == null) R.string.loading else R.string.messages_empty) }
        } else {
            items(loaded.size) {
                val item = loaded[it]

                Line(
                    spec, item.username, (if (item.isOwn) "↩ " else "") + item.text, R.drawable.menu_messages, true,
                    if (item.new > 0) Color(0xFF17406F) else Panel, if (item.new > 0) Color.White else Muted,
                ) { open("chat/${android.net.Uri.encode(item.username)}") }
            }
        }
    }
}

private const val ANSWER = "answer"

@Composable
fun ChatScreen(command: Command, name: String) = Talk(command, name, "conversation/${android.net.Uri.encode(name)}") { text ->
    command.game.send("POST", "message", JSONObject().put("recipient", name).put("message", text))
}

@Composable
fun AllianceScreen(empire: Empire, command: Command) = Talk(
    command, empire.alliance?.name ?: stringResource(R.string.alliance), "alliance", { command.reload() },
) { text ->
    command.game.send("POST", "alliance", JSONObject().put("message", text))
}

/** Read, and answer with the voice, the keyboard or a ready sentence. */
@Composable
private fun Talk(command: Command, title: String, path: String, onRead: () -> Unit = {}, post: suspend (String) -> Unit) {
    val sent = stringResource(R.string.sent)
    val answers = arrayOf(stringResource(R.string.answer_1), stringResource(R.string.answer_2), stringResource(R.string.answer_3))
    val label = stringResource(R.string.answer)
    var lines by remember { mutableStateOf<List<ChatLine>?>(null) }
    var failure by remember { mutableStateOf<String?>(null) }
    var round by remember { mutableIntStateOf(0) }

    LaunchedEffect(round) {
        try {
            lines = command.game.send("GET", path).list("data") { ChatLine(it) }
            onRead()
        } catch (e: ApiError) {
            failure = command.game.message(e)
        }
    }

    val send = { text: String -> command.run(sent, { round++ }) { post(text) } }
    // The keyboard and the voice of the watch.
    val input = rememberLauncherForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
        if (result.resultCode == Activity.RESULT_OK) {
            result.data?.let { RemoteInput.getResultsFromIntent(it) }?.getCharSequence(ANSWER)?.toString()?.trim()
                ?.takeIf { it.isNotEmpty() }?.let(send)
        }
    }

    ListScreen { spec ->
        header(spec) { title }
        item {
            Line(spec, label, color = Blue, image = R.drawable.menu_messages, isRound = true) {
                val intent = RemoteInputIntentHelper.createActionRemoteInputIntent()

                RemoteInputIntentHelper.putRemoteInputsExtra(intent, listOf(
                    RemoteInput.Builder(ANSWER).setLabel(label).setChoices(answers).build(),
                ))
                runCatching { input.launch(intent) }
            }
        }

        val loaded = lines

        if (loaded == null) {
            note(spec) { failure ?: stringResource(R.string.loading) }
        } else {
            items(loaded.size) { Bubble(loaded[it], Modifier.fillMaxWidth().transformedHeight(this, spec)) }
        }
    }
}

@Composable
fun AdvicesScreen(empire: Empire) = ListScreen { spec ->
    header(spec) { stringResource(R.string.advices) }

    if (empire.advices.isEmpty()) {
        note(spec, Green) { stringResource(R.string.advices_empty) }
    }

    items(empire.advices.size) {
        val (title, text) = empire.advices[it]

        Column(
            Modifier.fillMaxWidth().transformedHeight(this, spec).background(Panel, RoundedCornerShape(24.dp)).padding(horizontal = 16.dp, vertical = 10.dp),
        ) {
            Text(title, fontWeight = FontWeight.SemiBold, style = MaterialTheme.typography.labelMedium)
            Text(text, color = Muted, style = MaterialTheme.typography.bodySmall)
        }
    }
}

@Composable
fun SettingsScreen(command: Command) {
    val context = LocalContext.current
    val store = command.game.store
    var hasAttacks by remember { mutableStateOf(store.hasAttacks) }
    var hasNews by remember { mutableStateOf(store.hasNews) }
    var isLoud by remember { mutableStateOf(store.isLoud) }

    ListScreen { spec ->
        header(spec) { stringResource(R.string.settings) }
        item {
            Line(spec, stringResource(R.string.setting_attacks), image = R.drawable.menu_alert, isRound = true, end = { Switch(hasAttacks) }) {
                hasAttacks = !hasAttacks
                store.hasAttacks = hasAttacks
                command.reload()
            }
        }
        item {
            Line(
                spec, stringResource(R.string.setting_loud), stringResource(R.string.setting_loud_text), R.drawable.menu_radar, true,
                isEnabled = hasAttacks, end = { Switch(isLoud) },
            ) {
                isLoud = !isLoud
                store.isLoud = isLoud
            }
        }
        item {
            Line(spec, stringResource(R.string.setting_news), image = R.drawable.menu_messages, isRound = true, end = { Switch(hasNews) }) {
                hasNews = !hasNews
                store.hasNews = hasNews
                command.reload()
            }
        }
        item {
            Line(spec, stringResource(R.string.setting_disconnect), image = R.drawable.menu_wear, isRound = true) {
                command.ask(context.getString(R.string.setting_disconnect_ask), R.drawable.menu_wear) {
                    command.run(null) { command.game.disconnect() }
                }
            }
        }
        note(spec) { "Galaxy of Drones ${BuildConfig.VERSION_NAME}" }
    }
}

@Composable
private fun Switch(isOn: Boolean) = Box(
    Modifier.size(width = 32.dp, height = 20.dp).background(if (isOn) Green else Color(0xFF34435A), CircleShape).padding(3.dp),
    contentAlignment = if (isOn) Alignment.CenterEnd else Alignment.CenterStart,
) { Box(Modifier.size(14.dp).background(Color.White, CircleShape)) }
