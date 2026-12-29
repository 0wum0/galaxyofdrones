<x-mail::message>
<img src="{{ url('images/art/banner-return.jpg') }}" alt="" width="100%" style="border-radius: 6px; margin-bottom: 20px;">

# {{ __('messages.return.mail.hello', $values) }}

{{ __("messages.return.mail.text_{$stage}") }}

@if ($messageCount)
{{ __('messages.return.mail.messages', ['count' => $messageCount]) }}

@endif
<x-mail::panel>
**{{ __('messages.return.mail.gift') }}**<br>
{{ __('messages.return.gift', $values) }}
</x-mail::panel>

<x-mail::button :url="route('home')">
{{ __('messages.return.mail.button') }}
</x-mail::button>

{{ __('messages.return.mail.bye') }}

<x-slot:subcopy>
{{ __('messages.return.mail.reason') }}
[{{ __('messages.return.mail.stop') }}]({!! $url !!}) · [{{ __('messages.legal.imprint') }}]({{ route('imprint') }}) · [{{ __('messages.legal.privacy') }}]({{ route('privacy') }})
</x-slot:subcopy>
</x-mail::message>
