<p>
    Diese Seite gilt für das Spiel <strong>Galaxy of Drones</strong> (galaxyofdrones.eu) und seine Apps für Android,
    Smartwatch, iPhone und iPad. Du löschst dein Konto selbst, und zwar sofort.
</p>

<h2>In der App oder im Browser</h2>
<ol>
    <li>Melde dich in der App oder <a href="{{ route('login') }}">hier auf der Website</a> an. Dafür brauchst du keine App.</li>
    <li>Öffne die Einstellungen (Zahnrad) und dort „Profil“.</li>
    <li>Tippe unten auf „{{ __('messages.account.delete') }}“.</li>
    <li>Gib dein Passwort ein, setze den Haken und tippe auf „{{ __('messages.account.submit') }}“.</li>
</ol>
<p>Passwort vergessen? <a href="{{ route('password.request') }}">Lege zuerst ein neues fest.</a></p>

<h2>Per E-Mail</h2>
<p>
    Kommst du nicht mehr in dein Konto, schreib von der E-Mail-Adresse deines Kontos an
    <a href="mailto:{{ $legal['email'] }}?subject=Konto%20l%C3%B6schen">{{ $legal['email'] }}</a>. Nenne deinen
    Benutzernamen. Wir löschen das Konto spätestens innerhalb eines Monats und sagen dir Bescheid.
</p>

<h2>Was gelöscht wird</h2>
<ul>
    <li>dein Konto mit Benutzername, E-Mail-Adresse und Passwort</li>
    <li>dein Spielstand: Planeten, Flotten, Forschung, Erfolge und Solarion</li>
    <li>deine Nachrichten, Chat-Beiträge und Freunde</li>
    <li>dein Profilbild und die Adressen deiner Geräte für Push-Nachrichten</li>
</ul>

<h2>Was bleibt und wie lange</h2>
<ul>
    <li>Beiträge im Forum bleiben ohne deinen Namen stehen, damit die Gespräche verständlich bleiben.</li>
    <li>Belege über Käufe müssen wir nach dem Gesetz bis zu zehn Jahre aufheben, ohne deinen Benutzernamen.</li>
    <li>Sicherungen des Servers enthalten deine Daten noch höchstens {{ max(1, (int) config('game.backup.keep_days')) + 1 }} Tage.</li>
    <li>Wir merken uns {{ App\Game\AccountManager::KEEP_DAYS }} Tage lang die Nummer deines Kontos, damit keine Sicherung es zurückbringt.</li>
</ul>
<p>
    Du möchtest nur einen Teil deiner Daten löschen, zum Beispiel dein Profilbild, einen Chat-Beitrag oder die Push-Adresse? Das
    geht in den Einstellungen, ohne dein Konto zu löschen, oder per E-Mail an uns.
</p>
<p>Mehr dazu steht in der <a href="{{ route('privacy') }}">Datenschutzerklärung</a>.</p>
