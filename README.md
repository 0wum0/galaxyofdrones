![Galaxy of Drones Online](resources/images/og-start.jpg)

## Badges

[![Build Status](https://github.com/galaxyofdrones/galaxyofdrones/workflows/tests/badge.svg)](https://github.com/galaxyofdrones/galaxyofdrones/actions)
[![License: MIT](https://img.shields.io/badge/License-MIT-brightgreen.svg)](LICENSE.md)

## Introduction

The game story takes place in a virtual galaxy where randomly generated planets produce various raw materials which can be used by the Players to develop their infrastructure and fleet. In addition, players may trade with the Earth or engage in battles, so beyond various military arrangements, economic decisions should be taken as well.

## Installation auf Webhosting (z. B. Hostinger Business)

Das Spiel braucht nur PHP, MySQL/MariaDB und einen Cronjob, aber kein Docker, Redis, Node.js oder SSH.
Die Schritt-für-Schritt-Anleitung steht in [INSTALLATION.md](INSTALLATION.md).

## Android-App

Der Ordner [`android`](android) enthält die App. Sie zeigt das Spiel, hat aber alle Bilder, Videos, Schriften und Skripte
aus `public` schon dabei und zeichnet die Galaxie selbst (`resources/js/galaxy`). So wird sie gebaut:

```
cd android
./gradlew assembleRelease bundleRelease -Pkeystore=/pfad/zu/keystore.properties
```

Für Google Play Games kommt die Projekt-ID aus der Play Console dazu: `-PplayGamesId=123456789012`. Ohne sie bleiben sie aus.
Werbung und Käufe stellt man im Admin-Bereich ein.

Die Tests der App: `./gradlew testDebugUnitTest -PgameUrl=http://localhost:8099`

Der Schlüssel gehört nicht ins Repository. Die fertige APK liegt auf dem Server zusammen mit `android.json` (`file`,
`version_code`, `version_name`, `sha256`) in `public/download`. Die Oberflächen der Planeten malt
`resources/galaxy/textures.py`.

## iOS-App

Der Ordner [`ios`](ios) enthält die App für iPhone und iPad (ab iOS 16). Sie kann dasselbe wie die Android-App: Käufe laufen
über den App Store, Erfolge und Bestenlisten über das Game Center, Nachrichten über Apple und Werbung über AdMob. Bilder und
Videos sind in der App. Das Xcode-Projekt entsteht aus `project.yml`:

```
cd ios
python3 Tools/site.py
xcodegen
```

Ein eigener Mac ist nicht nötig. Unter „Actions“ → „ios-release“ baut GitHub die App und schickt sie zu TestFlight. Dort gibt es
auch „Create purchases and achievements“: Das legt Käufe, Erfolge und Bestenlisten in App Store Connect an. Unter „Settings“ →
„Secrets and variables“ → „Actions“ gehören dafür:

| Art | Name | Inhalt |
| --- | --- | --- |
| Secret | `ASC_KEY_ID` | Schlüssel-ID aus App Store Connect → „Benutzer und Zugriff“ → „Integrationen“ (Rolle „Admin“) |
| Secret | `ASC_ISSUER_ID` | Aussteller-ID von derselben Seite |
| Secret | `ASC_KEY` | ganzer Inhalt der `.p8`-Datei |
| Variable | `APPLE_TEAM` | Team-ID |
| Variable | `ADMOB_IOS_APP` | AdMob-App-ID der iOS-App, ohne sie zeigt die App nur Test-Werbung |

Team-ID, Push-Schlüssel und Werbung trägst du im Admin-Panel unter „Einstellungen“ ein.

## Links

This game is a much extended version of [Galaxy of Drones Online](https://github.com/galaxyofdrones/galaxyofdrones) by [Koodilab](https://koodilab.com).

The gamer and developer guides is available on [GitHub](https://github.com/galaxyofdrones/docs).

## Reporting Issues

If you are facing a problem with this package or found any bug, please open an issue on [GitHub](https://github.com/galaxyofdrones/galaxyofdrones/issues).

## License

The Galaxy of Drones Online is open-sourced software licensed under the [MIT license](LICENSE.md).

The original code is © 2018 Koodilab, the notice in [LICENSE.md](LICENSE.md) has to stay.

The original artwork of Koodilab (CC BY-NC-SA 4.0, no commercial use) is **not** part of this version any more. All buildings, ships, planets, surfaces and the logo were made anew for this game. This artwork is not covered by the MIT license.
