<h2>Information according to § 5 DDG (Germany)</h2>
@include('legal.address')

<h2>Responsible for the content</h2>
<p>{{ $legal['name'] }}, address as above</p>

@if ($legal['imprint_text'])
    <p>{!! nl2br(e($legal['imprint_text'])) !!}</p>
@endif

<h2>Report content</h2>
<p>
    You can report insults, hate or other forbidden content in the game: in the profile of a player, next to a message
    or in the alliance chat. Without an account, write an email to the address above.
</p>
