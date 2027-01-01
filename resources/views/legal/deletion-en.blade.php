<p>
    This page is about the game <strong>Galaxy of Drones</strong> (galaxyofdrones.eu) and its apps for Android,
    smartwatch, iPhone and iPad. You delete your account yourself, and it happens at once.
</p>

<h2>In the app or in the browser</h2>
<ol>
    <li>Sign in in the app or <a href="{{ route('login') }}">here on the website</a>. You do not need the app for this.</li>
    <li>Open the settings (gear) and there “Profile”.</li>
    <li>At the bottom, tap on “{{ __('messages.account.delete') }}”.</li>
    <li>Enter your password, tick the box and tap on “{{ __('messages.account.submit') }}”.</li>
</ol>
<p>Forgot your password? <a href="{{ route('password.request') }}">Set a new one first.</a></p>

<h2>By email</h2>
<p>
    If you cannot get into your account anymore, write from the email address of your account to
    <a href="mailto:{{ $legal['email'] }}?subject=Delete%20account">{{ $legal['email'] }}</a>. Tell us your username. We
    delete the account within one month at the latest and let you know.
</p>

<h2>What is deleted</h2>
<ul>
    <li>your account with username, email address and password</li>
    <li>your progress: planets, fleets, research, achievements and Solarion</li>
    <li>your messages, chat posts and friends</li>
    <li>your profile picture and the addresses of your devices for push messages</li>
</ul>

<h2>What stays and for how long</h2>
<ul>
    <li>Posts in the forum stay without your name, so the conversations still make sense.</li>
    <li>By law we have to keep the records of purchases for up to ten years, without your username.</li>
    <li>Backups of the server contain your data for {{ max(1, (int) config('game.backup.keep_days')) + 1 }} more days at most.</li>
    <li>We remember the number of your account for {{ App\Game\AccountManager::KEEP_DAYS }} days, so no backup brings it back.</li>
</ul>
<p>
    You only want to delete a part of your data, for example your profile picture, a chat post or the push address? You can do
    that in the settings without deleting your account, or by email to us.
</p>
<p>Read more in the <a href="{{ route('privacy') }}">privacy policy</a>.</p>
