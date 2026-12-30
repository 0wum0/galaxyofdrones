package eu.galaxyofdrones.app

import com.android.billingclient.api.BillingClient
import com.android.billingclient.api.BillingClient.BillingResponseCode
import com.android.billingclient.api.BillingClient.ProductType
import com.android.billingclient.api.BillingClientStateListener
import com.android.billingclient.api.BillingFlowParams
import com.android.billingclient.api.BillingFlowParams.ProductDetailsParams
import com.android.billingclient.api.BillingResult
import com.android.billingclient.api.PendingPurchasesParams
import com.android.billingclient.api.ProductDetails
import com.android.billingclient.api.Purchase
import com.android.billingclient.api.PurchasesUpdatedListener
import com.android.billingclient.api.QueryProductDetailsParams
import com.android.billingclient.api.QueryPurchasesParams
import org.json.JSONArray
import org.json.JSONObject

/**
 * Sells Solarion with Google Play, for example with Google Pay. The app only
 * brings the receipt to the server, which asks Google and gives the Solarion.
 */
class PlayShop(private val activity: MainActivity) : PurchasesUpdatedListener {
    private val products = mutableMapOf<String, ProductDetails>()
    private var onBought: ((Any?, String?) -> Unit)? = null
    private var client: BillingClient? = null

    /**
     * Connect with Google Play if it is there.
     */
    private fun connect(callback: (BillingClient?) -> Unit) {
        val shop = client ?: BillingClient.newBuilder(activity)
            .setListener(this)
            .enablePendingPurchases(PendingPurchasesParams.newBuilder().enableOneTimeProducts().build())
            .enableAutoServiceReconnection()
            .build()
            .also { client = it }

        if (shop.isReady) {
            callback(shop)

            return
        }

        var isAnswered = false

        shop.startConnection(object : BillingClientStateListener {
            override fun onBillingSetupFinished(result: BillingResult) {
                // It comes again after every new connection.
                if (!isAnswered) {
                    isAnswered = true
                    callback(shop.takeIf { result.responseCode == BillingResponseCode.OK })
                }
            }

            override fun onBillingServiceDisconnected() = Unit
        })
    }

    /**
     * Get the prices of Google, they are in the currency of the player.
     */
    fun load(ids: List<String>, answer: (Any?, String?) -> Unit) = connect { shop ->
        if (shop == null || ids.isEmpty()) {
            answer(JSONObject(), null)

            return@connect
        }

        val list = ids.map {
            QueryProductDetailsParams.Product.newBuilder().setProductId(it).setProductType(ProductType.INAPP).build()
        }

        shop.queryProductDetailsAsync(
            QueryProductDetailsParams.newBuilder().setProductList(list).build(),
        ) { _, result ->
            val prices = JSONObject()

            activity.runOnUiThread {
                result.productDetailsList.forEach { product ->
                    product.oneTimePurchaseOfferDetails?.let {
                        products[product.productId] = product
                        prices.put(product.productId, it.formattedPrice)
                    }
                }
                answer(prices, null)
            }
        }
    }

    /**
     * Both names are only random letters for Google, but the server knows them.
     */
    fun buy(id: String, account: String, token: String, answer: (Any?, String?) -> Unit) = connect { shop ->
        activity.runOnUiThread {
            val product = products[id]

            if (shop == null || product == null || onBought != null) {
                answer(null, "NotFoundError")

                return@runOnUiThread
            }

            val item = ProductDetailsParams.newBuilder().setProductDetails(product)

            product.oneTimePurchaseOfferDetails?.offerToken?.let { item.setOfferToken(it) }
            onBought = answer

            val result = shop.launchBillingFlow(activity, BillingFlowParams.newBuilder()
                .setProductDetailsParamsList(listOf(item.build()))
                .setObfuscatedAccountId(account)
                .setObfuscatedProfileId(token)
                .build())

            if (result.responseCode != BillingResponseCode.OK) {
                finish(null, "NotFoundError")
            }
        }
    }

    override fun onPurchasesUpdated(result: BillingResult, purchases: MutableList<Purchase>?) {
        when (result.responseCode) {
            BillingResponseCode.OK -> finish(receipts(purchases.orEmpty()), null)
            BillingResponseCode.USER_CANCELED -> finish(null, "AbortError")
            // The last purchase did not reach the server yet.
            BillingResponseCode.ITEM_ALREADY_OWNED -> open { answer, error -> finish(answer, error) }
            else -> finish(null, "NotFoundError")
        }
    }

    private fun finish(result: Any?, error: String?) = activity.runOnUiThread {
        onBought?.invoke(result, error)
        onBought = null
    }

    /**
     * Get everything which was paid but not delivered, for example because the
     * connection was lost.
     */
    fun open(answer: (Any?, String?) -> Unit) = connect { shop ->
        if (shop == null) {
            answer(JSONArray(), null)

            return@connect
        }

        shop.queryPurchasesAsync(
            QueryPurchasesParams.newBuilder().setProductType(ProductType.INAPP).build(),
        ) { _, purchases -> answer(receipts(purchases), null) }
    }

    private fun receipts(purchases: List<Purchase>) = JSONArray(
        purchases.map {
            JSONObject()
                .put("token", it.purchaseToken)
                // Some players pay in a shop later, then Google tells us again.
                .put("is_paid", it.purchaseState == Purchase.PurchaseState.PURCHASED)
        },
    )

    fun close() {
        client?.endConnection()
        client = null
    }
}
