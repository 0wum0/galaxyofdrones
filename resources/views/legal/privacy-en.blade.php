@php
    $model = app(App\Support\LanguageModel::class);
    $services = config('game.story.is_enabled')
        ? array_map(fn ($provider) => App\Support\LanguageModel::PROVIDERS[$provider]['title'], $model->providers())
        : [];
@endphp

<h2>Who is responsible?</h2>
@include('legal.address')

<h2>In short</h2>
<p>
    We only store what the game needs. There are no ads, no statistics services of others and no tracking. Fonts, icons and images
    come from our own server. You can delete your account at any time.
</p>

<h2>Visiting the website</h2>
<p>
    The website is hosted by Hostinger (Hostinger International Ltd., 61 Lordou Vironos Street, 6023 Larnaca, Cyprus). With
    every request the server processes your IP address, the date and time, the requested address and the details of your
    browser. This is needed to deliver the page and to stop attacks (Art. 6(1)(f) GDPR, our legitimate interest is a
    secure service).
</p>

<h2>Your account and the game</h2>
<p>For your account and for playing we store:</p>
<ul>
    <li>username, email address and your password (only as a hash)</li>
    <li>the time of your registration and last login and your settings</li>
    @if (config('game.statistic.is_enabled'))
        <li>the days on which you played, without the time and for 100 days at most (see “Statistics”)</li>
    @endif
    <li>your progress, for example planets, fleets, battles, trade and alliance</li>
    <li>your messages to other players and in the alliance chat</li>
</ul>
<p>
    The game does not work without this data (Art. 6(1)(b) GDPR). Other players see your username and your progress, but
    never your email address.
    @if (config('game.news.is_enabled') && config('game.news.is_public'))
        Usernames can also be part of the news on the start page.
    @endif
</p>
<p>
    We send you emails to confirm your address or to reset your password. You can turn off the notifications about new
    messages in the settings.
</p>

<h2>Cookies and storage in the browser</h2>
<p>
    We only use cookies that are technically necessary: for the session, the protection against forged requests, staying
    logged in and the selected galaxy. Settings like sound and effects and the images of the app are stored in your
    browser. No consent is needed for this (§ 25(2) TDDDG).
</p>

@if (config('game.push.is_enabled'))
    <h2>Push messages</h2>
    <p>
        Only if you turn them on, we store the push address of your device. The encrypted message goes through the service
        of your browser, for example of Google, Apple, Mozilla or Microsoft, also in the USA. This is based on your consent
        (Art. 6(1)(a) GDPR). You can turn them off in the settings at any time.
    </p>
@endif

@if (config('game.statistic.is_enabled'))
    <h2>Statistics</h2>
    <p>
        We count how many players were here on a day, whether new players come back and which parts of the game are used. For
        this we remember the day with your account and evaluate the progress. This only happens on our server, and we only see
        totals (Art. 6(1)(f) GDPR, our interest is to improve the game). You can object to this.
    </p>
@endif

@if (config('game.share.is_enabled'))
    <h2>Shared battles</h2>
    <p>
        If you share a battle, everybody with the link can watch it. It shows your username, the drones, the buildings that
        were hit and the result. Only players who are logged in see the name of the other player. We count how often the link
        is opened, but not by whom. You can turn off the link in the battle log at any time (Art. 6(1)(f) GDPR, our interest
        is the exchange about the game).
    </p>
@endif

<h2>Discord</h2>
<p>
    If you enter your own Discord webhook in the settings, we send the selected events to Discord (Discord Inc., USA). This
    only happens at your request and can be turned off there.
    @if (config('game.news.is_enabled') && config('game.news.discord_url'))
        The news of the galaxy with the usernames are also posted in our own Discord channel (Art. 6(1)(f) GDPR, our
        interest is the exchange in the community).
    @endif
</p>

@if ($services)
    <h2>Battle reports with artificial intelligence</h2>
    <p>
        Some battle reports are told by a language model. For this we send the facts of the battle with the usernames and
        the names of the planets to: {{ implode(', ', $services) }}. These services can be in the USA. We do not share
        email addresses or private messages. This is based on our legitimate interest in varied reports (Art. 6(1)(f)
        GDPR).
    </p>
@endif

@if (config('game.referral.is_enabled'))
    <h2>Inviting friends</h2>
    <p>
        The invitation link contains the username of the person who invites you. If you use such a link, we remember it for
        the session. If you then create an account, we store who has invited you. This person sees your username and your
        level and gets a reward in the game (Art. 6(1)(f) GDPR, our interest is that friends play together). Something is
        only sent to WhatsApp or other services if you share it there yourself.
    </p>
@endif

<h2>Reports and blocks</h2>
<p>
    If a player is reported, we store the report with the reason, both players and a copy of the reported text. The other
    player does not learn who has sent it. Closed reports are deleted after
    {{ App\Game\ModerationManager::KEEP_DAYS }} days (Art. 6(1)(c) and (f) GDPR, our interest is a fair community).
</p>

<h2>How long do we store it?</h2>
<p>
    Your data is stored as long as your account exists. If you delete it in the settings under “Profile”, the account, the
    progress and the messages disappear immediately. We replace your name in the texts of other players. The backups on our
    server still have the data for at most {{ max(1, (int) config('game.backup.keep_days')) + 1 }} days. So that a backup
    does not bring back a deleted account, we remember only its number for {{ App\Game\AccountManager::KEEP_DAYS }} days.
</p>

<h2>Your rights</h2>
<p>
    You have the right of access, rectification, erasure, restriction of processing and data portability. You can object to
    processing that is based on a legitimate interest. You can withdraw a consent for the future at any time. Just write us
    an email. You can also complain to a data protection authority, for example where you live.
</p>

@if ($legal['privacy_text'])
    <h2>More information</h2>
    <p>{!! nl2br(e($legal['privacy_text'])) !!}</p>
@endif
