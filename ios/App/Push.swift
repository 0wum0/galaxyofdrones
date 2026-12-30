import UIKit
import UserNotifications

/// The messages of the game. Apple gives this device an address, and the
/// server sends the messages there.
final class Push: NSObject, UNUserNotificationCenterDelegate {
    private static let key = "push-address"
    private var waiting: [([String: String]?) -> Void] = []

    /// An app from Xcode gets its messages from another server of Apple.
    private var server: String {
        #if DEBUG
        "https://api.sandbox.push.apple.com/3/device/"
        #else
        "https://api.push.apple.com/3/device/"
        #endif
    }

    /// The same words as in a browser.
    func permission() async -> String {
        switch await UNUserNotificationCenter.current().notificationSettings().authorizationStatus {
        case .notDetermined: "default"
        case .denied: "denied"
        default: "granted"
        }
    }

    func request() async -> String {
        _ = try? await UNUserNotificationCenter.current().requestAuthorization(options: [.alert, .sound, .badge])

        return await permission()
    }

    func subscription() -> [String: String]? {
        UserDefaults.standard.string(forKey: Self.key).map { ["endpoint": $0] }
    }

    func subscribe(_ callback: @escaping ([String: String]?) -> Void) {
        waiting.append(callback)
        UIApplication.shared.registerForRemoteNotifications()
    }

    func finish(_ token: Data?) {
        if let token {
            let address = server + token.map { String(format: "%02x", $0) }.joined()

            UserDefaults.standard.set(address, forKey: Self.key)
        }

        waiting.forEach { $0(token == nil ? nil : subscription()) }
        waiting = []
    }

    func unsubscribe() {
        UserDefaults.standard.removeObject(forKey: Self.key)
        UIApplication.shared.unregisterForRemoteNotifications()
    }

    /// The player also wants to see it while the game is open.
    func userNotificationCenter(
        _ center: UNUserNotificationCenter, willPresent notification: UNNotification
    ) async -> UNNotificationPresentationOptions {
        [.banner, .list, .sound]
    }
}
