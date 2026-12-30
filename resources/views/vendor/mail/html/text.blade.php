@props(['text'])
<p>{!! App\Mail\Letter::format($text) !!}</p>

