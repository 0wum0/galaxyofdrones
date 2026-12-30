<x-mail::message image="mail-return">
<x-mail::heading :text="__('messages.return.mail.hello', $values)" />

<x-mail::text :text="__('messages.return.mail.text_'.$stage)" />

@if ($messageCount)
<x-mail::text :text="__('messages.return.mail.messages', ['count' => $messageCount])" />

@endif
<x-mail::box image="daily-chest-3" :title="__('messages.return.mail.gift')" :text="__('messages.return.gift', $values)" />

<x-mail::button :url="route('home')">{{ __('messages.return.mail.button') }}</x-mail::button>

<x-mail::text :text="__('messages.return.mail.bye')" />

<x-slot:subcopy>
<p>{{ __('messages.return.mail.reason') }} <a href="{{ $url }}">{{ __('messages.return.mail.stop') }}</a></p>
</x-slot:subcopy>
</x-mail::message>
