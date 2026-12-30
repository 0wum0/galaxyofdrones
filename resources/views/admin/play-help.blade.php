{{-- How to set up the purchases and the achievements of the Android app. --}}
<div class="intro">
    <img src="{{ App\Game\NewsManager::image('shop-vault') }}" alt="">
    <div>
        <p><strong>Käufe in der App</strong> laufen über Google Play, dort bezahlen Spieler zum Beispiel mit Google Pay. Das geht nur, wenn die App in der <a href="https://play.google.com/console" target="_blank" rel="noopener">Play Console</a> steht und von dort installiert wurde. In dieser Version zeigt der Shop kein Stripe und kein PayPal, das verlangt Google.</p>
        <p><strong>1.</strong> In der Play Console ein Zahlungsprofil anlegen. <strong>2.</strong> Unter „Monetarisieren“ → „Einmalige Produkte“ diese Produkte anlegen und aktivieren, die Produkt-ID muss genau stimmen:</p>
        <ul>
            @foreach (app(App\Game\ShopManager::class)->packs() as $pack)
                <li><code>{{ $pack['product'] }}</code>: {{ $pack['solarion'] }} Solarion für {{ $pack['price'] }}</li>
            @endforeach
        </ul>
        <p><strong>3.</strong> In der <a href="https://console.cloud.google.com/iam-admin/serviceaccounts" target="_blank" rel="noopener">Google Cloud Console</a> die „Google Play Android Developer API“ einschalten, ein Dienstkonto anlegen und dafür einen Schlüssel als JSON-Datei herunterladen. <strong>4.</strong> In der Play Console unter „Nutzer und Berechtigungen“ die E-Mail-Adresse des Dienstkontos einladen, mit den Rechten „Finanzdaten ansehen“ und „Bestellungen und Abos verwalten“. <strong>5.</strong> Den Inhalt der Datei unten einfügen. <strong>6.</strong> Weiter unten den Shop öffnen.</p>
        <p><strong>Play Games:</strong> Dafür braucht die App die Projekt-ID aus „Play-Spieldienste“. Sie ist kein Geheimnis, kommt aber in die App selbst. Erfolge legst du dort mit einer fertigen ZIP-Datei auf einmal an, dazu drei Bestenlisten mit den englischen Namen <code>Experience</code>, <code>Won battles</code> und <code>Planets</code>.</p>
    </div>
</div>
