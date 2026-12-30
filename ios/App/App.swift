import AVFoundation
import UIKit

enum App {
    static let info = Bundle.main.infoDictionary ?? [:]
    static let game = URL(string: info["GameURL"] as? String ?? "https://galaxyofdrones.eu")!
    static let build = Int(info["CFBundleVersion"] as? String ?? "") ?? 2
    static let background = UIColor(named: "Background")!

    static func text(_ key: String) -> String {
        NSLocalizedString(key, comment: "")
    }

    static func isGame(_ url: URL) -> Bool {
        url.scheme == game.scheme && url.host == game.host && url.port == game.port && url.user == nil
    }
}

@main
final class AppDelegate: UIResponder, UIApplicationDelegate {
    let push = Push()

    func application(
        _ application: UIApplication, didFinishLaunchingWithOptions options: [UIApplication.LaunchOptionsKey: Any]?
    ) -> Bool {
        UNUserNotificationCenter.current().delegate = push
        // The game is also heard if the phone is silent, together with the own music.
        try? AVAudioSession.sharedInstance().setCategory(.playback, options: .mixWithOthers)

        return true
    }

    func application(
        _ application: UIApplication, configurationForConnecting session: UISceneSession,
        options: UIScene.ConnectionOptions
    ) -> UISceneConfiguration {
        let configuration = UISceneConfiguration(name: nil, sessionRole: session.role)

        configuration.delegateClass = SceneDelegate.self

        return configuration
    }

    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken token: Data) {
        push.finish(token)
    }

    func application(_ application: UIApplication, didFailToRegisterForRemoteNotificationsWithError error: Error) {
        push.finish(nil)
    }
}

final class SceneDelegate: UIResponder, UIWindowSceneDelegate {
    var window: UIWindow?

    func scene(_ scene: UIScene, willConnectTo session: UISceneSession, options: UIScene.ConnectionOptions) {
        guard let scene = scene as? UIWindowScene else {
            return
        }

        // A link to the game or a message opens the app.
        let link = options.userActivities.first?.webpageURL
        let window = UIWindow(windowScene: scene)

        window.backgroundColor = App.background
        window.overrideUserInterfaceStyle = .dark
        window.rootViewController = GameController(start: link)
        window.makeKeyAndVisible()
        self.window = window
    }

    func scene(_ scene: UIScene, continue activity: NSUserActivity) {
        if let link = activity.webpageURL {
            (window?.rootViewController as? GameController)?.open(link)
        }
    }

    func sceneDidBecomeActive(_ scene: UIScene) {
        UNUserNotificationCenter.current().setBadgeCount(0) { _ in }
    }
}
