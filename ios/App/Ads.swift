import AppTrackingTransparency
import GoogleMobileAds
import UserMessagingPlatform

/// The ads of Google, which a player only sees if they want the reward. Nothing
/// of it starts before the first click, and Google asks for the consent.
@MainActor
final class Ads: NSObject, FullScreenContentDelegate {
    private unowned let controller: UIViewController
    private var isStarted = false
    private var ad: RewardedAd?
    private var result = "dismissed"
    private var closed: CheckedContinuation<String, Never>?

    init(controller: UIViewController) {
        self.controller = controller
    }

    /// The result is "viewed", "dismissed" or "unavailable".
    func show(unit: String, isTest: Bool) async -> String {
        guard ad == nil else {
            return "unavailable"
        }

        // The test ads of Google have no form.
        if !isTest {
            guard await askForConsent() else {
                return "unavailable"
            }

            // Apple wants its own question before anything is shared.
            if ATTrackingManager.trackingAuthorizationStatus == .notDetermined {
                _ = await ATTrackingManager.requestTrackingAuthorization()
            }
        }

        if !isStarted {
            _ = await MobileAds.shared.start()
            isStarted = true
        }

        guard let ad = try? await RewardedAd.load(with: unit, request: Request()) else {
            return "unavailable"
        }

        self.ad = ad
        result = "dismissed"
        ad.fullScreenContentDelegate = self

        return await withCheckedContinuation { continuation in
            closed = continuation
            ad.present(from: controller) { self.result = "viewed" }
        }
    }

    private func askForConsent() async -> Bool {
        let information = ConsentInformation.shared

        if (try? await information.requestConsentInfoUpdate(with: RequestParameters())) != nil {
            try? await ConsentForm.loadAndPresentIfRequired(from: controller)
        }

        return information.canRequestAds
    }

    /// The player wants to change the consent.
    func showPrivacy() async -> Bool {
        let information = ConsentInformation.shared

        guard (try? await information.requestConsentInfoUpdate(with: RequestParameters())) != nil,
              information.privacyOptionsRequirementStatus == .required else {
            return false
        }

        return (try? await ConsentForm.presentPrivacyOptionsForm(from: controller)) != nil
    }

    private func finish(_ result: String) {
        closed?.resume(returning: result)
        closed = nil
        ad = nil
    }

    func adDidDismissFullScreenContent(_ ad: FullScreenPresentingAd) {
        finish(result)
    }

    func ad(_ ad: FullScreenPresentingAd, didFailToPresentFullScreenContentWithError error: Error) {
        finish("unavailable")
    }
}
