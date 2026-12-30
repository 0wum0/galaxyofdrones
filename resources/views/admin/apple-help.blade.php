{{-- How to set up the app for iPhone and iPad. --}}
<div class="intro">
    <img src="{{ App\Game\NewsManager::image('shop-vault') }}" alt="">
    <div>
        <p><strong>Die App für iPhone und iPad</strong> gibt es nur über Apple. Dafür brauchst du das <a href="https://developer.apple.com/programs/enroll/" target="_blank" rel="noopener">Apple Developer Program</a>. In der App zeigt der Shop nur Käufe über Apple, zum Beispiel mit Apple Pay. Das verlangt Apple.</p>
        <p><strong>1.</strong> Die Team-ID unten eintragen. <strong>2.</strong> In <a href="https://appstoreconnect.apple.com" target="_blank" rel="noopener">App Store Connect</a> unter „In-App-Käufe“ diese Produkte der Art „Verbrauchbar“ anlegen, die Produkt-ID muss genau stimmen:</p>
        <ul>
            @foreach (app(App\Game\ShopManager::class)->packs() as $pack)
                <li><code>{{ $pack['product'] }}</code>: {{ $pack['solarion'] }} Solarion für {{ $pack['price'] }}</li>
            @endforeach
        </ul>
        <p><strong>3.</strong> Unter „App-Informationen“ → „App-Store-Servermitteilungen“ für Produktion und Sandbox diese Adresse eintragen, Version 2: <code>{{ route('shop_webhook', 'apple') }}</code>. Darüber meldet Apple zurückgegebenes Geld. <strong>4.</strong> Den Push-Schlüssel unten eintragen. <strong>5.</strong> Weiter unten den Shop öffnen.</p>
        <p><strong>Game Center:</strong> Produkte, 54 Erfolge und drei Bestenlisten kann das Skript <code>ios/Tools/store.py</code> aus dem Projekt auf einmal anlegen.</p>
    </div>
</div>
