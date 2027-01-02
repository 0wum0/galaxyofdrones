package eu.galaxyofdrones.wear

import android.content.Context
import android.os.VibrationEffect
import android.os.Vibrator
import androidx.annotation.DrawableRes
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.scaleIn
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.Hyphens
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle
import androidx.wear.compose.foundation.lazy.TransformingLazyColumn
import androidx.wear.compose.foundation.lazy.TransformingLazyColumnItemScope
import androidx.wear.compose.foundation.lazy.TransformingLazyColumnScope
import androidx.wear.compose.foundation.lazy.rememberTransformingLazyColumnState
import androidx.wear.compose.material3.Button
import androidx.wear.compose.material3.ButtonColors
import androidx.wear.compose.material3.ButtonDefaults
import androidx.wear.compose.material3.CircularProgressIndicator
import androidx.wear.compose.material3.ColorScheme
import androidx.wear.compose.material3.ListHeader
import androidx.wear.compose.material3.MaterialTheme
import androidx.wear.compose.material3.ScreenScaffold
import androidx.wear.compose.material3.SurfaceTransformation
import androidx.wear.compose.material3.Text
import androidx.wear.compose.material3.lazy.TransformationSpec
import androidx.wear.compose.material3.lazy.rememberTransformationSpec
import androidx.wear.compose.material3.lazy.transformedHeight
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject

val Blue = Color(0xFF3C84DB)
val LightBlue = Color(0xFF9CC7FF)
val Panel = Color(0xFF111C2E)
val Gold = Color(0xFFFFC94D)
val Red = Color(0xFFFF4D4D)
val Green = Color(0xFF4DD08A)
val Muted = Color(0xFFA9B8CC)

@Composable
fun GalaxyTheme(content: @Composable () -> Unit) = MaterialTheme(
    colorScheme = ColorScheme(
        primary = LightBlue, onPrimary = Color(0xFF05213F), primaryContainer = Color(0xFF17406F), onPrimaryContainer = Color.White,
        primaryDim = Blue, secondary = Gold, surfaceContainer = Panel, onSurface = Color.White, onSurfaceVariant = Muted,
        background = Color.Black, onBackground = Color.White, error = Red,
    ),
    content = content,
)

/** An order which costs something and has to be confirmed. */
class Question(val text: String, val image: Int, val confirm: () -> Unit)

class Result(val text: String, val isDone: Boolean)

/** Sends the orders of all screens, one after the other. */
class Command(val game: Game, private val scope: CoroutineScope) {
    var isBusy by mutableStateOf(false)
        private set
    var result by mutableStateOf<Result?>(null)
    var question by mutableStateOf<Question?>(null)

    /** Why the last loading did not work. */
    var failure by mutableStateOf<String?>(null)
        private set

    suspend fun refresh() {
        failure = try {
            game.refresh()
            null
        } catch (e: ApiError) {
            game.message(e)
        }
    }

    fun reload() {
        scope.launch { refresh() }
    }

    fun ask(text: String, image: Int, confirm: () -> Unit) {
        question = Question(text, image, confirm)
    }

    fun order(path: String, success: String, body: JSONObject? = null, after: () -> Unit = {}) = run(success, after) {
        game.order(path, body)
    }

    fun run(success: String?, after: () -> Unit = {}, block: suspend () -> Unit) {
        // Two fast taps must not order twice.
        if (isBusy) {
            return
        }

        isBusy = true
        scope.launch {
            result = try {
                block()
                success?.let { Result(it, true) }.also { after() }
            } catch (e: ApiError) {
                Result(game.message(e), false)
            } finally {
                isBusy = false
            }
        }
    }
}

private fun vibrate(context: Context, isDone: Boolean) {
    context.getSystemService(Vibrator::class.java)?.vibrate(
        VibrationEffect.createPredefined(if (isDone) VibrationEffect.EFFECT_CLICK else VibrationEffect.EFFECT_DOUBLE_CLICK),
    )
}

/** Shows above everything that an order is sent, what it costs and whether it worked. */
@Composable
fun CommandOverlay(command: Command) {
    val context = LocalContext.current
    val result = command.result

    LaunchedEffect(result) {
        if (result != null) {
            vibrate(context, result.isDone)
            delay(if (result.isDone) 1800 else 3500)
            command.result = null
        }
    }

    command.question?.let { question ->
        Cover(onClick = {}) {
            Image(painterResource(question.image), null, Modifier.size(52.dp).clip(CircleShape))
            Text(question.text, Modifier.padding(vertical = 8.dp), textAlign = TextAlign.Center, style = MaterialTheme.typography.titleSmall)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Pill(stringResource(R.string.no), Panel) { command.question = null }
                Pill(stringResource(R.string.yes), Blue) {
                    command.question = null
                    question.confirm()
                }
            }
        }
    }

    if (command.isBusy) {
        Cover(onClick = {}) {
            CircularProgressIndicator()
            Text(stringResource(R.string.working), Modifier.padding(top = 10.dp), color = Muted, textAlign = TextAlign.Center)
        }
    }

    AnimatedVisibility(result != null, enter = fadeIn() + scaleIn(initialScale = 0.7f), exit = fadeOut()) {
        // The text stays while it fades out.
        val shown = remember { result } ?: return@AnimatedVisibility

        Cover(onClick = { command.result = null }) {
            Box(
                Modifier.size(64.dp).background(if (shown.isDone) Green else Red, CircleShape),
                contentAlignment = Alignment.Center,
            ) {
                Image(painterResource(if (shown.isDone) R.drawable.ic_done else R.drawable.ic_failed), null, Modifier.size(38.dp))
            }
            Text(shown.text, Modifier.padding(top = 10.dp), textAlign = TextAlign.Center, style = MaterialTheme.typography.titleSmall)
        }
    }
}

@Composable
private fun Pill(text: String, color: Color, onClick: () -> Unit) = Text(
    text, Modifier.clip(CircleShape).background(color).clickable(onClick = onClick).padding(horizontal = 20.dp, vertical = 13.dp),
    style = MaterialTheme.typography.titleSmall,
)

@Composable
fun Cover(onClick: () -> Unit, content: @Composable () -> Unit) = Column(
    Modifier.fillMaxSize().background(Color(0xF2050A14)).clickable(interactionSource = null, indication = null, onClick = onClick)
        .padding(horizontal = 26.dp, vertical = 18.dp),
    verticalArrangement = Arrangement.Center,
    horizontalAlignment = Alignment.CenterHorizontally,
) { content() }

/** Counts the seconds, but only while somebody looks at it. */
@Composable
fun rememberNow(): Long {
    var now by remember { mutableLongStateOf(System.currentTimeMillis()) }
    val owner = LocalLifecycleOwner.current

    LaunchedEffect(owner) {
        owner.repeatOnLifecycle(Lifecycle.State.STARTED) {
            while (true) {
                now = System.currentTimeMillis()
                delay(1000 - now % 1000)
            }
        }
    }

    return now
}

@Composable
fun screenHeight() = LocalConfiguration.current.screenHeightDp.dp

/** The lists of the round screens go to the edge, only their lines do not. */
private val LocalInset = compositionLocalOf { 0.dp }

/** A list for the round display, the crown and the bezel move it. */
@Composable
fun ListScreen(
    @DrawableRes background: Int? = R.drawable.back_space,
    isFull: Boolean = false,
    content: TransformingLazyColumnScope.(TransformationSpec) -> Unit,
) {
    val state = rememberTransformingLazyColumnState()
    val spec = rememberTransformationSpec()
    val side = LocalConfiguration.current.screenWidthDp.dp * 0.055f

    background?.let {
        Image(painterResource(it), null, Modifier.fillMaxSize(), contentScale = ContentScale.Crop, alpha = 0.55f)
    }

    ScreenScaffold(state, contentPadding = PaddingValues(
        start = if (isFull) 0.dp else side, end = if (isFull) 0.dp else side, top = if (isFull) 0.dp else screenHeight() * 0.14f, bottom = screenHeight() * 0.26f,
    )) { padding ->
        CompositionLocalProvider(LocalInset provides if (isFull) side else 0.dp) {
            TransformingLazyColumn(state = state, contentPadding = padding, verticalArrangement = Arrangement.spacedBy(5.dp)) {
                content(spec)
            }
        }
    }
}

fun TransformingLazyColumnScope.header(spec: TransformationSpec, text: @Composable () -> String) = item {
    ListHeader(Modifier.fillMaxWidth().transformedHeight(this, spec), transformation = SurfaceTransformation(spec)) {
        Text(text(), textAlign = TextAlign.Center, maxLines = 2, overflow = TextOverflow.Ellipsis)
    }
}

fun TransformingLazyColumnScope.note(spec: TransformationSpec, color: Color = Muted, text: @Composable () -> String) = item {
    Text(
        text(), Modifier.fillMaxWidth().transformedHeight(this, spec).padding(horizontal = 14.dp, vertical = 4.dp),
        color = color, textAlign = TextAlign.Center, style = MaterialTheme.typography.bodySmall,
    )
}

/** One line of a list with a picture. */
@Composable
fun TransformingLazyColumnItemScope.Line(
    spec: TransformationSpec,
    title: String,
    text: String? = null,
    @DrawableRes image: Int? = null,
    isRound: Boolean = false,
    color: Color = Panel,
    textColor: Color = Muted,
    isEnabled: Boolean = true,
    end: (@Composable RowScope.() -> Unit)? = null,
    onClick: () -> Unit = {},
) = Button(
    onClick = onClick,
    modifier = Modifier.fillMaxWidth().padding(horizontal = LocalInset.current).transformedHeight(this, spec),
    transformation = SurfaceTransformation(spec),
    enabled = isEnabled,
    shape = RoundedCornerShape(26.dp),
    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 7.dp),
    colors = lineColors(color),
) {
    if (image != null) {
        Image(painterResource(image), null, Modifier.padding(end = 9.dp).size(38.dp).run { if (isRound) clip(CircleShape) else this })
    }

    Column(Modifier.weight(1f)) {
        Text(title, style = MaterialTheme.typography.labelMedium.copy(hyphens = Hyphens.Auto), fontWeight = FontWeight.SemiBold, maxLines = 2, overflow = TextOverflow.Ellipsis)

        if (text != null) {
            Text(text, color = textColor, style = MaterialTheme.typography.bodySmall, maxLines = 4, overflow = TextOverflow.Ellipsis)
        }
    }

    end?.invoke(this)
}

@Composable
private fun lineColors(color: Color): ButtonColors = ButtonDefaults.buttonColors(
    containerColor = color, contentColor = Color.White,
    disabledContainerColor = color.copy(alpha = 0.6f), disabledContentColor = Color.White.copy(alpha = 0.75f),
)

@Composable
fun Bar(share: Float, color: Color, modifier: Modifier = Modifier) = Box(
    modifier.fillMaxWidth().size(width = 0.dp, height = 5.dp).clip(CircleShape).background(Color(0xFF27364D)),
) {
    Box(Modifier.fillMaxWidth(share.coerceIn(0f, 1f)).size(width = 0.dp, height = 5.dp).background(color, CircleShape))
}

/** The pictures have the same numbers as in the game. */
object Picture {
    private val resources = arrayOf(
        R.drawable.resource_1, R.drawable.resource_2, R.drawable.resource_3, R.drawable.resource_4,
        R.drawable.resource_5, R.drawable.resource_6, R.drawable.resource_7,
    )
    private val planets = arrayOf(
        R.drawable.planet_1, R.drawable.planet_2, R.drawable.planet_3, R.drawable.planet_4,
        R.drawable.planet_5, R.drawable.planet_6, R.drawable.planet_7,
    )
    private val globes = arrayOf(
        R.drawable.globe_1, R.drawable.globe_2, R.drawable.globe_3, R.drawable.globe_4,
        R.drawable.globe_5, R.drawable.globe_6, R.drawable.globe_7,
    )
    private val buildings = arrayOf(
        R.drawable.building_1, R.drawable.building_2, R.drawable.building_3, R.drawable.building_4, R.drawable.building_5,
        R.drawable.building_6, R.drawable.building_7, R.drawable.building_8, R.drawable.building_9, R.drawable.building_10,
        R.drawable.building_11, R.drawable.building_12, R.drawable.building_13, R.drawable.building_14,
        R.drawable.building_15, R.drawable.building_16, R.drawable.building_17, R.drawable.building_18,
    )
    private val units = arrayOf(
        R.drawable.unit_1, R.drawable.unit_2, R.drawable.unit_3, R.drawable.unit_4, R.drawable.unit_5, R.drawable.unit_6,
        R.drawable.unit_7, R.drawable.unit_8, R.drawable.unit_9, R.drawable.unit_10, R.drawable.unit_11, R.drawable.unit_12,
        R.drawable.unit_13, R.drawable.unit_14, R.drawable.unit_15, R.drawable.unit_16, R.drawable.unit_17, R.drawable.unit_18,
        R.drawable.unit_19,
    )
    private val officers = mapOf(
        "energy" to R.drawable.officer_energy, "cargo" to R.drawable.officer_cargo, "build" to R.drawable.officer_build,
        "yard" to R.drawable.officer_yard, "guard" to R.drawable.officer_guard, "research" to R.drawable.officer_research,
        "mission" to R.drawable.officer_mission, "market" to R.drawable.officer_market, "supply" to R.drawable.officer_supply,
    )

    private fun Array<Int>.number(id: Int) = getOrElse(id - 1) { this[0] }

    fun resource(id: Int) = resources.number(id)

    fun planet(id: Int) = planets.number(id)

    fun globe(id: Int) = globes.number(id)

    fun building(id: Int) = buildings.number(id)

    fun unit(id: Int) = units.number(id)

    fun officer(type: String) = officers[type] ?: R.drawable.menu_officers

    fun progress(item: Progress) = when (item.picture) {
        "building" -> building(item.image)
        "unit" -> unit(item.image)
        "resource" -> resource(item.image)
        else -> R.drawable.menu_research
    }
}
