@props(['image' => 'mail-message'])
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="route('home')">{{ setting('title') }}</x-mail::header>
</x-slot:header>
<x-slot:banner>
<x-mail::banner :image="$image" :url="route('home')" />
</x-slot:banner>

{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer>
**{{ setting('title') }}**<br>
[{{ parse_url(route('home'), PHP_URL_HOST) }}]({{ route('home') }}) · [{{ __('messages.legal.imprint') }}]({{ route('imprint') }}) · [{{ __('messages.legal.privacy') }}]({{ route('privacy') }})
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
