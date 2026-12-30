package eu.galaxyofdrones.app

import com.google.android.libraries.ads.mobile.sdk.MobileAds
import com.google.android.libraries.ads.mobile.sdk.common.AdLoadCallback
import com.google.android.libraries.ads.mobile.sdk.common.AdRequest
import com.google.android.libraries.ads.mobile.sdk.common.FullScreenContentError
import com.google.android.libraries.ads.mobile.sdk.common.LoadAdError
import com.google.android.libraries.ads.mobile.sdk.initialization.InitializationConfig
import com.google.android.libraries.ads.mobile.sdk.rewarded.RewardedAd
import com.google.android.libraries.ads.mobile.sdk.rewarded.RewardedAdEventCallback
import com.google.android.ump.ConsentInformation.PrivacyOptionsRequirementStatus
import com.google.android.ump.ConsentRequestParameters
import com.google.android.ump.UserMessagingPlatform
import kotlin.concurrent.thread

/**
 * The ads of Google, which a player only sees if they want the reward. Nothing
 * of it starts before the first click, and Google asks for the consent.
 */
class PlayAds(private val activity: MainActivity) {
    private var startedApp: String? = null

    /**
     * The result is "viewed", "dismissed" or "unavailable".
     */
    fun show(app: String, unit: String, isTest: Boolean, answer: (String) -> Unit) {
        // The answer is only allowed once.
        var isAnswered = false
        val finish = { result: String ->
            activity.runOnUiThread {
                if (!isAnswered) {
                    isAnswered = true
                    answer(result)
                }
            }
        }

        // The test ads of Google have no form.
        askForConsent(app, isTest) { isAllowed ->
            if (isAllowed) {
                start(app) { load(unit, finish) }
            } else {
                finish("unavailable")
            }
        }
    }

    private fun askForConsent(app: String, isTest: Boolean, callback: (Boolean) -> Unit) {
        if (isTest) {
            callback(true)

            return
        }

        val information = UserMessagingPlatform.getConsentInformation(activity)
        val parameters = ConsentRequestParameters.Builder().setAdMobAppId(app).build()

        information.requestConsentInfoUpdate(activity, parameters, {
            UserMessagingPlatform.loadAndShowConsentFormIfRequired(activity) {
                callback(information.canRequestAds())
            }
        }, { callback(information.canRequestAds()) })
    }

    private fun start(app: String, callback: () -> Unit) {
        if (startedApp != null) {
            callback()

            return
        }

        thread {
            runCatching {
                MobileAds.initialize(activity.applicationContext, InitializationConfig.Builder(app).build())
            }.onSuccess { startedApp = app }
            activity.runOnUiThread(callback)
        }
    }

    private fun load(unit: String, finish: (String) -> Unit) {
        if (startedApp == null) {
            finish("unavailable")

            return
        }

        RewardedAd.load(AdRequest.Builder(unit).build(), object : AdLoadCallback<RewardedAd> {
            override fun onAdLoaded(ad: RewardedAd) = activity.runOnUiThread { present(ad, finish) }

            override fun onAdFailedToLoad(adError: LoadAdError) = finish("unavailable")
        })
    }

    private fun present(ad: RewardedAd, finish: (String) -> Unit) {
        var result = "dismissed"

        if (activity.isFinishing || activity.isDestroyed) {
            return
        }

        ad.adEventCallback = object : RewardedAdEventCallback {
            override fun onAdDismissedFullScreenContent() = finish(result)

            override fun onAdFailedToShowFullScreenContent(fullScreenContentError: FullScreenContentError) =
                finish("unavailable")
        }
        ad.show(activity) { result = "viewed" }
    }

    /**
     * The player wants to change the consent.
     */
    fun showPrivacy(app: String, answer: (Boolean) -> Unit) {
        val information = UserMessagingPlatform.getConsentInformation(activity)
        val parameters = ConsentRequestParameters.Builder().setAdMobAppId(app).build()

        information.requestConsentInfoUpdate(activity, parameters, {
            if (information.privacyOptionsRequirementStatus == PrivacyOptionsRequirementStatus.REQUIRED) {
                UserMessagingPlatform.showPrivacyOptionsForm(activity) { answer(it == null) }
            } else {
                answer(false)
            }
        }, { answer(false) })
    }
}
