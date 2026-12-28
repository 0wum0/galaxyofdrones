# Installation auf Hostinger (Business Web Hosting)

Du brauchst weder Docker noch Redis, Node.js oder SSH.

## 1. Paket erstellen oder herunterladen

Das fertige Paket heißt `galaxyofdrones.zip`. Es enthält alles, auch die PHP-Bibliotheken (`vendor`) und die fertige
Oberfläche. Entwickler erstellen es mit `bin/build-release.sh`.

## 2. Hostinger vorbereiten (hPanel)

1. **PHP-Konfiguration:** PHP **8.4** wählen (8.3 und 8.5 gehen auch). Die Erweiterungen `gd` und `pdo_mysql` müssen aktiv sein.
2. **Datenbanken → Verwaltung:** eine neue, leere MySQL-Datenbank anlegen und Name, Benutzer und Passwort notieren.
3. **SSL:** für die Domain aktivieren und HTTPS erzwingen.

Die Website muss eine normale **PHP-/HTML-Website** sein, keine **Node.js-Web-App**. Verbinde auch nicht das
GitHub-Repository: Dort liegt der Quellcode mit `package.json`, deshalb will Hostinger npm und Vue einrichten. Außerdem
fehlt dort der Ordner `vendor`. Das fertige ZIP braucht kein npm.

## 3. Hochladen

1. Im **Dateimanager** den Ordner `public_html` der Domain öffnen. Er sollte leer sein.
2. `galaxyofdrones.zip` hochladen und **direkt in `public_html`** entpacken. Dort müssen danach unter anderem die Ordner
   `app`, `public` und `vendor` sowie die Datei `.htaccess` liegen.
3. Das ZIP danach löschen.

## 4. Installer

Rufe gleich nach dem Hochladen `https://deine-domain.de` auf. Der Installer öffnet sich von selbst, prüft den Server, fragt
die Zugangsdaten ab und richtet alles ein. Solange die Installation nicht begonnen hat, könnte sie auch jemand anderes
starten, warte damit also nicht.

## 5. Cronjob

Der Installer zeigt am Ende den genauen Befehl an, zum Beispiel:

```
/opt/alt/php84/usr/bin/php '/home/u123456789/domains/deine-domain.de/public_html/cron.php'
```

In hPanel unter **Erweitert → Cronjobs → Benutzerdefiniert** eintragen, Zeitplan **jede Minute** (`* * * * *`).

## 6. Admin-Panel

Unter `https://deine-domain.de/admin` (oder im Spielermenü über „Administration“) bearbeitest du alles im Spiel: Spieler,
Gebäude, Einheiten, Rohstoffe, Planeten, Flotten, Missionen, Spielregeln und den E-Mail-Versand. Nur der erste Spieler
(Nummer 1) mit Administrator-Berechtigung kommt hinein, also das Konto aus dem Installer. Für alle anderen gibt es die
Seite nicht.

Einstellungen aus dem Panel stehen in `storage/app/game-config.json` und gehen den Werten in der `.env` vor.

**E-Mails:** „PHP-Mail“ verschickt ohne Postfach-Passwort über den Server. Der Absender sollte zu deiner Domain gehören.
Zuverlässiger kommt „SMTP“ mit einem eigenen Postfach an. Schicke danach eine Test-E-Mail.

## Wie es ohne Redis, Horizon und WebSockets funktioniert

| Früher | Jetzt |
|---|---|
| Horizon und Redis schließen Bauten, Forschung und Flotten ab | Der Cronjob (`game:tick`) und die Hintergrundabfrage der Spieler schließen alles Abgelaufene ab |
| WebSocket-Server meldet Änderungen | Der Browser fragt alle 5 Sekunden im Hintergrund nach (`APP_SYNC_INTERVAL`) und lädt nur bei Änderungen Daten nach |
| Rund 350.000 Kartenbilder werden vorab erzeugt | Kartenbilder entstehen beim ersten Ansehen |

## Probleme

- **Fehler 500 oder weiße Seite:** Details stehen in `storage/logs`.
- **Nichts wird fertig, wenn niemand online ist:** Der Cronjob läuft nicht. Prüfe Befehl und Zeitplan.
- **Neu installieren:** `.env`, `storage/app/installer.json` und `storage/app/installed.json` löschen und eine leere
  Datenbank verwenden. **Dabei gehen alle Spielstände verloren.**
- **Sprache:** Das Spiel ist auf Deutsch. Für Englisch in der `.env` die Zeile `APP_LOCALE=en` eintragen.
- **Von der ersten Version (Laravel 8) aktualisieren:** wie unten beschrieben, dabei PHP auf 8.4 umstellen und im
  Cronjob-Befehl `php81` durch `php84` ersetzen. Die Datenbank ändert sich dabei nicht.
- **Aktualisieren:** vorher Datenbank und Dateien sichern, dann die Ordner `app`, `config` und `vendor` löschen
  und das neue ZIP darüber entpacken. `.env` und `storage` müssen erhalten bleiben. Änderungen an der
  Datenbank führt der Cronjob innerhalb einer Minute selbst aus. So lange kann das Spiel Fehler anzeigen.
