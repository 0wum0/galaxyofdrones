import Network
import SafariServices
import UIKit
import WebKit

/// The game. The website is the same as in a browser, but its files are already
/// in the app and the galaxy is painted by the graphics card.
final class GameController: UIViewController {
    private static let crashTime: TimeInterval = 180
    private static let maxCrashes = 3

    let files = SiteFiles()
    private(set) var game: WKWebView!
    private(set) lazy var start = StartView { [weak self] in self?.retry() }
    private lazy var bridge = Bridge(controller: self)
    private let network = NWPathMonitor()
    private var link: URL?
    private var hasFailed = false
    private var crashes: [Date] = []
    private var downloads: [ObjectIdentifier: URL] = [:]

    init(start link: URL?) {
        self.link = link
        super.init(nibName: nil, bundle: nil)
    }

    @available(*, unavailable)
    required init?(coder: NSCoder) {
        fatalError()
    }

    override var prefersStatusBarHidden: Bool { true }
    override var prefersHomeIndicatorAutoHidden: Bool { true }
    override var preferredScreenEdgesDeferringSystemGestures: UIRectEdge { .bottom }

    override func viewDidLoad() {
        super.viewDidLoad()
        view.backgroundColor = App.background
        createView()

        start.frame = view.bounds
        start.autoresizingMask = [.flexibleWidth, .flexibleHeight]
        view.addSubview(start)

        game.load(URLRequest(url: link.flatMap { App.isGame($0) ? $0 : nil } ?? App.game))
        Task { await files.refresh() }

        network.pathUpdateHandler = { [weak self] path in
            guard path.status == .satisfied else {
                return
            }

            DispatchQueue.main.async {
                if self?.hasFailed == true {
                    self?.retry()
                }
            }
        }
        network.start(queue: .global(qos: .utility))
    }

    private func createView() {
        let configuration = WKWebViewConfiguration()

        configuration.setURLSchemeHandler(files, forURLScheme: SiteFiles.scheme)
        configuration.allowsInlineMediaPlayback = true
        configuration.mediaTypesRequiringUserActionForPlayback = []
        configuration.applicationNameForUserAgent = "Mobile/15E148 Safari/604.1 \(SiteFiles.agent)"
        configuration.userContentController.add(bridge, name: Bridge.name)
        configuration.userContentController.addUserScript(
            WKUserScript(source: Bridge.script, injectionTime: .atDocumentStart, forMainFrameOnly: true)
        )

        game = WKWebView(frame: view.bounds, configuration: configuration)
        game.isOpaque = false
        game.backgroundColor = App.background
        game.underPageBackgroundColor = App.background
        game.scrollView.bounces = false
        game.scrollView.contentInsetAdjustmentBehavior = .never
        game.navigationDelegate = self
        game.uiDelegate = self
        game.translatesAutoresizingMaskIntoConstraints = false
        #if DEBUG
        if #available(iOS 16.4, *) {
            game.isInspectable = true
        }
        #endif
        view.addSubview(game)

        // The camera and the rounded corners must not cover the game.
        let free = view.safeAreaLayoutGuide

        NSLayoutConstraint.activate([
            game.topAnchor.constraint(equalTo: free.topAnchor),
            game.leadingAnchor.constraint(equalTo: free.leadingAnchor),
            game.trailingAnchor.constraint(equalTo: free.trailingAnchor),
            game.bottomAnchor.constraint(equalTo: free.bottomAnchor),
        ])

        // The same as the back button of Android.
        let back = UIScreenEdgePanGestureRecognizer(target: self, action: #selector(swipeBack))

        back.edges = .left
        view.addGestureRecognizer(back)
        game.scrollView.panGestureRecognizer.require(toFail: back)
    }

    @objc private func swipeBack(_ gesture: UIScreenEdgePanGestureRecognizer) {
        guard gesture.state == .ended, gesture.translation(in: view).x > 60 else {
            return
        }

        // First close what is open in the game.
        game.evaluateJavaScript("!!(window.closeTopLayer && window.closeTopLayer())") { [weak self] isClosed, _ in
            if isClosed as? Bool != true, self?.game.canGoBack == true {
                self?.game.goBack()
            }
        }
    }

    func open(_ url: URL) {
        if App.isGame(url) {
            game.load(URLRequest(url: url))
        }
    }

    func run(_ script: String) {
        game.evaluateJavaScript(script)
    }

    func call(_ script: String, _ arguments: [String: Any]) {
        game.callAsyncJavaScript(script, arguments: arguments, in: nil, in: .page)
    }

    private func retry() {
        start.showLoading()
        hasFailed = false
        crashes = []
        game.load(URLRequest(url: game.url ?? App.game))
        Task { await files.refresh() }
    }

    /// Other websites open next to the game, everything else in its own app.
    private func openOutside(_ url: URL) {
        if ["http", "https"].contains(url.scheme) {
            present(SFSafariViewController(url: url), animated: true)
        } else if ["mailto", "tel", "itms-apps"].contains(url.scheme) {
            UIApplication.shared.open(url)
        }
    }

    func showNotice(_ text: String) {
        let window = UIAlertController(title: nil, message: text, preferredStyle: .alert)

        present(window, animated: true) {
            DispatchQueue.main.asyncAfter(deadline: .now() + 2) { window.dismiss(animated: true) }
        }
    }

    private func fail(_ error: Error) {
        // The page was only replaced by another one, or it became a download.
        if (error as NSError).code == NSURLErrorCancelled || (error as NSError).domain == "WebKitErrorDomain" {
            return
        }

        hasFailed = true
        start.showOffline()
    }
}

extension GameController: WKNavigationDelegate {
    func webView(
        _ webView: WKWebView, decidePolicyFor action: WKNavigationAction,
        decisionHandler: @escaping (WKNavigationActionPolicy) -> Void
    ) {
        guard let url = action.request.url else {
            decisionHandler(.cancel)

            return
        }

        if action.shouldPerformDownload {
            decisionHandler(.download)
        } else if action.targetFrame?.isMainFrame == false || App.isGame(url) || url.scheme == "about" {
            decisionHandler(.allow)
        } else {
            decisionHandler(.cancel)
            openOutside(url)
        }
    }

    func webView(
        _ webView: WKWebView, decidePolicyFor response: WKNavigationResponse,
        decisionHandler: @escaping (WKNavigationResponsePolicy) -> Void
    ) {
        let isFile = (response.response as? HTTPURLResponse)?
            .value(forHTTPHeaderField: "Content-Disposition")?.hasPrefix("attachment") == true

        decisionHandler(isFile || !response.canShowMIMEType ? .download : .allow)
    }

    func webView(_ webView: WKWebView, navigationAction: WKNavigationAction, didBecome download: WKDownload) {
        download.delegate = self
    }

    func webView(_ webView: WKWebView, navigationResponse: WKNavigationResponse, didBecome download: WKDownload) {
        download.delegate = self
    }

    func webView(_ webView: WKWebView, didStartProvisionalNavigation navigation: WKNavigation!) {
        hasFailed = false
    }

    func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) {
        if !hasFailed {
            start.disappear()
        }
    }

    func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) {
        fail(error)
    }

    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) {
        fail(error)
    }

    /// The system needed the memory, so the game starts again.
    func webViewWebContentProcessDidTerminate(_ webView: WKWebView) {
        crashes = crashes.filter { $0.timeIntervalSinceNow > -Self.crashTime } + [Date()]

        if crashes.count < Self.maxCrashes {
            start.showLoading()
            webView.reload()
        } else {
            // It would only crash again and again.
            start.showBroken()
        }
    }
}

extension GameController: WKUIDelegate {
    /// Links for a new window.
    func webView(
        _ webView: WKWebView, createWebViewWith configuration: WKWebViewConfiguration,
        for action: WKNavigationAction, windowFeatures: WKWindowFeatures
    ) -> WKWebView? {
        if let url = action.request.url {
            App.isGame(url) ? open(url) : openOutside(url)
        }

        return nil
    }

    func webView(
        _ webView: WKWebView, runJavaScriptAlertPanelWithMessage message: String,
        initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping () -> Void
    ) {
        ask(message, buttons: [("ok", .default, completionHandler)], otherwise: completionHandler)
    }

    func webView(
        _ webView: WKWebView, runJavaScriptConfirmPanelWithMessage message: String,
        initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (Bool) -> Void
    ) {
        ask(message, buttons: [
            ("cancel", .cancel, { completionHandler(false) }), ("ok", .default, { completionHandler(true) }),
        ], otherwise: { completionHandler(false) })
    }

    private func ask(
        _ message: String, buttons: [(String, UIAlertAction.Style, () -> Void)], otherwise: () -> Void
    ) {
        // The page waits until there is an answer.
        guard presentedViewController == nil else {
            otherwise()

            return
        }

        let window = UIAlertController(title: nil, message: message, preferredStyle: .alert)

        for (name, style, action) in buttons {
            window.addAction(UIAlertAction(title: App.text(name), style: style) { _ in action() })
        }

        present(window, animated: true)
    }

    /// The game does not need the camera or the microphone.
    func webView(
        _ webView: WKWebView, requestMediaCapturePermissionFor origin: WKSecurityOrigin,
        initiatedByFrame frame: WKFrameInfo, type: WKMediaCaptureType,
        decisionHandler: @escaping (WKPermissionDecision) -> Void
    ) {
        decisionHandler(.deny)
    }
}

extension GameController: WKDownloadDelegate {
    func download(
        _ download: WKDownload, decideDestinationUsing response: URLResponse, suggestedFilename name: String,
        completionHandler: @escaping (URL?) -> Void
    ) {
        let folder = FileManager.default.temporaryDirectory.appendingPathComponent(UUID().uuidString)
        let target = folder.appendingPathComponent(name)

        try? FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
        downloads[ObjectIdentifier(download)] = target
        completionHandler(target)
    }

    /// The player decides where the file belongs.
    func downloadDidFinish(_ download: WKDownload) {
        if let file = downloads.removeValue(forKey: ObjectIdentifier(download)) {
            bridge.share([file], title: nil)
        }
    }

    func download(_ download: WKDownload, didFailWithError error: Error, resumeData: Data?) {
        downloads.removeValue(forKey: ObjectIdentifier(download))
    }
}
