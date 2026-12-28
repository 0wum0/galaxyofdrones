# Fahrplan

Fertig: Piraten und Allianz-Bosse, Marktplatz, Erfolge, Galaxie-Ereignisse, Technologiebaum mit drei Pfaden, lebendige Welt (Galaktische Zeitung, Ruhmeshalle, Discord-Meldungen, Töne), Fairness (Neulingsschutz, Schutz vor Stärkeren, Kopfgeld, Flotten-Unterhalt), Söldner-Börse (Gesuche, Spähaufträge, Kopfgelder), Konvois (alle Flotten auf der Sternenkarte, Abwehren im All, Verbund, Überfälle, Begleitschutz), Entdecken (Planetentypen, Nebel, Asteroidenfelder, Pulsare, Wurmlöcher, Trümmerfelder mit Blackboxes), Allianzen (Großbauten, Schwarm-Invasionen, Galaktischer Rat), Flotten und Spionage (Drohnenwerkstatt mit Modulen, Horchposten mit Falschinformationen), Saisons (schnelle Runden in einer eigenen Galaxie mit Artefakt-Planet).

Vorgeschlagene Reihenfolge der weiteren Ideen. Eine Handy-App (auch als installierbare PWA) ist nicht geplant.

Alles Neue bekommt passende Bilder: Sie liegen in `resources/images/art`, `NewsManager::image()` liefert die Adresse.

1. **Schlachtberichte im Logbuch-Stil:** mit Textbausteinen, mit einer Sprach-KI nur bei eigenem API-Schlüssel (kostet je Bericht)

## Technik der Saisons

Die Saison benutzt denselben Code und dieselbe Datenbank, ihre Tabellen haben aber den Präfix `sx_`. `App\Support\Universe` wechselt Tabellen, Tempo, Zwischenspeicher und Sternenkarte. Rohe SQL-Ausdrücke mit Tabellennamen müssen deshalb durch `Universe::sql()` laufen. `cron.php` rechnet erst das Hauptspiel, dann die laufende Saison.
