<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="UTF-8">
        <title>{{ __('messages.maintenance.title') }}</title>
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex">
        <meta http-equiv="refresh" content="15">
        <style>
            body { align-items: center; background: #0b0e14; color: #fff; display: flex; font-family: sans-serif; justify-content: center; line-height: 1.5; margin: 0; min-height: 100vh; text-align: center; }
            main { max-width: 340px; padding: 24px; }
            img { border: 1px solid #3c84db; height: 200px; width: 200px; }
            h1 { font-size: 1.4rem; }
        </style>
    </head>
    <body>
        <main>
            <img src="/images/art/backup.jpg" alt="">
            <h1>{{ __('messages.maintenance.title') }}</h1>
            <p>{{ __('messages.maintenance.text') }}</p>
        </main>
    </body>
</html>
