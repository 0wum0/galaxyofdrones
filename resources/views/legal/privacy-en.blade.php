@php
    $model = app(App\Support\LanguageModel::class);
    $services = config('game.story.is_enabled')
        ? array_map(fn ($provider) => App\Support\LanguageModel::PROVIDERS[$provider]['title'], $model->providers())
        : [];
    $hasAds = App\Game\AdManager::isEnabled();
@endphp

<h2>Who is responsible?</h2>
@include('legal.address')

<h2>In short</h2>
<p>
    We only store what the game needs. There are no statistics services of others.
    @if ($hasAds)
        You only see ads if you start them yourself.
    @else
        There are no ads and no tracking.
    @endif
    Fonts, icons and images
    come from our own server. You can delete your account at any time.
</p>

<h2>Visiting the website</h2>
<p>
    The website is hosted by Hostinger (Hostinger International Ltd., 61 Lordou Vironos Street, 6023 Larnaca, Cyprus). With
    every request the server processes your IP address, the date and time, the requested address and the details of your
    browser. This is needed to deliver the page and to stop attacks (Art. 6(1)(f) GDPR, our legitimate interest is a
    secure service).
</p>
<p>
    Hostinger processes the data on our behalf (Art. 28 GDPR). The connection to the website is encrypted. If there is an
    error in the game, the server writes a technical log. It can contain the number of your account. We delete these logs
    after 14 days.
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
    <li>your posts in the forum and your requests to the support</li>
</ul>
<p>
    The game does not work without this data, and we cannot give you an account (Art. 6(1)(b) GDPR). Other players see your username and your progress, but
    never your email address.
    @if (config('game.news.is_enabled') && config('game.news.is_public'))
        Usernames can also be part of the news on the start page.
    @endif
</p>
<p>
    We send you emails to confirm your address or to reset your password. You can turn off the notifications about new
    messages in the settings.
</p>
<p>
    The game management can read messages and the alliance chat. We only do this if there is a reason, for example a report or
    a technical error (Art. 6(1)(f) GDPR, our interest is a safe community). So do not write anything confidential in the
    messages.
</p>
<p>
    Are you under 16? Then please talk to your parents before you create an account.
</p>

<h2>If you write to us</h2>
<p>
    If you send us an email, we only use your details to answer you (Art. 6(1)(b) or (f) GDPR, our interest is to answer your
    question). The mailbox is also hosted by Hostinger. We delete the email when everything is settled and no law requires us
    to keep it.
</p>

<h2>Cookies and storage in the browser</h2>
<p>
    We only use cookies that are technically necessary: for the session, the protection against forged requests, staying
    logged in and the selected galaxy. Settings like sound and effects and the images of the app are stored in your
    browser. No consent is needed for this (§ 25(2) TDDDG).
</p>
<p>
    The session cookie expires when you are inactive for a while. The cookie for staying logged in is valid for 400 days at
    most and disappears when you log out. You can also delete everything in your browser at any time.
</p>

<h2>Speech output</h2>
<p>
    Many sentences are recordings from our own server that were made by a speech AI. None of your data goes to others for
    this. Your browser speaks the other sentences. We choose a voice that is stored on your device. If there is none, the browser can send the text to its manufacturer, for example Google or Microsoft. We have no
    influence on this. We do not record any sound.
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
    If you enter your own Discord webhook in the settings, we send the selected events to Discord (Discord
    Netherlands B.V., Netherlands, and Discord Inc., USA). This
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

@if ($hasAds)
    <h2>Voluntary ads</h2>
    <p>
        You can watch ads and get Solarion for it. Only if you tap on it and agree, your browser loads the ad from Google
        (Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Ireland). Google then gets your IP address and details of
        your device and can set cookies, also in the USA (Art. 6(1)(a) GDPR, section 25(1) TDDDG). We ask Google for ads which are
        not tailored to you. We remember for {{ App\Game\AdManager::KEEP_DAYS }} days when you have seen ads. You can play just as
        well without them. You withdraw your consent by not starting ads anymore and deleting the data of the website in your
        browser. More: <a href="https://policies.google.com/technologies/partner-sites" target="_blank" rel="noopener">Google</a>.
    </p>
@endif

@if (config('game.shop.is_enabled'))
    <h2>Purchases in the shop</h2>
    <p>
        You pay on the page of Stripe (Stripe Payments Europe, Limited, 1 Grand Canal Street Lower, Dublin, Ireland) or PayPal
        (PayPal (Europe) S.à r.l. et Cie, S.C.A., 22-24 Boulevard Royal, L-2449 Luxembourg). You enter your payment details there, we
        never see them. We send the pack, the price and a random number to the provider. We store the pack, the price, the time, the
        payment method, your consent and the number of the payment with your account (Art. 6(1)(b) GDPR). Tax and commercial law
        oblige us to keep records for up to ten years (Art. 6(1)(c) GDPR). If you delete your account, the purchase therefore stays
        stored without your name.
    </p>
    <p>If you use the withdrawal form, we get your name, your email address and the number of the purchase by email.</p>
@endif

<h2>Forum and support</h2>
<p>
    All players can read what you write in the forum, together with your username. You can edit or delete your posts. If you
    delete your account, the posts stay without your name, so that the conversations remain understandable.
</p>
<p>
    Only our team reads requests to the support. Within the team, only the administrators see questions about your account or
    payments. Closed requests are deleted after {{ App\Game\ModerationManager::KEEP_DAYS }} days (Art. 6(1)(b) and (f) GDPR,
    our interest is an exchange between the players and quick help).
</p>

<h2>Reports and blocks</h2>
<p>
    If a player is reported, we store the report with the reason, both players and a copy of the reported text. The other
    player does not learn who has sent it. Closed reports are deleted after
    {{ App\Game\ModerationManager::KEEP_DAYS }} days (Art. 6(1)(c) and (f) GDPR, our interest is a fair community).
</p>

<h2>Who receives data, and does it go to the USA?</h2>
<p>
    We do not sell data. Apart from the services named here, only those who may demand it by law receive it, for example an
    authority.
</p>
<p>
    Some of these services are based in the USA or have servers there. For companies certified under the EU-US Data Privacy
    Framework, the European Commission has found an adequate level of protection (Art. 45 GDPR). For others, the standard
    contractual clauses of the EU are the basis (Art. 46 GDPR). Even so, authorities in the USA may be able to access data in
    some cases. Write to us if you want to know more.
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
<p>
    No computer alone makes decisions with legal effect here. A human always decides about blocks.
</p>

@if ($legal['privacy_text'])
    <h2>More information</h2>
    <p>{!! nl2br(e($legal['privacy_text'])) !!}</p>
@endif

<h2>Changes</h2>
<p>
    If the game changes, we update this text. Last updated: December 2026.
</p>
