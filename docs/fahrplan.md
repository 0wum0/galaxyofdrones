# Fahrplan

Fertig: Piraten und Allianz-Bosse, Marktplatz, Erfolge, Galaxie-Ereignisse, Technologiebaum mit drei Pfaden, lebendige Welt (Galaktische Zeitung, Ruhmeshalle, Discord-Meldungen, Töne), Fairness (Neulingsschutz, Schutz vor Stärkeren, Kopfgeld, Flotten-Unterhalt), Söldner-Börse (Gesuche, Spähaufträge, Kopfgelder), Konvois (alle Flotten auf der Sternenkarte, Abwehren im All, Verbund, Überfälle, Begleitschutz), Entdecken (Planetentypen, Nebel, Asteroidenfelder, Pulsare, Wurmlöcher, Trümmerfelder mit Blackboxes), Allianzen (Großbauten, Schwarm-Invasionen, Galaktischer Rat), Flotten und Spionage (Drohnenwerkstatt mit Modulen, Horchposten mit Falschinformationen), Saisons (schnelle Runden in einer eigenen Galaxie mit Artefakt-Planet), Schlachtberichte im Logbuch-Stil (`App\Game\BattleReporter`, Textbausteine unter `messages.battle_log`).

Beim Abgleich mit der ursprünglichen Ideenliste kamen diese Punkte dazu:

- Marktplatz und Söldner-Börse: Gekaufte Ware fliegt mit sichtbaren Frachtern, die überfallen werden können. Begleitschutz lässt sich als bezahlter Auftrag ausschreiben.
- Großbauten stehen im All (`App\Game\SiegeManager`), haben einen Zustand und werden mit Wachen verteidigt.
- Rat: doppelter Bergbau, Handelssteuer mit Ausschüttung, Waffenstillstand im Kernsektor.
- Drohnenwerkstatt: Tarnung, Schildbrecher und Bergbaulaser, dazu drei seltene Baupläne des Schwarms.
- Asteroiden, die nur Bergbaudrohnen abbauen können.
- Discord meldet neue Marktplatz-Angebote.
- Schlachtberichte: Auf Wunsch schreibt eine Sprach-KI im Hintergrund einen eigenen Text (`App\Game\StoryManager`). Dafür braucht es im Admin-Panel mindestens einen API-Schlüssel. Groq, Cloudflare und OpenRouter sind kostenlos und springen füreinander ein, Anthropic kostet Geld und kommt zuletzt (`App\Support\LanguageModel`). Ohne Schlüssel gelten die Textbausteine.

- App (PWA) mit Push-Nachrichten: Das Spiel lässt sich auf dem Startbildschirm installieren und warnt auch geschlossen vor Angriffen.
- Elf weitere Drohnen (`App\Support\Drones`), darunter die Bergbaudrohne Vulcan und Drohnen mit angeborenen Fähigkeiten (Tarnung, Schildbrecher, Reparatur, Sensor). Auf der Karte fliegen alle in Draufsicht (`drone-<Nr>.webp`, Nase nach oben).
- Sensoren (`App\Game\SensorManager`): Fremde Flotten erscheinen nur in Reichweite der Sensortürme. Vor Angriffen wird immer gewarnt.
- Sprachausgabe (`App\Game\VoiceManager`, `Voice.js`, `VoiceClips.js`): Aufnahmen unter `public/voice` spricht das Spiel selbst, Sätze mit Planeten- und Spielernamen spricht der Browser. Auf Apple-Geräten kommt stattdessen eine einfache Aufnahme ohne Namen. Neu aufnehmen: `resources/voice/README.md`.
- Lebendige Sternenkarte: Flotten fliegen in Formation mit Triebwerksschweif, Sonnen pulsieren, das Radar dreht sich, dahinter liegen Sternenebenen (`StarField.js`). In den Einstellungen gibt es viele, wenige oder keine Effekte (`Effects.js`, Attribut `data-effects`).
- Lebendiger Planet (`SurfaceLife.js`): Rauch, Lichter, Schweißfunken, kleine Drohnen, Überflüge, Tag und Nacht.
- Gebäude bekommen ab Stufe 4 und 8 ein größeres Aussehen (`building-level.webp`, Aufteilung in `Sprites.js`).
- Große Momente (`App\Game\CelebrationManager`, `Celebration.js`): Neues Level, neue Drohne und besiegter Boss bekommen eine Szene mit Licht, Ton und Stimme.
- Startseite mit bewegtem Weltraum (`partials/start-scene.blade.php`, `StartScene.js`).
- Schlachten zum Anschauen (`BattleView.js`, `BattleScene.js`): Knopf „Ansehen“ im Kampfbericht. Drohnen und Verluste kommen aus dem Bericht, nur die Flugbahnen der Schüsse sind ausgedacht.
- Impressum und Datenschutz (`LegalController`, Texte in `resources/views/legal`): Die Angaben stehen im Admin-Panel. Ohne sie bleiben die Seiten verborgen. Kommt ein Dienst dazu, der Daten bekommt, muss er in beide Datenschutztexte.
- Schriften und Symbole liegen auf dem eigenen Server (`resources/fonts`), Gravatar ist entfernt. Der Browser lädt nichts mehr von fremden Adressen.
- Konto löschen (`App\Game\AccountManager`): löscht auch den Spieler der laufenden Saison und ersetzt den Namen in Texten der anderen.
- Melden und Sperren (`App\Game\ModerationManager`): Meldungen liegen immer im Hauptspiel. Sperren auf Zeit beendet `moderation:run`.
- Datensicherung (`App\Support\BackupManager`): täglich nach `storage/app/backups`, reines PHP. Wiederherstellen erledigt der Cronjob im Wartungsmodus und sichert vorher den alten Stand.
- Freunde einladen (`App\Game\ReferralManager`, Tabelle `referrals`): Jeder Spieler hat den Link `/einladung/<Name>`. Der Freund startet mit einem Geschenk, die Belohnung gibt es ab Stufe 3, 7 und 15 des Freundes. Alles liegt im Hauptspiel. Die Nachrichten verschickt `referral:run`.
- Schlachten teilen (`App\Game\BattleShareManager`, Tabelle `battle_shares`): Im Kampfbericht entsteht der Link `/schlacht/<Zeichen>`. Die Seite geht auch ohne Konto und lädt mit dem Einladungslink des Spielers ins Spiel ein. Gäste sehen den Gegner, die Planeten und die Rohstoffe nicht. Nur im Hauptspiel.
- Auswertung (`App\Game\StatisticManager`, `/admin/auswertung`): `player_days` merkt sich je Spieler und Tag Spielzeit, Stunden, Aktionen und Gerät (höchstens 100 Tage), alles andere wird aus dem Spielstand gezählt.
- Kampf-Vorschau (`App\Battle\Forecast`): schätzt im Angriffsfenster Sieg, Verluste und Beute. Sie benutzt nur den letzten eigenen Bericht über den Planeten, nie die echte Verteidigung. Die Formel liegt in `Simulator::lossRates()`.
- Lexikon (`App\Game\LexiconManager`): Drohnen, Gebäude, Rohstoffe und Kampfregeln. Die Zahlen und die Vergleiche kommen aus der Datenbank.
- Geschichte (`App\Game\CampaignManager`, Texte unter `messages.campaign`): fünf Kapitel mit je drei Aufgaben und einem Endgegner (`Enemy::TYPE_CAMPAIGN`, Stufe = Kapitel). `users.campaign_base` merkt sich den Zählerstand am Anfang der Aufgabe. Nur im Hauptspiel.
- Urlaubsmodus (`App\Game\VacationManager`, Seite `/urlaub`): `users.vacation_until` schützt die Planeten und hält die Produktion an (`HasVacation::producesSince()`). Er endet von selbst. Laufende Bauten werden fertig. Nur im Hauptspiel.
- Allianzkriege (`App\Game\WarManager`, Tabellen `alliance_wars` und `alliance_war_scores`): Offiziere erklären den Krieg, nach der Vorwarnzeit zählen Kämpfe um Planeten. Punkte gibt es nur für Mitglieder von vor der Erklärung. `war:run` startet und beendet die Kriege und verteilt die Beute. Nur im Hauptspiel.
- Warteschlangen (`App\Game\QueueManager`, Tabelle `queue_items`): je Gebäude höchstens fünf geplante Ausbauten und fünf geplante Produktionen. Bezahlt wird beim Start. Fehlen Energie oder Platz, versucht es `game:tick` jede Minute wieder.
- Einführung (`TutorialPopup.js`, `Guide.js`, `TaskManager::TUTORIAL`): Die ersten zehn Schritte sind geführt. Das Fenster erklärt jeden Schritt und lässt sich nicht wegklicken, danach zeigt ein Ring, wo man tippen muss. Was der Schritt verlangt, ist nach `GUIDED_SECONDS` fertig (`TaskManager::guidedTime()`). Die langen Schritte (`LONG_STEPS`) dürfen warten. Neue Menüpunkte brauchen `data-guide` in der Leiste und einen Satz unter `messages.task.guide.tour`.
- Planeten-Infos: Karte und Planetenfenster zeigen den Rohstoff. `CanOccupy::occupyObstacle()` nennt den Grund, warum ein Planet nicht besetzt werden kann.
- Während du weg warst (`App\Game\AwayManager`, Tabelle `away_entries`, `Away.js`): ab 30 Minuten Pause gibt es eine Übersicht. `PushManager::notify()` merkt sich Fertiges.
- Zeit überspringen (`App\Game\SpeedupManager`): 1 Solarion = 1 Stunde bei Bau, Ausbau, Produktion, Forschung und Technologie. Flotten sind ausgenommen, sonst könnte niemand auf einen Angriff reagieren.
- Werbung (`App\Game\AdManager`, `Ads.js`, Tabelle `ad_views`): freiwillig, Google Ad Placement API, lädt erst nach Zustimmung. Der Browser meldet das Ansehen, deshalb gilt eine Grenze am Tag. Nur im Hauptspiel.
- Eigene Werbung (`HouseAd`, `HouseAd.js`, `/admin/eigene-werbung`): Anzeigen vom eigenen Server, ohne Google und ohne Zustimmung. Sie laufen, solange Google fehlt oder nichts liefert. Gezählt werden nur Summen.
- Shop (`App\Game\ShopManager`, `App\Support\Payments`, Tabelle `purchases`): Stripe und PayPal ohne Zusatzpakete. Gutgeschrieben wird genau einmal, nach geprüfter Meldung (`/shop/meldung/<Anbieter>`) oder bei der Rückkehr. Testschlüssel sieht nur der Administrator. Schlüssel, Preise und Steuer stehen im Admin-Panel. Nur im Hauptspiel. In den späteren Apps verlangen Google und Apple für Spielwährung meist ihre eigenen Käufe (Play Billing, In-App-Kauf).
- Bau- und Forschungsschleife (`App\Game\ProgressManager`, `ProgressNotes.js`, `api/progress`): rechts in der einklappbaren Leiste, für alle Planeten. Ein Tipp öffnet das Gebäude oder das Labor.
- Drohnen im Bau (`UnitProgress.js`): eine Uhr an der Einheit im linken Menü öffnet Bestand, Anzahl im Bau, Ende und Restzeit.
- Tippen auf dem Planeten (`Surface.vue`, `ModalPatch.js`): Während der Finger unten ist, wird nicht neu gezeichnet. Bis 12 Pixel gilt es als Tippen. Fenster, die noch auf- oder zugehen, merken sich den nächsten Aufruf.
- Forum (`App\Game\ForumManager`, `Forum.js`, Tabellen `forum_*`): Bereiche mit Leserechten, Schildern und Bildern stehen im Admin-Panel. Gelesen ist, was in `forum_reads` oder vor `users.forum_read_id` steht. Nur im Hauptspiel.
- Team (`users.role`, `/admin/team`): Admins und Moderatoren im Spiel. Sie kommen nicht ins Admin-Panel. Entscheidungen stehen in `team_logs`.
- Support (`App\Game\TicketManager`, `Helpdesk.js`, Tabellen `tickets` und `ticket_messages`): Konto und Zahlung sehen nur Admins.
- Hilfe (`App\Game\FaqManager`, Texte in `resources/lang/*/faq.php`): erklärt das ganze Spiel und liest vor. Nach Änderungen neu aufnehmen. Keine Zahlen nennen, die im Admin-Panel geändert werden können.
- Postfach (`App\Game\MailboxManager`): sechs Kategorien. `messages.type` unterscheidet die Willkommensnachricht und die Horchposten.
- Allianz-Hilfe (`App\Game\AidManager`, `AllianceHelp.js`, Tabellen `alliance_transfers` und `alliance_wishes`): Energie schicken, Kasse, Wünsche, Rundbrief, roter Alarm, Rangliste der Helfer. Je Empfänger gilt eine Grenze am Tag, neue Mitglieder warten. `alliance:run` räumt auf.
- Schutzflotten (`App\Game\StationManager`, `movements.guarded_id`): Drohnen bleiben beim Mitglied, kämpfen mit und gehören weiter dem Absender. Verlässt jemand die Allianz, fliegen sie zurück. Dazu Hilferuf und geschenkter Schild.
- Eigene Bilder (`App\Game\PictureManager`): Profilbild und Allianz-Logo, Vorlage oder eigenes Bild. Der Browser verkleinert, der Server malt neu (ohne versteckte Angaben) und legt es unter `storage/app` ab. Das Team kann Bilder entfernen.
- Spielzeit (`App\Game\PresenceManager`, `App\Game\InsightManager`): zählt nur, solange das Spiel sich meldet. Pausen über zwei Minuten zählen nicht.
- Anti-Cheat (`App\Game\WatchManager`, Middleware `WatchPlayer`, `watch:run`, `/admin/anticheat`): zehn Regeln vergeben Punkte. Ab der Grenze meldet sich das Spiel bei den Admins (`WatchAlert.js`, Postfach, Push). Es sperrt nie selbst. Geräte werden nur als Prüfsumme gemerkt.
- Admin-Panel: Menü, Bilder und Zähler stehen in `App\Admin\Menu`, Diagramme sind eigenes SVG (`admin/chart`, `admin/donut`), ohne fremde Dienste.
- Datenschutz: Der Abschnitt zur Google-Werbung ist immer sichtbar. `Ads.withdrawConsent()` nimmt die Zustimmung zurück (Datenschutzseite, Einstellungen, Shop). Neue Daten immer in beiden Sprachen in `resources/views/legal` ergänzen.

- Rangliste (`App\Game\RankManager`): vier Listen, Treppchen, eigener Platz und Online-Punkt. `rank:update` merkt sich jeden Tag die Plätze (`rank_days`, 90 Tage) für Pfeile und Verlauf. Wer nicht online gesehen werden will, schaltet es im Profil ab (`users.is_online_visible`).
- Spielerkarte (`App\Game\ProfileManager`, `Profile.js`): Stärken im Netz, Verlauf, Kämpfe und Erfolge. Sie zeigt nur, was ohnehin alle sehen dürfen. `Animated.js` lässt Zahlen und Diagramme wachsen.
- Spiel-Admins im Admin-Panel: nur die Seiten in `EnsureAdmin::TEAM_ROUTES`, jede neue Seite ist für sie zu. Über das Team entscheidet nur Spieler 1 (`User::canModerate()`).
- Einladungsvideo (`resources/video`, `InviteVideo.js`): Messenger bewegen kein Linkbild, deshalb wird ein kurzes Video mit dem Link geteilt.

- Tägliche Belohnung (`App\Game\LoginBonusManager`, `DailyReward.js`): Kalender mit 28 Tagen, jede Woche eine Truhe mit Solarion und Serien-Schutz (`users.login_shields`, höchstens 2). Der Schutz rettet verpasste Tage, Urlaub zählt nicht als verpasst. Das Fenster öffnet sich einmal am Tag von selbst, nie in der Einführung. `login:remind` erinnert abends per Push (Art `daily`), nur bei laufender Serie.
- Wochen-Turniere (`App\Game\TournamentManager`, `Tournament.js`): Jeden Montag startet `tournament:run` ein anderes Ziel. Gezählt wird in `TaskManager::track()`, gewonnene Angriffe in `MovementManager::finishAttack()`. Drei Etappen holt sich jeder selbst ab, Pokale und Preise verteilt der Cronjob am Ende (`tournament_scores.place`). Bots und gesperrte Spieler zählen nicht. Die Turniere gehören zum Hauptspiel, die Saison hat keine.
- Freundesliste (`App\Game\FriendManager`, `Friends.js`): Anfrage, Annahme und Freundschaft stehen in einer Zeile (`friendships.accepted_at`). Die Freunde gehören zum Konto im Hauptspiel und gelten auch in der Saison. Online sieht man nur, wer es im Profil erlaubt. Blockieren beendet die Freundschaft.
- Freunde helfen sich (`User::isCompanionOf()`): Freunde zählen bei Flotten, Schutzflotten, Abwehr und Angriffsschutz wie die Allianz. Kasse, Wünsche und Belagerung bleiben der Allianz vorbehalten. Im Freunde-Fenster stehen ihre Planeten.
- Verband (`App\Game\GroupManager`, `Movement::TYPE_JOIN`): Bis zu zehn Flotten schließen sich einem Angriff an (`target_id`) und kommen gleichzeitig an. Der Angriff wartet auf langsamere Flotten höchstens `game.group.wait` Sekunden (`movements.waited`). Beute wird nach Laderaum geteilt, Verluste trägt jeder selbst. Gilt auch gegen Piraten und Bosse.
- Flotten-Übersicht (`Fleets.js`, `api/fleet`): Angriffe auf dich und deine Freunde, eigene Flotten und die der Freunde, mit Hilferuf, Abwehr und Schutzflotte. Auf der weit herausgezoomten Karte erscheinen nur diese Flotten.
- Tagesgeschenk (`FriendManager::gift()` und `open()`): kostet nichts, einmal am Tag je Freund, die Energie landet immer im Hauptspiel.
- Planetenoberfläche (`Surface.vue`): Die Pixi-Objekte liegen außerhalb der Vue-Daten und nur geänderte Felder werden neu gezeichnet. Bitte nie wieder in `data` legen, sonst ruckelt es.
- Startplanet (`api/movement/origins/{planet}`, `move-origin.blade.php`): Beim Angreifen, Spähen, Besetzen, Verlegen und Transportieren wählt man, von welchem eigenen Planeten die Flotte startet. `MovementController::chooseOrigin()` setzt ihn nur für diese Anfrage, der aktuelle Planet bleibt.
- Gespeicherte Flotten (`App\Game\PresetManager`, `Presets.js`): höchstens 10 je Konto, sie gelten auch in der Saison. Hat der Startplanet zu wenig Schiffe, springt die Auswahl zum nächsten Planeten, der alle hat.
- Mein Reich (`App\Game\EmpireManager`, `Empire.js`): alle eigenen Planeten mit freien Bauplätzen, vollem Lager, Quartieren, Schiffen und Angriffen.
- Fehler melden (`BugReport.js`, `Screenshot.js`, `ErrorLog.js`): Käfer im Menü und in jedem Fenster. Das Foto entsteht im Browser (`public/js/screenshot.js`, wird erst dann geladen), dazu Angaben zum Gerät und die letzten Fehler. Beides landet als Anfrage im Support, das Bild liegt in `storage/app/tickets` und wird mit der Anfrage gelöscht.
- Kommandanten (`App\Game\CommanderManager`, `Commanders.js`, `CommanderPicker.js`, Tabelle `commanders`): acht Figuren mit Bild, Stimme und zwei Fähigkeiten. Angeheuert und trainiert wird mit Spuren (`users.commander_traces`), die `TaskManager::track()` verteilt, nie mit Geld. Wer eine Flotte losschickt, gibt `commander_id` mit: `TechnologyManager::tune()` rechnet die Fähigkeiten ein, `board()` setzt ihn beim Start auf die Flotte, `follow()` auf den Rückflug. Ist die Flotte weg, ist er wieder da, nach einer Niederlage mit Pause. Die Saison hat ihre eigenen.
- Lackierungen (`App\Game\SkinManager`, `Skins.js`, `_skin.scss`, Tabelle `skins`): neues Aussehen für Drohnen, Planeten und Spielerkarte, verdient mit Erfolgen oder gekauft mit Solarion, immer ohne Vorteil im Spiel. Gekauft wird im Hauptspiel, die Auswahl steht in `users.skins` und gilt auch in der Saison. Der Leuchtrand der Drohnen behält die Farbe für Freund und Feind.
- Bekannter werden (`GuideController`, `resources/views/welcome`, `resources/lang/*/welcome.php`): Gäste sehen auf `/` eine Startseite (`Authenticate::unauthenticated()`), die Hilfe steht öffentlich unter `/hilfe`, dazu `/sitemap.xml` und Angaben für Suchmaschinen. Videos, Bilder, Texte und die Anleitung für Google liegen im Admin-Panel unter `/admin/bekannt` (`PromotionController`).

Alles Neue bekommt passende Bilder: Sie liegen in `resources/images/art`, `NewsManager::image()` liefert die Adresse.

## Technik der Saisons

Die Saison benutzt denselben Code und dieselbe Datenbank, ihre Tabellen haben aber den Präfix `sx_`. `App\Support\Universe` wechselt Tabellen, Tempo, Zwischenspeicher und Sternenkarte. Rohe SQL-Ausdrücke mit Tabellennamen müssen deshalb durch `Universe::sql()` laufen. `cron.php` rechnet erst das Hauptspiel, dann die laufende Saison.
