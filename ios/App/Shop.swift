import StoreKit

/// Sells Solarion in the App Store, for example with Apple Pay. The app only
/// brings the signed receipt to the server, which gives the Solarion.
@MainActor
final class Shop {
    struct Failure: Error {
        let name: String
    }

    private var products: [String: Product] = [:]
    private var updates: Task<Void, Never>?

    /// Parents can allow a purchase later, then Apple tells the app again.
    init(onUpdate: @escaping @MainActor () -> Void) {
        updates = Task {
            for await _ in Transaction.updates {
                onUpdate()
            }
        }
    }

    deinit {
        updates?.cancel()
    }

    /// Get the prices of Apple, they are in the currency of the player.
    func load(_ ids: [String]) async throws -> [String: String] {
        for product in try await Product.products(for: ids) {
            products[product.id] = product
        }

        return products.mapValues(\.displayPrice)
    }

    func buy(_ id: String, token: String) async throws -> [[String: Any]] {
        guard let product = products[id], let token = UUID(uuidString: token) else {
            throw Failure(name: "NotFoundError")
        }

        switch try await product.purchase(options: [.appAccountToken(token)]) {
        case .success(let result): return [receipt(result)]
        case .pending: return [["token": "", "is_paid": false]]
        case .userCancelled: throw Failure(name: "AbortError")
        @unknown default: throw Failure(name: "NotFoundError")
        }
    }

    /// Get everything which was paid but not delivered, for example because the
    /// connection was lost.
    func open() async -> [[String: Any]] {
        var receipts: [[String: Any]] = []

        for await result in Transaction.unfinished {
            receipts.append(receipt(result))
        }

        return receipts
    }

    private func receipt(_ result: VerificationResult<Transaction>) -> [String: Any] {
        ["id": String(result.unsafePayloadValue.id), "token": result.jwsRepresentation, "is_paid": true]
    }

    /// The Solarion is delivered, so the player can buy the same pack again.
    func finish(_ ids: [String]) async {
        for await result in Transaction.unfinished where ids.contains(String(result.unsafePayloadValue.id)) {
            await result.unsafePayloadValue.finish()
        }
    }
}
