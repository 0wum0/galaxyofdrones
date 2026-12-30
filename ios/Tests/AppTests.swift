import CryptoKit
@testable import GalaxyOfDrones
import WebKit
import XCTest

/// Answers instead of the website.
final class FakeSite: URLProtocol {
    static var answer: (URLRequest) -> (Int, [String: String], Data) = { _ in (404, [:], Data()) }
    static var requests: [String] = []

    override class func canInit(with request: URLRequest) -> Bool { true }
    override class func canonicalRequest(for request: URLRequest) -> URLRequest { request }
    override func stopLoading() {}

    override func startLoading() {
        Self.requests.append(request.url!.path)

        let (status, headers, data) = Self.answer(request)
        let response = HTTPURLResponse(url: request.url!, statusCode: status, httpVersion: nil, headerFields: headers)!

        client?.urlProtocol(self, didReceive: response, cacheStoragePolicy: .notAllowed)
        client?.urlProtocol(self, didLoad: data)
        client?.urlProtocolDidFinishLoading(self)
    }
}

@MainActor
final class AppTests: XCTestCase {
    private let site = Bundle.main.url(forResource: "Site", withExtension: nil)!
    private let folder = FileManager.default.temporaryDirectory.appendingPathComponent(UUID().uuidString)

    private func md5(_ data: Data) -> String {
        Insecure.MD5.hash(data: data).map { String(format: "%02x", $0) }.joined()
    }

    private func files() -> SiteFiles {
        let configuration = URLSessionConfiguration.ephemeral

        configuration.protocolClasses = [FakeSite.self]
        FakeSite.requests = []

        return SiteFiles(session: URLSession(configuration: configuration), folder: folder)
    }

    func testPicturesComeFromTheApp() async throws {
        let bytes = try Data(contentsOf: site.appendingPathComponent("site/images/art/android.jpg"))
        let answer = try await files().read("images/art/android.jpg", version: md5(bytes))

        XCTAssertEqual(answer, bytes)
        XCTAssertEqual(FakeSite.requests, [])
        XCTAssertEqual(SiteFiles.type(of: "images/art/android.jpg"), "image/jpeg")
        XCTAssertEqual(SiteFiles.type(of: "js/galaxy.js"), "text/javascript")
    }

    func testNothingElseComesFromTheApp() {
        for path in ["", "api/sync", "css/../files.json", "admin", "js/app.php", "files.json"] {
            XCTAssertNil(SiteFiles.type(of: path), path)
        }
    }

    func testChangedFilesAreLoadedOnce() async throws {
        let style = Data("body{color:gold}".utf8)
        let list = try JSONEncoder().encode(["css/app.css": md5(style)])
        let files = files()

        FakeSite.answer = { request in
            if request.url!.path != "/android/files.json" {
                return (200, [:], style)
            }

            return request.value(forHTTPHeaderField: "If-None-Match") == "\"one\""
                ? (304, [:], Data()) : (200, ["ETag": "\"one\""], list)
        }

        for _ in 1...2 {
            await files.refresh()

            let answer = try await files.read("css/app.css")

            XCTAssertEqual(answer, style)
        }

        XCTAssertEqual(FakeSite.requests, ["/android/files.json", "/css/app.css", "/android/files.json"])
    }

    func testFilmsAreLoadedInParts() {
        let url = URL(string: "galaxy://site/videos/a.mp4")!
        let data = Data((0..<100).map { UInt8($0) })
        let (all, _) = SiteFiles.answer(url, type: "video/mp4", data: data, range: nil)
        let (part, bytes) = SiteFiles.answer(url, type: "video/mp4", data: data, range: "bytes=10-19")
        let (_, end) = SiteFiles.answer(url, type: "video/mp4", data: data, range: "bytes=-5")

        XCTAssertEqual(all.statusCode, 200)
        XCTAssertEqual(part.statusCode, 206)
        XCTAssertEqual(part.value(forHTTPHeaderField: "Content-Range"), "bytes 10-19/100")
        XCTAssertEqual(bytes, data.subdata(in: 10..<20))
        XCTAssertEqual(end, data.subdata(in: 95..<100))
    }

    func testAllLanguagesAreThere() throws {
        for language in ["en", "de", "tr", "es", "fr", "pl"] {
            let path = try XCTUnwrap(Bundle.main.path(forResource: language, ofType: "lproj"), language)
            let bundle = try XCTUnwrap(Bundle(path: path))

            for key in ["loading", "offline_title", "offline_text", "broken_title", "broken_text", "retry", "saved", "ok", "cancel"] {
                XCTAssertNotEqual(bundle.localizedString(forKey: key, value: nil, table: nil), key, "\(language) \(key)")
            }

            XCTAssertNotEqual(
                bundle.localizedString(forKey: "NSUserTrackingUsageDescription", value: "none", table: "InfoPlist"), "none"
            )
        }
    }

    func testOnlyTheGameOpensInTheApp() {
        XCTAssertTrue(App.isGame(App.game.appendingPathComponent("login")))

        for address in ["https://example.com", "https://galaxyofdrones.eu.example.com", "https://a@galaxyofdrones.eu"] {
            XCTAssertFalse(App.isGame(URL(string: address)!), address)
        }
    }

    /// The website is on https, and its files have their own address in the app.
    func testTheWebsiteCanUseTheFiles() async throws {
        let controller = try XCTUnwrap(
            (UIApplication.shared.connectedScenes.first as? UIWindowScene)?.windows.first?.rootViewController as? GameController
        )
        let page = controller.game!

        for _ in 0..<60 where page.isLoading || page.url == nil {
            try await Task.sleep(nanoseconds: 500_000_000)
        }

        let result = try await page.callAsyncJavaScript("""
            const base = 'galaxy://site/';
            const load = (tag, set, event = 'load') => new Promise(done => {
                const e = document.createElement(tag);
                e.addEventListener(event, () => done('ok'));
                e.addEventListener('error', () => done('error ' + (e.error ? e.error.code + e.error.message : '')));
                setTimeout(() => done('timeout'), 8000);
                set(e);
                document.body.append(e);
                if (e.load && tag !== 'img') { e.load(); }
            });
            const r = {};
            r.agent = navigator.userAgent;
            r.bridge = !!window.GalaxyBridge;
            r.address = location.href;
            r.image = await load('img', e => { e.src = base + 'images/logo.png'; });
            r.style = await load('link', e => { e.rel = 'stylesheet'; e.href = base + 'css/app.css'; });
            r.script = await load('script', e => { e.src = base + 'js/galaxy.js'; });
            r.video = await load('video', e => {
                e.muted = true; e.playsInline = true; e.src = base + films[0];
            }, 'canplay');
            r.font = await new FontFace('Test', `url(${base}fonts/exo-2-latin-400-normal.woff2)`).load()
                .then(() => 'ok', e => 'error ' + e.message);
            r.fetch = await fetch(base + 'css/app.css').then(a => a.text()).then(t => t.length > 1000 ? 'ok' : 'short', e => 'error ' + e.message);
            r.sound = await fetch(base + sound).then(a => a.arrayBuffer())
                .then(d => new AudioContext().decodeAudioData(d)).then(() => 'ok', e => 'error ' + e.message);
            r.canvas = await new Promise(done => {
                const i = new Image();
                i.crossOrigin = 'anonymous';
                i.onerror = () => done('error');
                i.onload = () => {
                    try {
                        const gl = document.createElement('canvas').getContext('webgl2');
                        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, i);
                        const c = document.createElement('canvas');
                        c.getContext('2d').drawImage(i, 0, 0);
                        c.toDataURL();
                        done('ok');
                    } catch (e) { done('error ' + e.message); }
                };
                i.src = base + 'images/logo.png';
            });
            return JSON.stringify(r, null, 1);
            """, arguments: [
                "films": try FileManager.default.contentsOfDirectory(atPath: site.appendingPathComponent("site/videos").path)
                    .filter { $0.hasSuffix(".mp4") }.map { "videos/\($0)" },
                "sound": sound,
            ], in: nil, contentWorld: .page) as? String

        let text = try XCTUnwrap(result)

        print("WEBSITE \(text)")

        for name in ["image", "style", "script", "video", "font", "fetch", "sound", "canvas"] {
            XCTAssertTrue(text.contains("\"\(name)\": \"ok\""), "\(name): \(text)")
        }

        XCTAssertTrue(text.contains("\"bridge\": true"))
        XCTAssertTrue(text.contains("GalaxyOfDronesApp/\(App.build) AppStore"))
    }

    /// Any sound of the website, it is loaded from there once.
    private var sound: String { "voice/de/0115cb0d.mp3" }
}
