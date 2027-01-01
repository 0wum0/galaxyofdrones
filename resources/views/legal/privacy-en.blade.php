@php
    $model = app(App\Support\LanguageModel::class);
    $services = config('game.story.is_enabled')
        ? array_map(fn ($provider) => App\Support\LanguageModel::PROVIDERS[$provider]['title'], $model->providers())
        : [];
    $translators = App\Game\ChatManager::isEnabled()
        ? array_map(fn ($provider) => App\Support\LanguageModel::PROVIDERS[$provider]['title'], app(App\Game\ChatManager::class)->providers())
        : [];
    $hasAds = App\Game\AdManager::isGoogleEnabled();
@endphp

<h2>Who is responsible?</h2>
@include('legal.address')

<h2>In short</h2>
<p>
    We only store what the game needs. There are no statistics services of others.
    You only see ads if you start them yourself, and ads of Google only if you agree before.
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
    <li>if you turn on the two-factor login: the key for your app (encrypted) and your emergency codes (as a check value), until you turn it off</li>
    <li>the time of your registration and last login and your settings</li>
    @if (config('game.statistic.is_enabled'))
        <li>your play time, and for every day the play time, the hours, the number of actions and the kind of device, for 100 days at most (see “Statistics”)</li>
        <li>when you were here for the last time</li>
    @endif
    <li>your progress, for example planets, fleets, battles, trade and alliance</li>
    <li>your profile picture and the logo of your alliance if you choose one</li>
    <li>what the members of your alliance send each other: sender, recipient, kind and value, for 60 days</li>
    <li>your messages to other players and in the alliance chat</li>
    @if (App\Game\ChatManager::isEnabled())
        <li>your messages and reactions in the global chat for {{ config('game.chat.keep_days') }} days. All players can read them.</li>
    @endif
    <li>your posts in the forum and your requests to the support</li>
</ul>
<p>
    The game does not work without this data, and we cannot give you an account (Art. 6(1)(b) GDPR). Other players see your username, your
    profile picture and your progress, but never your email address. Members of your alliance also see if you are online, when you
    were here for the last time and what you have given to the alliance.
    In the ranking and on your player card all players see your place, your achievements, your planets, the number of your battles
    in the last {{ App\Game\ProfileManager::DAYS }} days and the history of your experience. We store this history for {{ App\Game\RankManager::KEEP_DAYS }} days. It also shows if you
    are online. You can turn that off at any time in the settings under “Profile” (Art. 6(1)(f) GDPR, our interest is that
    players find each other).
    Only you can see your list of friends. Friends also see the names and places of your planets and your flying fleets, so that you can help each other. We remember on which day you have given each other the last present. Friends see if you are online and when you were here for the last time, as long as you have not turned that off.
    In the weekly tournament everyone sees your points and your place. The results and cups are stored until you delete your account.
    @if (config('game.news.is_enabled') && config('game.news.is_public'))
        Usernames can also be part of the news on the start page.
    @endif
</p>
<p>
    We send you emails to confirm your address or to reset your password. You can turn off the notifications about new
    messages and news in the settings. If something important is about your account, for example a new address of the game, we
    send you an email anyway (Art. 6(1)(b) GDPR). We store which of these emails we have already sent to you, so that you do not
    get one twice.
</p>
<p>
    The game management can read messages and the chats. We only do this if there is a reason, for example a report or
    a technical error (Art. 6(1)(f) GDPR, our interest is a safe community). So do not write anything confidential in the
    messages.
</p>
<p>
    If you upload a picture of your own, your browser already makes it small. We only store the small picture without the place and other
    hidden details. Everybody with the address of the picture can see it. If you choose another one or delete your account, we delete the
    file. Only upload pictures which you are allowed to use. Our team can remove unsuitable pictures.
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
    browser. No consent is needed for this (§ 25(2) TDDDG). Only if you agree to ads, cookies and similar identifiers of Google
    are added (see <a href="#werbung">“Voluntary ads of Google”</a>).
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

@if (config('game.return.is_enabled'))
    <h2>Reminders by email</h2>
    <p>
        Only if you have agreed in the game, we write to you after you have been away for several days: two emails at most, each with
        a gift. For this we use your email address, your player name and the time of your last visit, and we remember when you
        agreed. This is based on your consent (Art. 6(1)(a) GDPR, section 7(2) of the German UWG). You can withdraw it at any time:
        with the link in every email or in the settings on “Profile”.
    </p>
@endif

<h2>Smartwatch</h2>
<p>
    Only if you connect a watch to your account, we store its name (the model), a hash of its key and when you last used it. The app on
    the watch loads your game from our server and keeps it on the watch until you disconnect it. This is based on the performance of
    the contract (Art. 6(1)(b) GDPR). You can disconnect the watch at any time in the settings on “Smartwatch”, then we delete this data.
</p>

@if (config('game.push.is_enabled'))
    <h2>Push messages</h2>
    <p>
        Only if you turn them on, we store the push address of your device. You choose what we notify you about, for
        example in the evening about your daily reward. For this we remember your days in a row. The encrypted message goes through the service
        of your browser, for example of Google, Apple, Mozilla or Microsoft, also in the USA. In our app for Android it goes through Google. This is based on your consent
        (Art. 6(1)(a) GDPR). You can turn them off in the settings at any time.
    </p>
@endif

@if (config('game.statistic.is_enabled'))
    <h2>Statistics</h2>
    <p>
        We measure how long and in which hours of a day people play, how many actions there are and whether on a phone, a tablet or a computer. We
        also count whether new players come back and which parts of the game are used. The game management sees totals, who is online and a
        ranking of the players with the most play time. This only happens on our server, no other service gets anything of it. The basis is
        our legitimate interest to improve the game, to plan the operation and to keep it fair (Art. 6(1)(f) GDPR). We delete the details of the days after 100 days
        and the total play time with your account. You can object to this.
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

@if ($translators)
    <h2>Translation in the chat</h2>
    <p>
        The chat has a button for translating. If somebody who may read the message uses it, we send its text to: {{ implode(', ', $translators) }}.
        These services can be in the USA. We do not send usernames, email addresses or private messages of the mailbox
        for this. So please do not write anything confidential in the chat. We remember the translation for one day. This is based on our legitimate interest that
        players with different languages understand each other (Art. 6(1)(f) GDPR).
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

<h2 id="eigene-werbung">Our own ads in the game</h2>
<p>
    You can voluntarily watch ads which we have put into the game ourselves and get Solarion for it. The picture, the video and the text come from our own
    server. No data goes to the advertiser, and no cookies are set. Only when you tap on the button in the ad, your browser opens the other
    website. Its privacy policy applies there.
</p>
<p>
    We count how often an ad was seen and tapped, but not who has tapped it. With your account we store for {{ App\Game\AdManager::KEEP_DAYS }} days when you have seen which ad, so that the
    reward only comes once and the limit per day is right (Art. 6(1)(b) and (f) GDPR, our interest is the protection against abuse).
</p>

<h2 id="werbung">Voluntary ads of Google</h2>
@unless ($hasAds)
    <p><strong>At the moment the ads of Google are turned off, and your browser loads nothing from Google.</strong> This section applies as soon as we turn them on.</p>
@endunless
<p>
    <strong>What happens?</strong> You can voluntarily watch an ad and get Solarion for it. For this we use Google AdSense with the
    “H5 Games Ads”. The provider is Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Ireland. Ads never
    start by themselves.
</p>
<p>
    <strong>When is data transferred?</strong> Only when you tap on “Watch ad” and agree in the window after it. Before that there is no
    connection to Google. After your consent your browser loads the program of Google (from googlesyndication.com, doubleclick.net and other
    addresses of Google) and the ad.
</p>
<p><strong>Which data does Google get?</strong></p>
<ul>
    <li>your IP address and from it your approximate location, for example the country or the region</li>
    <li>details of your device, operating system, browser, language and screen</li>
    <li>the address of our website, the date and the time</li>
    <li>which ad you have seen, tapped, watched to the end or closed</li>
    <li>cookies and similar identifiers which Google stores or reads in your browser</li>
</ul>
<p>
    We do not give your username, your email address or your progress to Google. If you are logged in to Google in the same browser, Google may be
    able to connect the request with your Google account.
</p>
<p>
    <strong>What for?</strong> To deliver the ad, to limit how often it is shown, to measure if it was seen, for the billing and to prevent
    fraud. For every ad we ask Google for <strong>non-personalized ads</strong>. They depend on the content of the page and your approximate location, not on
    your past behavior. Google uses cookies or similar identifiers for them, too: for the frequency, for aggregated reports and against fraud.
</p>
<p>
    <strong>The legal basis</strong> is your consent (Art. 6(1)(a) GDPR and, for cookies and similar techniques, § 25(1) TDDDG). It is voluntary.
    Without it you can use the whole game just as well, you only do not get the Solarion for the ads. If you are under 16, your parents have to agree.
</p>
<p>
    <strong>Who is responsible?</strong> We are responsible for including the ads. Google itself decides what it does with the data afterwards and is a
    controller of its own for this. Google can pass data on to Google LLC in the USA and to advertising partners involved. Google states that it is certified under the
    EU-US Data Privacy Framework (Art. 45 GDPR) and also uses standard contractual clauses (Art. 46 GDPR).
</p>
<p>
    <strong>How long?</strong> According to its own information, Google anonymizes advertising logs by removing parts of the IP address after 9 months and cookie
    information after 18 months. Some cookies can be valid for more than a year. We have no influence on this. We ourselves store with your account for
    {{ App\Game\AdManager::KEEP_DAYS }} days when you have started an ad and watched it to the end, so that the reward only comes once and the limit per day is right
    (Art. 6(1)(b) and (f) GDPR, our interest is the protection against abuse). Your consent with its date is only in the storage of your browser.
</p>
<p>
    <strong>How to withdraw your consent:</strong> with the button here, or in the game in the settings under “Profile” and in the shop. It works at once for this
    device. We then delete the identifiers which Google has stored on our website. You delete cookies on the addresses of Google itself in your
    browser. Everything before that remains lawful.
</p>
@include('partials.ad-consent')
<p>
    More from Google:
    <a href="https://policies.google.com/technologies/partner-sites" target="_blank" rel="noopener">How Google uses data from partner websites</a>,
    <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">privacy policy</a>,
    <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener">ads and cookies</a>,
    <a href="https://myadcenter.google.com/" target="_blank" rel="noopener">ad settings</a>.
</p>

<h2 id="app">Google in the Android app</h2>
<p>
    This section only applies in our Android app from version 1.1 on. The provider is Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Ireland.
</p>
<p>
    <strong>Google Play:</strong> If you get the app from Google Play, Google processes your Google account, your device and the installation as a controller of
    its own. There we only see numbers and, if you allow Android to share usage and diagnostics data, reports about crashes without your name. If you write a
    review, we see it with the name that Google shows with it (Art. 6(1)(f) GDPR, our interest is an app without errors).
</p>
<p>
    <strong>No Google login:</strong> In the game you only sign in with your game account. We get neither the name nor the email address of your Google account.
</p>
<p>
    <strong>Ads (Google AdMob):</strong> They only start if you tap on “Watch ad”. Google then asks for your consent in a window of its own. For this and
    for the ad, Google gets your IP address and from it your rough location, details of your device and the app, the advertising ID of your phone and an identifier for our
    app (app set ID), which ad you have seen or tapped on, and technical data, for example about crashes. You decide in
    that window if the ads are personalized. The legal basis is your consent (Art. 6(1)(a) GDPR, § 25(1) TDDDG). You change it in the shop or in the settings under
    “Profile”. You can delete the advertising ID in the settings of Android. Everything else is explained under <a href="#werbung">ads of Google</a>.
</p>
<p>
    <strong>Purchases (Google Play):</strong> If you pay in the app, you buy through Google Play, for example with Google Pay. We never see your payment
    details. Google gets the pack and two identifiers without your name from us. We get the order number and whether it was paid, and store both with the pack, the
    time and your consent with your account (Art. 6(1)(b) and (c) GDPR). When the app starts, it asks Google Play if a paid pack is still open.
</p>
<p>
    <strong>Google Play Games:</strong> If you have a profile there, Google signs you in when the app starts, otherwise only when you tap on “Connect” in the
    game. We then transfer your achievements, your experience, your won battles and the number of your planets to your profile there. You decide in Google Play Games who can see
    this. We do not connect your profile of Google with your game account, and we store nothing of it. The legal basis is our interest in offering the usual features of Android games (Art. 6(1)(f) GDPR). You can turn it off in the settings of Google Play Games.
</p>

<h2 id="ios">Apple and Google in the app for iPhone and iPad</h2>
<p>
    This section only applies in our app from the App Store. The provider of the services of Apple is Apple Distribution International Ltd.,
    Hollyhill Industrial Estate, Hollyhill, Cork, Ireland.
</p>
<p>
    <strong>Messages:</strong> If you allow notifications, Apple gives your device an address. We store it with your account and send the messages
    through Apple to your device. Apple gets the title and the text of the message. The legal basis is your consent (Art. 6(1)(a) GDPR). You can turn them off in
    the game or in the settings of your device.
</p>
<p>
    <strong>Purchases (App Store):</strong> If you pay in the app, you buy through Apple, for example with Apple Pay. We never see your payment
    details. Apple gets the pack and a random name from us. We get a receipt with the number of the purchase and store it with the pack, the
    time and your consent with your account. Apple also tells us when it returns money (Art. 6(1)(b) and (c) GDPR).
</p>
<p>
    <strong>Game Center:</strong> If you are signed in there on your device, we transfer your achievements, your experience, your won battles and the
    number of your planets to Apple. You decide in Game Center who can see this. The legal basis is our interest in offering the usual features
    of games on the iPhone (Art. 6(1)(f) GDPR). You can turn it off in the settings of your device.
</p>
<p>
    <strong>Ads (Google AdMob):</strong> The same applies as in the <a href="#app">Android app</a>. In addition, Apple asks you if the app may track you
    across other apps. If you say no, Google does not get the advertising ID of your device. You can change this in the settings under
    “Privacy &amp; Security” → “Tracking”.
</p>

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
    If you report a bug, you send us your description, a screenshot of the game if you like, and details about your device: browser,
    screen size, language, connection, the open page and the last technical errors. The screenshot is made only in your browser, you see
    it before you send it and can leave it out. It is deleted together with the request.
</p>
<p>
    Only our team reads requests to the support. Within the team, only the administrators see questions about your account or
    payments. Closed requests are deleted after {{ App\Game\ModerationManager::KEEP_DAYS }} days (Art. 6(1)(b) and (f) GDPR,
    our interest is an exchange between the players and quick help).
</p>

@if (config('game.watch.is_enabled'))
    <h2 id="anticheat">Protection against cheating</h2>
    <p>
        To keep the game fair for everybody, the server looks for signs of cheating: for example clicks with exactly the same pause, more actions
        than a human can do, many forbidden requests, one-sided gifts or several accounts of one person.
    </p>
    <p>
        To recognize several accounts, we make a checksum with a secret key out of your IP address and the details of your browser. We do not store
        the IP address itself for this. We delete the checksums and signs after {{ App\Game\WatchManager::KEEP_DAYS }} days and closed cases after {{ App\Game\WatchManager::KEEP_CASES }} days. Only the
        administrators see the signs.
    </p>
    <p>
        The system only gives points and informs the administrators. It does not block anybody. A human always checks and decides whether
        somebody has cheated, and you can write us your point of view. The basis is our legitimate interest in a fair and secure game (Art. 6(1)(f) GDPR).
        You can object to this.
    </p>
@endif

<h2>Reports and blocks</h2>
<p>
    If a player is reported, we store the report with the reason, both players and a copy of the reported text. The other
    player does not learn who has sent it. Closed reports are deleted after
    {{ App\Game\ModerationManager::KEEP_DAYS }} days (Art. 6(1)(c) and (f) GDPR, our interest is a fair community).
    Our team decides about the reports. For this the game admins see usernames, levels, the last login and the playing time, but no
    email addresses. Their decisions are recorded with their name.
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
    All steps are on the page <a href="{{ route('deletion') }}">{{ __('messages.legal.deletion') }}</a>.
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
