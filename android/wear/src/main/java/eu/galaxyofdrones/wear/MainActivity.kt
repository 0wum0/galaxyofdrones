package eu.galaxyofdrones.wear

import android.Manifest
import android.content.Intent
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.repeatOnLifecycle
import androidx.navigation.NavType
import androidx.navigation.navArgument
import androidx.wear.compose.material3.AppScaffold
import androidx.wear.compose.navigation.SwipeDismissableNavHost
import androidx.wear.compose.navigation.composable
import androidx.wear.compose.navigation.rememberSwipeDismissableNavController
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

class MainActivity : ComponentActivity() {
    private var target by mutableStateOf<String?>(null)
    private val permission = registerForActivityResult(ActivityResultContracts.RequestPermission()) {
        // Now the buttons of an attack which was found before can be shown.
        RefreshWorker.now(this)
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        installSplashScreen()
        super.onCreate(savedInstanceState)

        if (savedInstanceState == null) {
            target = intent.screen
        }

        val game = Game.get(this)

        setContent {
            GalaxyTheme {
                val isConnected by game.isConnected.collectAsStateWithLifecycle()

                if (isConnected) {
                    GameApp(game)
                } else {
                    ConnectScreen(game)
                }
            }
        }

        lifecycleScope.launch {
            repeatOnLifecycle(Lifecycle.State.RESUMED) {
                game.isConnected.collect { isConnected ->
                    if (isConnected && Build.VERSION.SDK_INT >= 33) {
                        permission.launch(Manifest.permission.POST_NOTIFICATIONS)
                    }
                }
            }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        target = intent.screen
    }

    /** The notifications send an address, the tile sends a word. Others may only open the screens, never give an order. */
    private val Intent.screen: String? get() =
        (getStringExtra(GalaxyTile.SCREEN) ?: data?.takeIf { it.scheme == "galaxy" }?.let { "${it.host}${it.path.orEmpty()}" })
            ?.takeIf { SCREENS.matches(it) }

    @Composable
    private fun GameApp(game: Game) {
        val scope = rememberCoroutineScope()
        val command = remember { Command(game, scope) }
        val navigation = rememberSwipeDismissableNavController()
        val empire by game.empire.collectAsStateWithLifecycle()

        // Load again while somebody looks at it.
        LaunchedEffect(Unit) {
            repeatOnLifecycle(Lifecycle.State.STARTED) {
                while (true) {
                    command.refresh()
                    delay(if (game.empire.value?.attacks?.isNotEmpty() == true) 20_000 else 45_000)
                }
            }
        }

        AppScaffold {
            val current = empire

            if (current == null) {
                LoadingScreen(command)
            } else {
                val open: (String) -> Unit = { navigation.navigate(it) { launchSingleTop = true } }

                SwipeDismissableNavHost(navigation, startDestination = "home") {
                    composable("home") { HomeScreen(current, command, open) }
                    composable("radar") { RadarScreen(current, open) }
                    composable("planets") { PlanetsScreen(current, open) }
                    composable("planet/{id}", listOf(navArgument("id") { type = NavType.IntType })) {
                        PlanetScreen(current, command, it.arguments!!.getInt("id"))
                    }
                    composable("threat/{id}", listOf(navArgument("id") { type = NavType.IntType })) {
                        ThreatScreen(current, command, it.arguments!!.getInt("id"))
                    }
                    composable("progress") { ProgressScreen(current, command) }
                    composable("tasks") { TasksScreen(current, command) }
                    composable("battles") { BattlesScreen(command) }
                    composable("yards") { YardsScreen(current, command, open) }
                    composable("yard/{id}", listOf(navArgument("id") { type = NavType.IntType })) {
                        YardScreen(current, command, it.arguments!!.getInt("id"), open)
                    }
                    composable("yard/{id}/{unit}", listOf(navArgument("id") { type = NavType.IntType }, navArgument("unit") { type = NavType.IntType })) {
                        BuildScreen(current, command, it.arguments!!.getInt("id"), it.arguments!!.getInt("unit")) { navigation.popBackStack() }
                    }
                    composable("research") { TechnologyScreen(current, command) }
                    composable("alliance") { AllianceScreen(current, command) }
                    composable("missions") { MissionsScreen(current, command) }
                    composable("officers") { OfficersScreen(current, open) }
                    composable("officer/{type}") { OfficerScreen(current, command, it.arguments!!.getString("type")!!) }
                    composable("messages") { MessagesScreen(command, open) }
                    composable("chat/{name}") { ChatScreen(command, it.arguments!!.getString("name")!!) }
                    composable("advices") { AdvicesScreen(current) }
                    composable("settings") { SettingsScreen(command) }
                }

                LaunchedEffect(target) {
                    target?.let {
                        // A warning without buttons leads to the first attack.
                        open(if (it == "alarm") current.attacks.firstOrNull()?.let { attack -> "threat/${attack.id}" } ?: "radar" else it)
                        target = null
                    }
                }
            }
        }

        CommandOverlay(command)
    }

    private companion object {
        val SCREENS = Regex("alarm|radar|progress|tasks|messages|battles|yards|research|planets|alliance|threat/\\d{1,9}")
    }
}
