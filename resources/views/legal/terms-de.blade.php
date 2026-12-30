<h2>1. Worum es geht</h2>
<p>Diese Bedingungen gelten für das Spiel {{ setting('title') }} und für den Kauf von Solarion. Dein Vertragspartner ist:</p>
@include('legal.address')

<h2>2. Das Spiel</h2>
<p>
    Das Spielen ist kostenlos. Niemand muss etwas kaufen oder Werbung ansehen. Je Person ist ein Konto gedacht. Bist du unter 18,
    brauchst du für einen Kauf die Erlaubnis deiner Eltern.
</p>
<p>
    Spiele fair und respektvoll. Betrug, automatisiertes Spielen und Beleidigungen sind verboten. Bei Verstößen können wir ein Konto
    sperren. Dagegen kannst du dich per E-Mail beschweren.
</p>
<p>
    Wir entwickeln das Spiel weiter und können Regeln und Werte ändern, wenn es dafür einen guten Grund gibt, zum Beispiel ein
    faires Gleichgewicht. Das Spiel kann wegen Wartung kurz nicht erreichbar sein.
</p>

<h2>3. Solarion</h2>
<p>
    Solarion ist eine Spielwährung. Man findet sie im Spiel und kann sie kaufen. Sie gilt nur in diesem Spiel und im
    Hauptspiel, nicht in den Saisons. Sie lässt sich nicht in Geld umtauschen und nicht auf andere Konten übertragen. Du
    bekommst das Recht, sie im Spiel zu benutzen.
</p>

<h2>4. Kauf und Preise</h2>
<p>
    Du wählst ein Paket, stimmst der sofortigen Lieferung zu und drückst „Zahlungspflichtig bestellen“. Danach bezahlst du bei Stripe
    oder PayPal. Mit deiner Zahlung kommt der Vertrag zustande. Fehler kannst du bis dahin jederzeit durch Abbrechen
    korrigieren. Der Vertrag wird auf Deutsch oder Englisch geschlossen, je nach deiner Einstellung. Du bekommst ihn per E-Mail, wir
    speichern die Angaben zum Kauf.
</p>
<p>
    Kaufst du in der App über Google Play, zeigt dir Google den Preis und die Kaufbestätigung und schickt dir die Quittung. Dann gelten für
    Bezahlung und Rückzahlung zusätzlich die Bedingungen von Google Play. Kaufst du in der App für iPhone oder iPad, gilt dasselbe mit Apple und
    den Bedingungen des App Store.
</p>
<p>
    Alle Preise sind Endpreise in Euro.
    @if (config('game.shop.tax'))
        {{ __('messages.shop.tax.'.config('game.shop.tax')) }}
    @endif
    Es gibt keine Versandkosten und kein Abo.
    @if (config('game.shop.monthly_limit'))
        Zu deinem Schutz kannst du in 30 Tagen höchstens {{ config('game.shop.monthly_limit') }} Euro ausgeben.
    @endif
</p>

<h2>5. Lieferung</h2>
<p>Wir schreiben das Solarion sofort gut, sobald der Zahlungsdienst die Zahlung bestätigt. Das dauert meist nur Sekunden.</p>

<h2>6. Widerruf und Rückzahlung</h2>
<p>
    Alles zum Widerruf steht auf der Seite <a href="{{ route('withdrawal') }}">Widerruf</a>. Wird eine Zahlung zurückgegeben, ziehen wir
    das Solarion wieder ab.
</p>

<h2>7. Mängel und Haftung</h2>
<p>
    Für Mängel gelten die gesetzlichen Rechte. Wir haften unbeschränkt bei Vorsatz und grober Fahrlässigkeit, bei Schäden an Leben,
    Körper und Gesundheit und nach dem Produkthaftungsgesetz. Bei leichter Fahrlässigkeit haften wir nur für wesentliche Pflichten aus
    dem Vertrag und nur für den typischen, vorhersehbaren Schaden.
</p>

<h2>8. Ende</h2>
<p>
    Du kannst dein Konto jederzeit in den Einstellungen löschen. Nicht verbrauchtes Solarion verfällt dann. Wollen wir das Spiel
    beenden, sagen wir das mindestens 30 Tage vorher im Spiel und verkaufen ab dann kein Solarion mehr. Deine gesetzlichen
    Rechte wegen bezahltem Solarion bleiben bestehen.
</p>

<h2>9. Schluss</h2>
<p>
    Es gilt deutsches Recht. Schützt dich das Recht deines Wohnlandes besser, gilt es zusätzlich. Wir nehmen nicht an
    Streitbeilegungsverfahren vor einer Verbraucherschlichtungsstelle teil und sind dazu nicht verpflichtet. Stand: Dezember 2026.
</p>
