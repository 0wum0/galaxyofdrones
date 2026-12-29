{{-- The head of a page: $title, $image and maybe $text. --}}
<header class="hero" style="background-image: url('{{ App\Game\NewsManager::image($image) }}')">
    <div>
        <h1>{{ $title }}</h1>
        @isset($text) <p>{{ $text }}</p> @endisset
    </div>
</header>
