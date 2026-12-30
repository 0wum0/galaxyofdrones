"""Creates the products, achievements and leaderboards in App Store Connect.

Run store.php first. What already exists stays as it is, so it can run again
after a problem and only adds what is missing.
It needs a key of App Store Connect: ASC_KEY_ID, ASC_ISSUER_ID and ASC_KEY
(the content of the .p8 file).
"""
import base64
import json
import os
import pathlib
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

HOST = os.environ.get("ASC_HOST", "https://api.appstoreconnect.apple.com")
BUNDLE = "eu.galaxyofdrones.app"
TOOLS = pathlib.Path(__file__).parent
FOLDER = TOOLS.parent / "build" / "store"


def encode(data):
    return base64.urlsafe_b64encode(data).rstrip(b"=").decode()


def raw(signature):
    """OpenSSL gives two numbers in DER, Apple wants them plain."""
    numbers, position = b"", 2

    for _ in range(2):
        length = signature[position + 1]
        numbers += signature[position + 2:position + 2 + length].lstrip(b"\0").rjust(32, b"\0")
        position += 2 + length

    return numbers


class Store:
    token = None
    time = 0

    def login(self):
        if time.time() - self.time > 600:
            self.time = int(time.time())
            text = ".".join(encode(json.dumps(part).encode()) for part in (
                {"alg": "ES256", "kid": os.environ["ASC_KEY_ID"], "typ": "JWT"},
                {"iss": os.environ["ASC_ISSUER_ID"], "iat": self.time, "exp": self.time + 1100, "aud": "appstoreconnect-v1"},
            ))

            with tempfile.NamedTemporaryFile("w") as key:
                key.write(os.environ["ASC_KEY"].strip() + "\n")
                key.flush()
                signature = subprocess.run(["openssl", "dgst", "-sha256", "-sign", key.name],
                                           input=text.encode(), capture_output=True, check=True).stdout

            self.token = f"{text}.{encode(raw(signature))}"

        return self.token

    def call(self, method, path, data=None, missing=False):
        url = path if path.startswith("http") else HOST + path

        for attempt in range(6):
            request = urllib.request.Request(url, json.dumps(data).encode() if data else None, method=method, headers={
                "Authorization": f"Bearer {self.login()}", "Content-Type": "application/json",
            })

            try:
                with urllib.request.urlopen(request, timeout=60) as response:
                    return json.loads(response.read() or b"{}")
            except urllib.error.HTTPError as error:
                text = error.read().decode(errors="replace")

                if error.code == 404 and missing:
                    return {}

                if error.code == 429 or error.code >= 500:
                    time.sleep(5 * (attempt + 1))
                    continue

                sys.exit(f"{method} {path}: {error.code}\n{text[:2000]}")

        sys.exit(f"{method} {path}: Apple is busy, please run it again later.")

    def list(self, path, **parameters):
        url = f"{path}?{urllib.parse.urlencode(parameters | {'limit': 200})}"

        while url:
            page = self.call("GET", url)
            yield from page["data"]
            url = page.get("links", {}).get("next")

    def create(self, kind, attributes, relationships, version=1, included=None):
        def link(value):
            return {"data": [dict(zip(("type", "id"), item)) for item in value] if isinstance(value, list) else dict(zip(("type", "id"), value))}

        data = {"type": kind, "relationships": {name: link(value) for name, value in relationships.items()}}

        if attributes:
            data["attributes"] = attributes

        body = {"data": data} | ({"included": included} if included else {})

        return self.call("POST", f"/v{version}/{kind}", body)["data"]

    def upload(self, kind, file, relationships, version=1):
        """Apple gives the addresses for the parts of the file."""
        content = file.read_bytes()
        picture = self.create(kind, {"fileName": file.name, "fileSize": len(content)}, relationships, version)

        for part in picture["attributes"]["uploadOperations"]:
            start = part["offset"]
            headers = {header["name"]: header["value"] for header in part["requestHeaders"]}
            request = urllib.request.Request(part["url"], content[start:start + part["length"]], headers, method=part["method"])
            urllib.request.urlopen(request, timeout=60).close()

        self.call("PATCH", f"/v{version}/{kind}/{picture['id']}",
                  {"data": {"type": kind, "id": picture["id"], "attributes": {"uploaded": True}}})


def products(store, app, items):
    known = {item["attributes"]["productId"]: item for item in store.list(f"/v1/apps/{app}/inAppPurchasesV2")}
    territories = [("territories", item["id"]) for item in store.list("/v1/territories")]

    for item in items:
        old = known.get(item["id"])

        if old and old["attributes"].get("state") != "MISSING_METADATA":
            print("exists:", item["id"])
            continue

        product = ("inAppPurchases", old["id"] if old else store.create("inAppPurchases", {
            "name": item["name"], "productId": item["id"], "inAppPurchaseType": "CONSUMABLE",
            "reviewNote": "Solarion is the currency of the game. Open the menu, tap on Solarion and choose a pack.",
        }, {"app": ("apps", app)}, 2)["id"])

        locales = {text["attributes"]["locale"] for text in store.list(f"/v2/inAppPurchases/{product[1]}/inAppPurchaseLocalizations")}

        for locale, text in item["texts"].items():
            if locale not in locales:
                store.create("inAppPurchaseLocalizations", text | {"locale": locale}, {"inAppPurchaseV2": product})

        store.create("inAppPurchaseAvailabilities", {"availableInNewTerritories": True},
                     {"inAppPurchase": product, "availableTerritories": territories})
        points = store.list(f"/v2/inAppPurchases/{product[1]}/pricePoints", **{"filter[territory]": "DEU"})
        point = next((point["id"] for point in points if float(point["attributes"]["customerPrice"]) == float(item["price"])), None)

        if point:
            # Apple works out the prices of the other countries.
            store.create("inAppPurchasePriceSchedules", None, {
                "inAppPurchase": product, "baseTerritory": ("territories", "DEU"), "manualPrices": [("inAppPurchasePrices", "${price}")],
            }, included=[{"type": "inAppPurchasePrices", "id": "${price}", "relationships": {
                "inAppPurchaseV2": {"data": dict(zip(("type", "id"), product))},
                "inAppPurchasePricePoint": {"data": {"type": "inAppPurchasePricePoints", "id": point}},
            }}])
        else:
            print(f"Please choose the price of {item['id']} yourself, Apple has no {item['price']} EUR.")

        if not store.call("GET", f"/v2/inAppPurchases/{product[1]}/appStoreReviewScreenshot", missing=True).get("data"):
            store.upload("inAppPurchaseAppStoreReviewScreenshots", TOOLS / "shop.jpg", {"inAppPurchaseV2": product})
        print("created:", item["id"])


def center(store, app, data):
    detail = store.call("GET", f"/v1/apps/{app}/gameCenterDetail", missing=True).get("data")
    detail = ("gameCenterDetails", detail["id"] if detail else store.create("gameCenterDetails", None, {"app": ("apps", app)})["id"])

    for items, kind, name, attributes in (
        (data["achievements"], "gameCenterAchievements", "achievement",
         lambda item: {"points": item["points"], "showBeforeEarned": True, "repeatable": False}),
        (data["boards"], "gameCenterLeaderboards", "leaderboard",
         lambda item: {"defaultFormatter": "INTEGER", "submissionType": "BEST_SCORE", "scoreSortType": "DESC"}),
    ):
        single = kind[:-1]
        known = {item["attributes"]["vendorIdentifier"]: item for item in store.list(f"/v1/gameCenterDetails/{detail[1]}/{kind}V2")}

        for item in items:
            title = item["texts"]["en-US"]
            created = known.get(item["id"]) or store.create(kind, attributes(item) | {
                "referenceName": title["name"] if isinstance(title, dict) else title, "vendorIdentifier": item["id"],
            }, {"gameCenterDetail": detail, "versions": [(f"{single}Versions", "${version}")]}, 2,
                [{"type": f"{single}Versions", "id": "${version}"}])
            version = (f"{single}Versions", next(iter(store.list(f"/v2/{kind}/{created['id']}/versions")))["id"])

            locales = {text["attributes"]["locale"]: text for text in store.list(f"/v2/{single}Versions/{version[1]}/localizations")}

            for locale, text in item["texts"].items():
                texts = {"name": text} if isinstance(text, str) else {
                    "name": text["name"], "beforeEarnedDescription": text["description"], "afterEarnedDescription": text["description"],
                }
                old = locales.get(locale)
                local = old or store.create(f"{single}Localizations", texts | {"locale": locale}, {"version": version}, 2)

                if "image" in item and not (old and store.call("GET", f"/v2/{single}Localizations/{old['id']}/image", missing=True).get("data")):
                    store.upload(f"{single}Images", FOLDER / item["image"], {"localization": (f"{single}Localizations", local["id"])}, 2)

            print("ready:", name, item["id"])


def main():
    data = json.loads((FOLDER / "store.json").read_text())
    store = Store()
    app = next((app["id"] for app in store.list("/v1/apps", **{"filter[bundleId]": BUNDLE}) if app["attributes"]["bundleId"] == BUNDLE), None)

    if not app:
        sys.exit(f"Please create the app with the bundle ID {BUNDLE} in App Store Connect first.")

    products(store, app, data["products"])
    center(store, app, data)


if __name__ == "__main__":
    main()
