@props(['text', 'kicker' => null])
@if ($kicker)
<h2>{!! App\Mail\Letter::format($kicker) !!}</h2>
@endif
<h1>{!! App\Mail\Letter::format($text) !!}</h1>

