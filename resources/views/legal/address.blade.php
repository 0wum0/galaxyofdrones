<p>
    {{ $legal['name'] }}<br>
    {{ $legal['street'] }}<br>
    {{ $legal['city'] }}<br>
    {{ $legal['country'] }}
</p>
<p>
    {{ __('validation.attributes.email') }}: <a href="mailto:{{ $legal['email'] }}">{{ $legal['email'] }}</a>
    @if ($legal['phone'])
        <br>{{ __('messages.legal.phone') }}: {{ $legal['phone'] }}
    @endif
</p>
