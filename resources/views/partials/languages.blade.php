@if (count(App\Support\Language::names()) > 1)
    <nav class="languages" aria-label="{{ __('messages.language') }}">
        @foreach (App\Support\Language::names() as $locale => $name)
            <a href="{{ request()->isMethod('GET') ? request()->fullUrlWithQuery(['lang' => $locale]) : route('home', ['lang' => $locale]) }}"
               hreflang="{{ $locale }}"
               lang="{{ $locale }}"
               rel="nofollow"
               @class(['active' => $locale === app()->getLocale()])>
                <img src="{{ asset("images/flags/{$locale}.svg") }}" alt="" width="24" height="16"> {{ $name }}
            </a>
        @endforeach
    </nav>
@endif
