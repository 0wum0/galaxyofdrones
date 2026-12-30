package eu.galaxyofdrones.app

import android.Manifest
import android.annotation.SuppressLint
import android.app.DownloadManager
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.net.ConnectivityManager
import android.net.Network
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.os.SystemClock
import android.view.View
import android.view.ViewGroup
import android.view.ViewGroup.LayoutParams.MATCH_PARENT
import android.webkit.CookieManager
import android.webkit.PermissionRequest
import android.webkit.RenderProcessGoneDetail
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.FrameLayout
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.OnBackPressedCallback
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import androidx.webkit.WebViewFeature
import kotlin.concurrent.thread

/**
 * The game. The website is the same as in a browser, but its files are already
 * in the app and the galaxy is painted by the graphics card.
 */
class MainActivity : ComponentActivity() {
    private lateinit var frame: FrameLayout
    private lateinit var view: WebView
    private lateinit var start: StartView
    private lateinit var bridge: Bridge
    private val game = Uri.parse(BuildConfig.GAME_URL)
    private var film: View? = null
    private var filmClosed: WebChromeClient.CustomViewCallback? = null
    private var chosen: ValueCallback<Array<Uri>>? = null
    private var onAnswer: (() -> Unit)? = null
    private var hasFailed = false
    private var isBroken = false
    private var backAt = 0L

    private val chooser = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) {
        chosen?.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(it.resultCode, it.data))
        chosen = null
    }

    private val permission = registerForActivityResult(ActivityResultContracts.RequestPermission()) {
        getPreferences(MODE_PRIVATE).edit().putBoolean(ASKED, true).apply()
        onAnswer?.invoke()
        onAnswer = null
    }

    private val googleWindow = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) {}

    private val network = object : ConnectivityManager.NetworkCallback() {
        override fun onAvailable(network: Network) = runOnUiThread {
            if (hasFailed) {
                retry()
            }
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        installSplashScreen()
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()

        frame = FrameLayout(this)
        start = StartView(this) { retry() }
        createView()
        frame.addView(start, FrameLayout.LayoutParams(MATCH_PARENT, MATCH_PARENT))
        setContentView(frame)
        keepFree()
        hideBars()

        GamePushService.createChannels(this)
        thread { SiteFiles.get(this).refresh() }
        getSystemService(ConnectivityManager::class.java).registerDefaultNetworkCallback(network)

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() = goBack()
        })

        crashes.removeAll { it < SystemClock.elapsedRealtime() - CRASH_TIME }

        if (crashes.size < MAX_CRASHES) {
            view.loadUrl(address(intent) ?: "$game/")
        } else {
            // It would only crash again and again.
            isBroken = true
            start.showBroken()
        }

        if (!WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) {
            Toast.makeText(this, R.string.old_view, Toast.LENGTH_LONG).show()
        }
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun createView() {
        view = WebView(this)
        view.setBackgroundColor(getColor(R.color.background))
        view.overScrollMode = View.OVER_SCROLL_NEVER
        view.isVerticalScrollBarEnabled = false

        view.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            mediaPlaybackRequiresUserGesture = false
            // The game is only for the website, not for the files of the device.
            allowFileAccess = false
            allowContentAccess = false
            mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            setGeolocationEnabled(false)
            setSupportMultipleWindows(false)
            userAgentString += " ${SiteFiles.USER_AGENT}/${BuildConfig.VERSION_CODE}"

            // Google Play has its own rules for payments and updates.
            if (isFromPlay()) {
                userAgentString += " GooglePlay"
            }
        }

        CookieManager.getInstance().setAcceptThirdPartyCookies(view, false)
        WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG)
        view.webViewClient = Client()
        view.webChromeClient = Chrome()
        view.setDownloadListener { address, _, _, _, _ -> download(Uri.parse(address)) }
        bridge = Bridge(this).apply { connect(view) }
        frame.addView(view, 0, FrameLayout.LayoutParams(MATCH_PARENT, MATCH_PARENT))
    }

    /**
     * The camera and the keyboard must not cover the game.
     */
    private fun keepFree() {
        ViewCompat.setOnApplyWindowInsetsListener(frame) { _, insets ->
            val free = insets.getInsets(
                WindowInsetsCompat.Type.displayCutout() or WindowInsetsCompat.Type.ime(),
            )

            (view.layoutParams as ViewGroup.MarginLayoutParams)
                .setMargins(free.left, free.top, free.right, free.bottom)
            view.requestLayout()
            WindowInsetsCompat.CONSUMED
        }
    }

    private fun hideBars() {
        WindowCompat.getInsetsController(window, frame).apply {
            systemBarsBehavior = WindowInsetsControllerCompat.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
            hide(WindowInsetsCompat.Type.systemBars())
        }
    }

    /**
     * Links to the game open in the app.
     */
    private fun address(intent: Intent?): String? = intent?.data?.takeIf { isGame(it) }?.toString()

    private fun isGame(uri: Uri) =
        uri.scheme == game.scheme && uri.host == game.host && uri.port == game.port && uri.userInfo == null

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        address(intent)?.let { view.loadUrl(it) }
    }

    private fun retry() {
        start.showLoading()
        hasFailed = false
        isBroken = false

        if (view.url.isNullOrEmpty()) {
            view.loadUrl("$game/")
        } else {
            view.reload()
        }

        thread { SiteFiles.get(this).refresh() }
    }

    private fun goBack() {
        if (film != null) {
            closeFilm()

            return
        }

        if (hasFailed || isBroken) {
            finish()

            return
        }

        // First close what is open in the game.
        view.evaluateJavascript("!!(window.closeTopLayer && window.closeTopLayer())") { isClosed ->
            when {
                isClosed == "true" -> Unit
                view.canGoBack() -> view.goBack()
                SystemClock.elapsedRealtime() - backAt < LEAVE_TIME -> finish()
                else -> {
                    backAt = SystemClock.elapsedRealtime()
                    Toast.makeText(this, R.string.leave, Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    private fun closeFilm() {
        filmClosed?.onCustomViewHidden()
        frame.removeView(film)
        film = null
        filmClosed = null
        view.visibility = View.VISIBLE
        hideBars()
    }

    /**
     * Other websites open in the browser of the player.
     */
    private fun openOutside(uri: Uri) {
        if (uri.scheme !in OUTSIDE) {
            return
        }

        try {
            startActivity(Intent(Intent.ACTION_VIEW, uri).addCategory(Intent.CATEGORY_BROWSABLE))
        } catch (_: ActivityNotFoundException) {
            // There is no app for it.
        }
    }

    private fun download(uri: Uri) {
        if (!isGame(uri)) {
            openOutside(uri)

            return
        }

        val name = uri.lastPathSegment.orEmpty().replace(Regex("[^\\w.-]"), "-").ifEmpty { "galaxy" }
        val request = DownloadManager.Request(uri)
            .setTitle(name)
            .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)

        if (name.endsWith(".apk")) {
            request.setMimeType("application/vnd.android.package-archive")
        }

        // Some downloads are only for the player.
        CookieManager.getInstance().getCookie(uri.toString())?.let { request.addRequestHeader("Cookie", it) }
        request.setDestinationInExternalFilesDir(this, Environment.DIRECTORY_DOWNLOADS, name)
        runCatching { (getSystemService(Context.DOWNLOAD_SERVICE) as DownloadManager).enqueue(request) }
    }

    private fun isFromPlay() = runCatching {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            packageManager.getInstallSourceInfo(packageName).installingPackageName
        } else {
            @Suppress("DEPRECATION")
            packageManager.getInstallerPackageName(packageName)
        }
    }.getOrNull() == "com.android.vending"

    /**
     * The windows of Google want to know who has opened them.
     */
    fun openResult(intent: Intent) = googleWindow.launch(intent)

    fun wasAsked() = getPreferences(MODE_PRIVATE).getBoolean(ASKED, false)

    fun askForMessages(callback: () -> Unit) {
        onAnswer = callback
        permission.launch(Manifest.permission.POST_NOTIFICATIONS)
    }

    override fun onResume() {
        super.onResume()
        view.onResume()
        hideBars()
    }

    override fun onPause() {
        view.onPause()
        // The login has to survive if the system closes the app.
        CookieManager.getInstance().flush()
        super.onPause()
    }

    override fun onDestroy() {
        runCatching { getSystemService(ConnectivityManager::class.java).unregisterNetworkCallback(network) }
        chosen?.onReceiveValue(null)
        bridge.close()
        frame.removeView(view)
        view.destroy()
        super.onDestroy()
    }

    private inner class Client : WebViewClient() {
        private val files = SiteFiles.get(this@MainActivity)

        override fun shouldInterceptRequest(view: WebView, request: WebResourceRequest): WebResourceResponse? =
            if (request.method == "GET" && isGame(request.url)) files.answer(request.url) else null

        override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
            if (!request.isForMainFrame || isGame(request.url)) {
                return false
            }

            openOutside(request.url)

            return true
        }

        override fun onPageStarted(view: WebView, url: String?, favicon: Bitmap?) {
            hasFailed = false
        }

        override fun onPageCommitVisible(view: WebView, url: String?) {
            if (!hasFailed) {
                start.disappear()
            }
        }

        override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
            if (request.isForMainFrame) {
                hasFailed = true
                start.showOffline()
            }
        }

        override fun onRenderProcessGone(view: WebView, detail: RenderProcessGoneDetail): Boolean {
            // The system needed the memory, so the game starts again.
            crashes += SystemClock.elapsedRealtime()
            recreate()

            return true
        }
    }

    private inner class Chrome : WebChromeClient() {
        override fun onShowFileChooser(
            view: WebView, callback: ValueCallback<Array<Uri>>, params: FileChooserParams,
        ): Boolean {
            chosen?.onReceiveValue(null)
            chosen = callback

            return try {
                chooser.launch(params.createIntent())
                true
            } catch (_: ActivityNotFoundException) {
                chosen = null
                false
            }
        }

        // The game does not need the camera or the microphone.
        override fun onPermissionRequest(request: PermissionRequest) = request.deny()

        override fun onShowCustomView(custom: View, callback: CustomViewCallback) {
            if (film != null) {
                callback.onCustomViewHidden()

                return
            }

            film = custom
            filmClosed = callback
            frame.addView(custom, FrameLayout.LayoutParams(MATCH_PARENT, MATCH_PARENT))
            view.visibility = View.INVISIBLE
        }

        override fun onHideCustomView() {
            if (film != null) {
                closeFilm()
            }
        }

        override fun getDefaultVideoPoster(): Bitmap = Bitmap.createBitmap(1, 1, Bitmap.Config.ARGB_8888)
    }

    private companion object {
        const val CRASH_TIME = 180_000L
        const val MAX_CRASHES = 3
        val crashes = mutableListOf<Long>()

        const val ASKED = "asked"
        const val LEAVE_TIME = 2_500L
        val OUTSIDE = setOf("https", "http", "mailto")
    }
}
