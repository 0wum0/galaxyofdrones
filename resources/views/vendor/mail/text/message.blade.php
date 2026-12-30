{{ setting('title') }}

{!! strip_tags($slot) !!}

@isset($subcopy)
{!! strip_tags($subcopy) !!}
@endisset

--
{{ setting('title') }}: {{ route('home') }}
{{ __('messages.legal.imprint') }}: {{ route('imprint') }}
{{ __('messages.legal.privacy') }}: {{ route('privacy') }}
