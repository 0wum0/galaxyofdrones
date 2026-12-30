import GameKit

/// Shows the achievements and scores of the player in Game Center. The server
/// knows them, the app only passes them on.
@MainActor
final class GameCenter: NSObject, @preconcurrency GKGameCenterControllerDelegate {
    private unowned let controller: UIViewController
    private var isStarted = false
    private var login: UIViewController?
    private var waiting: [CheckedContinuation<Void, Never>] = []

    init(controller: UIViewController) {
        self.controller = controller
    }

    private var state: [String: Any] {
        ["is_configured": true, "is_connected": GKLocalPlayer.local.isAuthenticated]
    }

    /// Apple calls the handler again whenever something changes.
    private func start() async {
        guard !isStarted else {
            return
        }

        isStarted = true

        await withCheckedContinuation { continuation in
            waiting.append(continuation)
            GKLocalPlayer.local.authenticateHandler = { login, _ in
                self.login = login
                self.waiting.forEach { $0.resume() }
                self.waiting = []
            }
        }
    }

    func load() async -> [String: Any] {
        await start()

        return state
    }

    func connect() async -> [String: Any] {
        await start()

        if !GKLocalPlayer.local.isAuthenticated, let login {
            await withCheckedContinuation { continuation in
                waiting.append(continuation)
                controller.present(login, animated: true)
            }
        }

        return state
    }

    /// Apple ignores what it already knows.
    func sync(_ data: [String: Any]) {
        guard GKLocalPlayer.local.isAuthenticated else {
            return
        }

        let achievements = (data["achievements"] as? [String] ?? []).map { id in
            let achievement = GKAchievement(identifier: id)

            achievement.percentComplete = 100
            achievement.showsCompletionBanner = true

            return achievement
        }

        if !achievements.isEmpty {
            GKAchievement.report(achievements)
        }

        for (board, score) in data["scores"] as? [String: Int] ?? [:] {
            GKLeaderboard.submitScore(score, context: 0, player: GKLocalPlayer.local, leaderboardIDs: [board]) { _ in }
        }
    }

    func show(_ state: GKGameCenterViewControllerState) throws {
        guard GKLocalPlayer.local.isAuthenticated else {
            throw Shop.Failure(name: "NotAllowedError")
        }

        let window = GKGameCenterViewController(state: state)

        window.gameCenterDelegate = self
        controller.present(window, animated: true)
    }

    func gameCenterViewControllerDidFinish(_ window: GKGameCenterViewController) {
        window.dismiss(animated: true)
    }
}
