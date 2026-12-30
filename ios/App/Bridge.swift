import Photos
import UIKit
import WebKit

/// Lets the website share, save films, sell and show messages. Only pages of
/// the own address can use it.
@MainActor
final class Bridge: NSObject, WKScriptMessageHandler {
    static let name = "galaxy"
    private static let maxSize = 200 * 1024 * 1024

    /// The website uses the same object in the app for Android.
    static let script = """
        if (location.origin === '\(origin(of: App.game))') {
            window.GalaxyBridge = {
                postMessage: text => window.webkit.messageHandlers.\(name).postMessage(text)
            };
            window.GALAXY_FILES = '\(SiteFiles.scheme)://site';
        }
        """

    private unowned let controller: GameController
    private let folder = FileManager.default.temporaryDirectory.appendingPathComponent("shared")
    private var file: URL?
    private var type = ""
    private lazy var ads = Ads(controller: controller)
    private lazy var center = GameCenter(controller: controller)
    private lazy var shop = Shop { [weak self] in
        self?.controller.run("window.dispatchEvent(new Event('shop-update'))")
    }
    private var push: Push { (UIApplication.shared.delegate as! AppDelegate).push }

    init(controller: GameController) {
        self.controller = controller
    }

    private static func origin(of url: URL) -> String {
        "\(url.scheme!)://\(url.host!)" + (url.port.map { ":\($0)" } ?? "")
    }

    func userContentController(_ content: WKUserContentController, didReceive message: WKScriptMessage) {
        guard message.frameInfo.isMainFrame, let url = message.webView?.url, App.isGame(url),
              let data = Self.parse(message.body), let action = data["action"] as? String else {
            return
        }

        Task {
            var answer: [String: Any] = ["id": data["id"] ?? 0, "result": NSNull()]

            do {
                answer["result"] = try await run(action, data) ?? NSNull()
            } catch {
                answer["error"] = (error as? Shop.Failure)?.name ?? "UnknownError"
            }

            reply(answer)
        }
    }

    static func parse(_ body: Any) -> [String: Any]? {
        (body as? String).flatMap { try? JSONSerialization.jsonObject(with: Data($0.utf8)) as? [String: Any] }
    }

    private func reply(_ answer: [String: Any]) {
        guard let json = try? JSONSerialization.data(withJSONObject: answer) else {
            return
        }

        controller.call("window.GalaxyBridge && window.GalaxyBridge.onmessage({ data })",
                        ["data": String(decoding: json, as: UTF8.self)])
    }

    private func run(_ action: String, _ data: [String: Any]) async throws -> Any? {
        switch action {
        case "share": share([data["text"] as? String ?? ""], title: data["title"] as? String)
        case "share-file":
            let text = data["text"] as? String ?? ""

            share([try current()] + (text.isEmpty ? [] : [text]), title: nil)
        case "file-start": try start(data["name"] as? String ?? "", data["type"] as? String ?? "")
        case "file-part": try append(data["data"] as? String ?? "")
        case "file-save": try await save()
        case "push-permission": return await push.permission()
        case "push-request": return await push.request()
        case "push-subscription": return push.subscription()
        case "push-subscribe":
            let subscription = await withCheckedContinuation { continuation in
                push.subscribe { continuation.resume(returning: $0) }
            }

            guard let subscription else {
                throw Shop.Failure(name: "AbortError")
            }

            return subscription
        case "push-unsubscribe": push.unsubscribe()
        case "shop-products": return try await shop.load(data["products"] as? [String] ?? [])
        case "shop-buy": return try await shop.buy(data["product"] as? String ?? "", token: data["token"] as? String ?? "")
        case "shop-open": return await shop.open()
        case "shop-finish": await shop.finish(data["ids"] as? [String] ?? [])
        case "ad-show":
            return await ads.show(unit: data["unit"] as? String ?? "", isTest: data["is_test"] as? Bool ?? false)
        case "ad-privacy": return await ads.showPrivacy()
        case "games-state": return await center.load()
        case "games-connect": return await center.connect()
        case "games-sync": center.sync(data)
        case "games-achievements": try center.show(.achievements)
        case "games-scores": try center.show(.leaderboards)
        default: throw Shop.Failure(name: "NotSupportedError")
        }

        return nil
    }

    // MARK: - Files

    private func current() throws -> URL {
        guard let file else {
            throw Shop.Failure(name: "NotFoundError")
        }

        return file
    }

    func share(_ items: [Any], title: String?) {
        let window = UIActivityViewController(activityItems: items, applicationActivities: nil)

        if let title, !title.isEmpty {
            window.setValue(title, forKey: "subject")
        }

        // An iPad shows it next to something.
        window.popoverPresentationController?.sourceView = controller.view
        window.popoverPresentationController?.sourceRect = CGRect(
            x: controller.view.bounds.midX, y: controller.view.bounds.midY, width: 0, height: 0
        )
        window.popoverPresentationController?.permittedArrowDirections = []
        controller.present(window, animated: true)
    }

    private func start(_ name: String, _ mime: String) throws {
        let safe = String(name.replacingOccurrences(of: "[^\\w.-]", with: "-", options: .regularExpression)
            .trimmingCharacters(in: CharacterSet(charactersIn: ".-")).suffix(80))

        type = mime.split(separator: ";").first?.lowercased() ?? ""

        // The website only sends films and pictures.
        guard !safe.isEmpty, type.hasPrefix("video/") || type.hasPrefix("image/") else {
            throw Shop.Failure(name: "NotSupportedError")
        }

        try? FileManager.default.removeItem(at: folder)
        try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)

        let target = folder.appendingPathComponent(safe)

        try Data().write(to: target)
        file = target
    }

    private func append(_ text: String) throws {
        guard let bytes = Data(base64Encoded: text) else {
            throw Shop.Failure(name: "DataError")
        }

        let handle = try FileHandle(forWritingTo: current())

        defer { try? handle.close() }

        guard try handle.seekToEnd() + UInt64(bytes.count) <= Self.maxSize else {
            throw Shop.Failure(name: "QuotaExceededError")
        }

        try handle.write(contentsOf: bytes)
    }

    /// Put the film into the photos. If it does not work, the player chooses
    /// the place.
    private func save() async throws {
        let source = try current()
        let kind: PHAssetResourceType = type.hasPrefix("video/") ? .video : .photo

        guard await PHPhotoLibrary.requestAuthorization(for: .addOnly) == .authorized,
              (try? await PHPhotoLibrary.shared().performChanges({
                  PHAssetCreationRequest.forAsset().addResource(with: kind, fileURL: source, options: nil)
              })) != nil else {
            share([source], title: nil)

            return
        }

        controller.showNotice(App.text("saved"))
    }
}
