package eu.galaxyofdrones.wear

import org.json.JSONArray
import org.json.JSONObject

/** Everything the server tells about the empire of the player. */
class Empire(json: JSONObject, val loadedAt: Long) {
    val pushKey = json.text("push_key")
    val player = Player(json.getJSONObject("user"))
    val planets = json.list("planets") { PlanetRow(it) }
    val threats = json.getJSONObject("fleets").list("threats") { Fleet(it) }
    val fleets = json.getJSONObject("fleets").list("own") { Fleet(it) }

    /** The attack of a friend is an attack. */
    val friends = json.getJSONObject("fleets").list("friends") { Fleet(it) }.filter { fleet -> threats.none { it.id == fleet.id } }

    /** The saved ships which can come home. */
    val rescues = json.optJSONArray("rescues")?.objects { Rescue(it) }.orEmpty()
    val progress = json.list("progress") { Progress(it) }
    val claimable = json.getJSONObject("tasks").getInt("claimable")
    val login = json.getJSONObject("tasks").optJSONObject("login")?.let { Login(it) }
    val tasks = json.getJSONObject("tasks").list("daily") { Task(it) }
    val missions = json.list("missions") { Mission(it, false) } + json.list("expeditions") { Mission(it, true) }
    val officers = json.optJSONObject("officers")?.list("officers") { Officer(it) }.orEmpty()
    val offers = json.optJSONObject("officers")?.list("offers") { it.getInt("days") to it.getInt("price") }.orEmpty()
    val advices = json.list("advices") { it.getString("title") to it.getString("text") }
    val alliance = json.optJSONObject("alliance")?.let { Alliance(it) }
    val shieldPrice = json.getJSONObject("prices").getInt("shield")
    val speedupPrice = json.getJSONObject("prices").optInt("speedup")
    val speedupSeconds = json.getJSONObject("prices").getInt("speedup_seconds")

    /** Only attacks on the own planets can be answered with the own ships. */
    val attacks get() = threats.filter { it.isMine && left(it.remaining) > 0 }.sortedBy { it.remaining }

    /** The state gets older, so the watch counts on by itself. */
    fun left(remaining: Int, now: Long = System.currentTimeMillis()): Int =
        (remaining - ((now - loadedAt) / 1000).toInt()).coerceAtLeast(0)

    fun endsAt(remaining: Int): Long = loadedAt + remaining * 1000L

    fun energy(now: Long = System.currentTimeMillis()): Long =
        (player.energy + player.rate * (now - loadedAt) / 3_600_000).coerceAtLeast(0)

    /** The planet whose storage is full first. */
    val fullest get() = planets.maxByOrNull { it.fill }

    /** All rewards of today which can be collected, as the addresses of their orders. */
    val rewards get() = listOfNotNull("login".takeIf { login?.isClaimable == true }) + tasks.filter { it.isClaimable }.map { "daily/${it.id}" }

    /** What is ready next. */
    val next get() = progress.filter { (it.remaining ?: 0) > 0 && left(it.remaining!!) > 0 }.minByOrNull { it.remaining!! }
}

class Player(json: JSONObject) {
    val name: String = json.getString("username")
    val level = json.getInt("level")
    val energy = json.getLong("energy")
    val rate = json.getLong("production_rate")
    val solarion = json.getInt("solarion")
    val unread = json.getInt("unread")
    val battles = json.optInt("battles")
    val share = run {
        val from = json.optDouble("level_experience", 0.0)
        val to = json.optDouble("next_level_experience", 0.0)

        if (to > from) ((json.getDouble("experience") - from) / (to - from)).toFloat().coerceIn(0f, 1f) else 1f
    }
}

class PlanetRow(json: JSONObject) {
    val id = json.getInt("id")
    val name: String = json.getString("name")
    val image = json.getInt("image")
    val shield = json.getInt("shield")
    val capacity = json.getLong("capacity")
    val used = json.getLong("used_capacity")
    val isFull = json.getBoolean("is_full")
    val ships = json.getLong("ships")
    val threats = json.getInt("threats")
    val isCurrent = json.getBoolean("is_current")
    val fill get() = if (capacity > 0) (used.toFloat() / capacity).coerceIn(0f, 1f) else 0f
}

class Fleet(json: JSONObject) {
    val id = json.getInt("id")
    val title: String = json.getString("title")
    val username: String = json.getString("username")
    val image = json.optInt("image")
    val quantity = json.getLong("quantity")
    val from: String = json.getString("from")
    val to: String = json.getString("to")
    val planetId = json.optInt("planet_id")
    val remaining = json.getInt("remaining")
    val duration = json.getInt("duration").coerceAtLeast(1)
    val isMine = json.getBoolean("is_mine")
}

class Progress(json: JSONObject) {
    val type: String = json.getString("type")
    val id: String = json.get("id").toString()
    val picture: String = json.getString("picture")
    val image = json.optInt("image")
    val name: String = json.getString("name")
    val text: String = json.getString("text")
    val level = if (json.isNull("level")) null else json.getInt("level")
    val remaining = if (json.isNull("remaining")) null else json.getInt("remaining")
    val title get() = if (level == null) name else "$name $level"
}

class Login(json: JSONObject) {
    val isClaimable = json.getBoolean("is_claimable")
    val streak = json.getInt("streak")
}

class Task(json: JSONObject) {
    val id = json.getInt("id")
    val title: String = json.getString("title")
    val count = json.getInt("count")
    val target = json.getInt("target").coerceAtLeast(1)
    val isClaimed = json.getBoolean("is_claimed")
    val isClaimable = json.getBoolean("is_claimable")
}

class Mission(json: JSONObject, val isExpedition: Boolean) {
    val id = json.getInt("id")
    val energy = json.optLong("energy")
    val solarion = json.optInt("solarion")
    val experience = json.getLong("experience")
    val remaining = json.getInt("remaining")
    val canFinish = json.getBoolean("can_finish")
    val items = json.list("items") { Item(it) }
}

class Item(json: JSONObject) {
    val image = json.getInt("image")
    val name: String = json.getString("name")
    val quantity = json.getLong("quantity")
    val available = json.optLong("available")
}

class Officer(json: JSONObject) {
    val type: String = json.getString("type")
    val name: String = json.getString("name")
    val text: String = json.getString("text")
    val isActive = json.getBoolean("is_active")
    val canTry = json.getBoolean("can_try")
    /** The time of the server, always UTC. The server compares it, so it is sent back unchanged. */
    val expiresAt = json.text("expires_at")
}

class PlanetDetail(json: JSONObject) {
    val resources = json.list("resources") { Item(it) }
    val buildings = json.list("buildings") { Building(it) }
}

class Building(json: JSONObject) {
    val id = json.getInt("id")
    val image = json.getInt("image")
    val name: String = json.getString("name")
    val level = json.getInt("level")
    val cost = if (json.isNull("cost")) null else json.getLong("cost")
    val time = json.optInt("time")
    val remaining = if (json.isNull("remaining")) null else json.getInt("remaining")
}

/** Ships which left their planet because of an attack. */
class Rescue(json: JSONObject) {
    val id = json.getInt("id")
    val from: String = json.getString("from")
    val to: String = json.getString("to")
    val ships = json.getLong("ships")
    val isFlying = json.getBoolean("is_flying")
    val seconds = json.getInt("seconds")
}

/** What helps against an attack. */
class Defense(json: JSONObject) {
    class Target(json: JSONObject) {
        val id = json.getInt("id")
        val name: String = json.getString("name")
        val seconds = json.getInt("seconds")
        val ships = json.getLong("ships")
        val resources = json.optLong("resources")
    }

    private val defend = json.optJSONObject("defend")
    private val save = json.optJSONObject("save")

    val ships = defend?.getLong("ships") ?: 0
    val seconds = defend?.optInt("seconds") ?: 0
    val outlook = defend?.getString("outlook")
    val flying = json.optLong("flying")
    val canDefend = defend != null
    val savedShips = save?.getLong("ships") ?: 0
    val targets = save?.list("targets") { Target(it) }.orEmpty()
    val canCall = json.getBoolean("can_call")
    val shieldPlanet = json.optJSONObject("shield")?.getInt("planet_id")
    val canBuyShield = json.optJSONObject("shield")?.getBoolean("can_buy") == true
}

class Alliance(json: JSONObject) {
    val name: String = json.getString("name")
    val unread = json.getInt("unread")
}

/** The ships of one side in a fight, or what was robbed. */
class Loss(json: JSONObject) {
    val image = json.getInt("image")
    val name: String = json.getString("name")
    val quantity = json.getLong("quantity")
    val losses = json.optLong("losses")
}

class Battle(json: JSONObject) {
    val id = json.getInt("id")
    val isNew = json.getBoolean("is_new")
    val isWon = json.getBoolean("is_won")
    val isAttack = json.getBoolean("is_attack")
    val enemy = json.text("enemy").orEmpty()
    val place = json.text("place").orEmpty()
    val seconds = json.getInt("seconds")
    val text: String = json.optString("text")
    val own = json.list("own") { Loss(it) }
    val foes = json.list("foes") { Loss(it) }
    val loot = json.list("loot") { Loss(it) }
}

/** A building which makes drones. */
class Yard(json: JSONObject) {
    class Unit(json: JSONObject) {
        val id = json.getInt("id")
        val image = json.getInt("image")
        val name: String = json.getString("name")
        val cost = json.getLong("cost")
        val time = json.getInt("time")
        val supply = json.getInt("supply")

        /** How many of them the energy and the free places are enough for. */
        fun most(energy: Long, free: Long) = minOf(
            if (cost > 0) energy / cost else MAX, if (supply > 0) free / supply else MAX, MAX,
        ).coerceAtLeast(0).toInt()
    }

    val id = json.getInt("id")
    val image = json.optInt("image")
    val name: String = json.getString("name")
    val planet: String = json.getString("planet")
    val level = json.optInt("level")
    val remaining = if (json.isNull("remaining")) null else json.getInt("remaining")
    val text = json.text("text")
    val queue = json.optInt("queue")
    val isFull = json.optBoolean("is_full")
    val supply = json.optLong("supply")
    val units = json.list("units") { Unit(it) }

    companion object {
        private const val MAX = 9_999L
    }
}

class Technology(json: JSONObject) {
    val type: String = json.get("type").toString()
    val name: String = json.getString("name")
    val level = json.getInt("level")
    val text: String = json.text("text").orEmpty()
    val cost = json.getLong("cost")
    val time = json.getInt("time")
}

class Conversation(json: JSONObject) {
    val username: String = json.getString("username")
    val text: String = json.getString("text")
    val isOwn = json.getBoolean("is_own")
    val new = json.getInt("new_count")
}

class ChatLine(json: JSONObject) {
    /** The alliance also writes down who came and went. */
    val isEvent = !json.isNull("event") && json.has("event")
    val username = json.text("username")
    val text: String = json.text("event") ?: json.text("message").orEmpty()
    val isOwn = json.getBoolean("is_own")
}

fun JSONObject.text(key: String): String? = if (isNull(key)) null else getString(key)

fun <T> JSONObject.list(key: String, create: (JSONObject) -> T): List<T> = optJSONArray(key)?.objects(create).orEmpty()

fun <T> JSONArray.objects(create: (JSONObject) -> T): List<T> = List(length()) { create(getJSONObject(it)) }
