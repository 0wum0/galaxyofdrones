<h2>Angaben gemäß § 5 DDG</h2>
@include('legal.address')

<h2>Verantwortlich für den Inhalt</h2>
<p>{{ $legal['name'] }}, Anschrift wie oben</p>

@if ($legal['imprint_text'])
    <p>{!! nl2br(e($legal['imprint_text'])) !!}</p>
@endif

<h2>Inhalte melden</h2>
<p>
    Beleidigungen, Hetze oder andere verbotene Inhalte kannst du direkt im Spiel melden: im Profil eines Spielers, bei
    einer Nachricht oder im Allianz-Chat. Ohne Konto schreibst du uns eine E-Mail an die Adresse oben.
</p>
