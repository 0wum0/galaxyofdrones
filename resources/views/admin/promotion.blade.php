@extends('admin.layout')

@section('subtitle', 'Bekannter werden')

@section('content')
    @include('admin.hero', ['title' => 'Bekannter werden', 'image' => 'banner-invite', 'text' => 'Bei Google gefunden werden und neue Spieler gewinnen.'])

    <section class="panel">
        <h2><i class="fas fa-search"></i> Bei Google anmelden</h2>
        <p>
            Wer die Adresse des Spiels öffnet, sieht jetzt eine Startseite mit Bildern. Dazu gibt es
            <a href="{{ route('guide') }}" target="_blank">öffentliche Hilfeseiten</a>, die Google lesen kann.
            Damit Google sie schneller findet, meldest du das Spiel einmal an. Das kostet nichts.
        </p>
        @if ($isConfirmed)
            <p class="notice notice-success"><i class="fas fa-check-circle"></i> Dein Bestätigungscode ist eingetragen.</p>
        @endif
        <ol class="promotion-steps">
            <li>Öffne <a href="https://search.google.com/search-console" target="_blank" rel="noopener">search.google.com/search-console</a> und melde dich mit deinem Google-Konto an.</li>
            <li>Wähle „URL-Präfix“ und trage <code>{{ url('/') }}</code> ein.</li>
            <li>Wähle „HTML-Tag“. Kopiere nur den Teil zwischen den Anführungszeichen hinter <code>content=</code>.</li>
            <li>Füge ihn hier unter <a href="{{ route('admin_settings') }}#google">Einstellungen</a> ein und speichere.</li>
            <li>Klicke bei Google auf „Bestätigen“.</li>
            <li>Öffne dort links „Sitemaps“, trage <code>sitemap.xml</code> ein und klicke auf „Senden“.</li>
        </ol>
        <p class="muted">Danach dauert es ein paar Tage bis Wochen, bis die Seiten in der Suche auftauchen. Einen festen Platz kann niemand versprechen.</p>
    </section>

    <section class="panel">
        <h2><i class="fas fa-video"></i> Videos für TikTok, Instagram und YouTube</h2>
        <p>Lade ein Video herunter, kopiere den Text und veröffentliche beides. Am besten ein Video alle paar Tage.</p>
        <div class="promotion">
            @foreach ($videos as $name => [$title, $post])
                <article>
                    <video src="{{ mix("videos/{$name}.mp4") }}" poster="{{ App\Game\NewsManager::image($name) }}" controls preload="none" playsinline></video>
                    <h3>{{ $title }}</h3>
                    <textarea class="form-control" rows="7" readonly aria-label="Text zu {{ $title }}">{{ $post }}</textarea>
                    <div class="promotion-buttons">
                        <a href="{{ mix("videos/{$name}.mp4") }}" download="{{ $name }}.mp4" class="btn btn-primary"><i class="fas fa-download"></i> Laden</a>
                        <button type="button" class="btn btn-secondary" data-copy><i class="fas fa-copy"></i> <span>Text kopieren</span></button>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <h2><i class="fas fa-images"></i> Bilder für Instagram</h2>
        <p>Du kannst sie einzeln zeigen oder alle vier in einem Beitrag zum Durchwischen.</p>
        <div class="promotion">
            @foreach ($pictures as $name => $title)
                <article>
                    <img src="{{ App\Game\NewsManager::image($name) }}" alt="{{ $title }}" loading="lazy">
                    <a href="{{ App\Game\NewsManager::image($name) }}" download="{{ $name }}.jpg" class="btn btn-primary"><i class="fas fa-download"></i> {{ $title }}</a>
                </article>
            @endforeach
        </div>
        <article class="promotion-text">
            <textarea class="form-control" rows="7" readonly aria-label="Text zu den Bildern">{{ $text }}</textarea>
            <button type="button" class="btn btn-secondary" data-copy><i class="fas fa-copy"></i> <span>Text kopieren</span></button>
        </article>
    </section>

    <section class="panel">
        <h2><i class="fas fa-lightbulb"></i> Das hilft</h2>
        <ul>
            <li>Trage die Adresse des Spiels in dein Profil ein. In den Texten selbst kann man sie dort nicht antippen.</li>
            <li>Antworte auf Kommentare. Dann zeigen TikTok und Instagram dein Video öfter.</li>
            <li>Figuren und Stimmen hat eine KI erstellt. TikTok und Instagram haben beim Hochladen einen Schalter für KI-Inhalte. Schalte ihn ein.</li>
            <li>Es ist Werbung für dein eigenes Spiel. Auch dafür gibt es einen Schalter („Deine Marke“).</li>
        </ul>
    </section>
@endsection

@push('javascripts')
    <script>
        document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', () => {
            const area = button.closest('article').querySelector('textarea');
            area.select();
            (navigator.clipboard ? navigator.clipboard.writeText(area.value) : Promise.reject())
                .catch(() => document.execCommand('copy'))
                .then(() => { button.querySelector('span').textContent = 'Kopiert'; });
        }));
    </script>
@endpush
