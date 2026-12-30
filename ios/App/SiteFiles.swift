import CryptoKit
import WebKit

/// Gives the pictures, films, styles and scripts of the website from the app,
/// so the server does not have to send them. If a file has changed since the
/// app was built, it is loaded once and kept.
final class SiteFiles: NSObject, WKURLSchemeHandler {
    /// The website uses galaxy://site/images/... for this app.
    static let scheme = "galaxy"
    static let agent = "GalaxyOfDronesApp/\(App.build) AppStore"

    private static let path = try! NSRegularExpression(pattern: "^(css|fonts|images|js|videos|voice)/[\\w./-]+$")
    private static let types = [
        "css": "text/css", "js": "text/javascript", "json": "application/json",
        "png": "image/png", "jpg": "image/jpeg", "webp": "image/webp",
        "gif": "image/gif", "svg": "image/svg+xml", "ico": "image/x-icon",
        "woff": "font/woff", "woff2": "font/woff2", "ttf": "font/ttf",
        "mp3": "audio/mpeg", "m4a": "audio/mp4", "ogg": "audio/ogg",
        "mp4": "video/mp4", "webm": "video/webm",
    ]

    private let bundled: [String: String]
    private let site: URL
    private let folder: URL
    private let list: URL
    private let session: URLSession
    private let game: URL
    private let lock = NSLock()
    private var current: [String: String] = [:]
    private var loading: [String: Task<Data, Error>] = [:]
    /// Only used on the main thread.
    private var active: [ObjectIdentifier: Task<Void, Never>] = [:]

    init(game: URL = App.game, session: URLSession? = nil, folder: URL? = nil) {
        let bundle = Bundle.main.url(forResource: "Site", withExtension: nil)!
        let support = folder ?? FileManager.default
            .urls(for: .applicationSupportDirectory, in: .userDomainMask)[0].appendingPathComponent("site")
        let configuration = URLSessionConfiguration.ephemeral

        configuration.timeoutIntervalForRequest = 20
        configuration.httpAdditionalHeaders = ["User-Agent": Self.agent]
        self.game = game
        self.session = session ?? URLSession(configuration: configuration)
        self.folder = support
        site = bundle.appendingPathComponent("site")
        list = support.appendingPathComponent("files.json")
        bundled = Self.parse(try? Data(contentsOf: bundle.appendingPathComponent("files.json"))) ?? [:]
        super.init()

        try? FileManager.default.createDirectory(at: support, withIntermediateDirectories: true)
        // It can be loaded again, so it does not belong to the backup.
        var values = URLResourceValues()
        var target = support

        values.isExcludedFromBackup = true
        try? target.setResourceValues(values)
        current = Self.parse(try? Data(contentsOf: list)) ?? [:]
    }

    private static func parse(_ data: Data?) -> [String: String]? {
        data.flatMap { try? JSONDecoder().decode([String: String].self, from: $0) }
    }

    /// Ask the website which files are new. It only answers with the list if it
    /// has changed.
    func refresh() async {
        let state = list.appendingPathExtension("etag")
        var request = URLRequest(url: game.appendingPathComponent("android/files.json"))

        if FileManager.default.fileExists(atPath: list.path), let tag = try? String(contentsOf: state, encoding: .utf8) {
            request.setValue(tag, forHTTPHeaderField: "If-None-Match")
        }

        guard let (data, response) = try? await session.data(for: request),
              let answer = response as? HTTPURLResponse, answer.statusCode == 200,
              let files = Self.parse(data) else {
            return
        }

        lock.withLock { current = files }
        try? FileManager.default.removeItem(at: state)
        try? data.write(to: list, options: .atomic)
        try? answer.value(forHTTPHeaderField: "ETag")?.write(to: state, atomically: true, encoding: .utf8)
        clean(keeping: Set(files.values))
    }

    private func clean(keeping hashes: Set<String>) {
        let files = (try? FileManager.default.contentsOfDirectory(at: folder, includingPropertiesForKeys: nil)) ?? []

        for file in files where Self.isHash(file.lastPathComponent) && !hashes.contains(file.lastPathComponent) {
            try? FileManager.default.removeItem(at: file)
        }
    }

    private static func isHash(_ text: String) -> Bool {
        text.count == 32 && text.allSatisfy { $0.isHexDigit && !$0.isUppercase }
    }

    private static func md5(_ data: Data) -> String {
        Insecure.MD5.hash(data: data).map { String(format: "%02x", $0) }.joined()
    }

    /// Get the type of a file, or nothing if it does not belong to the app.
    static func type(of path: String) -> String? {
        let range = NSRange(path.startIndex..., in: path)

        guard Self.path.firstMatch(in: path, range: range) != nil, !path.contains("..") else {
            return nil
        }

        return types[(path as NSString).pathExtension]
    }

    /// Get a file from the app, from the last download or from the website.
    func read(_ path: String, version: String? = nil) async throws -> Data {
        let own = bundled[path]
        // The page already knows the newest version of some files.
        let hash = version.flatMap { Self.isHash($0) ? $0 : nil } ?? lock.withLock { current[path] } ?? own

        if hash != nil, hash == own {
            return try Data(contentsOf: site.appendingPathComponent(path), options: .mappedIfSafe)
        }

        let key = hash ?? path
        let file = hash.map { folder.appendingPathComponent($0) }

        if let file, let data = try? Data(contentsOf: file, options: .mappedIfSafe) {
            return data
        }

        let task = lock.withLock {
            let task = loading[key] ?? Task { try await self.load(path, hash: hash, file: file) }

            loading[key] = task

            return task
        }

        defer { lock.withLock { loading[key] = nil } }

        return try await task.value
    }

    private func load(_ path: String, hash: String?, file: URL?) async throws -> Data {
        var address = URLComponents(url: game.appendingPathComponent(path), resolvingAgainstBaseURL: false)!

        address.queryItems = hash.map { [URLQueryItem(name: "id", value: $0)] }

        let (data, response) = try await session.data(from: address.url!)

        guard (response as? HTTPURLResponse)?.statusCode == 200 else {
            throw URLError(.fileDoesNotExist)
        }

        // If the website is even newer than the list, nothing is kept.
        if let file, Self.md5(data) == hash {
            try? data.write(to: file, options: .atomic)
        }

        return data
    }

    // MARK: - The view

    func webView(_ webView: WKWebView, start task: WKURLSchemeTask) {
        let url = task.request.url!
        let path = String(url.path.drop { $0 == "/" })
        let range = task.request.value(forHTTPHeaderField: "Range")
        let version = URLComponents(url: url, resolvingAgainstBaseURL: false)?
            .queryItems?.first { $0.name == "id" }?.value
        let id = ObjectIdentifier(task)

        guard let type = Self.type(of: path) else {
            task.didFailWithError(URLError(.fileDoesNotExist))

            return
        }

        active[id] = Task { @MainActor in
            let data = try? await read(path, version: version)

            // The view does not want an answer after it has stopped the task.
            guard active.removeValue(forKey: id) != nil else {
                return
            }

            if let data {
                let (response, part) = Self.answer(url, type: type, data: data, range: range)

                task.didReceive(response)
                task.didReceive(part)
                task.didFinish()
            } else {
                task.didFailWithError(URLError(.fileDoesNotExist))
            }
        }
    }

    func webView(_ webView: WKWebView, stop task: WKURLSchemeTask) {
        active.removeValue(forKey: ObjectIdentifier(task))?.cancel()
    }

    /// Films are loaded in parts.
    static func answer(_ url: URL, type: String, data: Data, range: String?) -> (HTTPURLResponse, Data) {
        var headers = [
            "Content-Type": type.hasPrefix("text/") ? "\(type); charset=utf-8" : type,
            "Access-Control-Allow-Origin": "*",
            "Accept-Ranges": "bytes",
            "Cache-Control": "max-age=86400",
        ]
        var part = data
        var status = 200

        if let range, let bounds = bounds(of: range, count: data.count) {
            part = data.subdata(in: bounds)
            status = 206
            headers["Content-Range"] = "bytes \(bounds.lowerBound)-\(bounds.upperBound - 1)/\(data.count)"
        }

        headers["Content-Length"] = String(part.count)

        return (HTTPURLResponse(url: url, statusCode: status, httpVersion: "HTTP/1.1", headerFields: headers)!, part)
    }

    private static func bounds(of range: String, count: Int) -> Range<Int>? {
        guard range.hasPrefix("bytes="), count > 0 else {
            return nil
        }

        let parts = range.dropFirst(6).split(separator: "-", omittingEmptySubsequences: false)

        guard parts.count == 2 else {
            return nil
        }

        // Without a start it means the last bytes.
        guard let start = Int(parts[0]) else {
            return Int(parts[1]).map { max(0, count - $0)..<count }
        }

        let end = min(count - 1, Int(parts[1]) ?? count - 1)

        return start <= end ? start..<(end + 1) : nil
    }
}
