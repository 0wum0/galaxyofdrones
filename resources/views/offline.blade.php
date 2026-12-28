<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="UTF-8">
        <title>{{ __('messages.push.offline_title') }}</title>
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex">
        <style>
            body { align-items: center; background: #0b0e14; color: #fff; display: flex; font-family: sans-serif; justify-content: center; line-height: 1.5; margin: 0; min-height: 100vh; text-align: center; }
            main { max-width: 340px; padding: 24px; }
            img { border: 1px solid #3c84db; height: 200px; width: 200px; }
            h1 { font-size: 1.4rem; }
            button { background: #3c84db; border: 0; color: #fff; cursor: pointer; font-size: 1.1rem; margin-top: 8px; padding: 12px 24px; }
        </style>
    </head>
    <body>
        <main>
            <img src="/images/art/app-offline.jpg" alt="">
            <h1>{{ __('messages.push.offline_title') }}</h1>
            <p>{{ __('messages.push.offline_text') }}</p>
            <button type="button" onclick="location.reload()">{{ __('messages.push.offline_retry') }}</button>
        </main>
        <script>
            window.addEventListener('online', function () { location.reload(); });
            // The network is sometimes back without an event.
            setInterval(function () {
                fetch('/manifest.webmanifest', { cache: 'no-store' }).then(function () { location.reload(); }, function () {});
            }, 10000);
        </script>
    </body>
</html>
