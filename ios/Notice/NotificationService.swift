import UniformTypeIdentifiers
import UserNotifications

/// Puts the picture into a message of the game.
final class NotificationService: UNNotificationServiceExtension {
    private var handler: ((UNNotificationContent) -> Void)?
    private var content: UNMutableNotificationContent?

    override func didReceive(
        _ request: UNNotificationRequest, withContentHandler handler: @escaping (UNNotificationContent) -> Void
    ) {
        self.handler = handler
        content = request.content.mutableCopy() as? UNMutableNotificationContent

        guard let text = content?.userInfo["image"] as? String, let url = URL(string: text), url.scheme == "https" else {
            finish()

            return
        }

        URLSession.shared.downloadTask(with: url) { file, response, _ in
            if let file, (response as? HTTPURLResponse)?.statusCode == 200 {
                let type = response?.mimeType.flatMap { UTType(mimeType: $0) } ?? .jpeg
                let target = FileManager.default.temporaryDirectory
                    .appendingPathComponent(UUID().uuidString).appendingPathExtension(for: type)

                try? FileManager.default.moveItem(at: file, to: target)

                if let picture = try? UNNotificationAttachment(identifier: "image", url: target) {
                    self.content?.attachments = [picture]
                }
            }

            self.finish()
        }.resume()
    }

    /// The system does not wait any longer.
    override func serviceExtensionTimeWillExpire() {
        finish()
    }

    private func finish() {
        if let content {
            handler?(content)
        }

        handler = nil
    }
}
