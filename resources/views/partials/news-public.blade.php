@php($articles = app(App\Game\NewsManager::class)->latest())
@if ($articles->isNotEmpty())
    {{-- The names of the players must not be compiled by Vue. --}}
    <div class="card news-public" v-pre>
        <div class="card-header">
            <h5 class="card-title">
                <i class="fas fa-newspaper"></i>
                {{ __('messages.news.latest') }}
            </h5>
        </div>
        @foreach ($articles as $article)
            <article class="card-body news-article">
                <img src="{{ App\Game\NewsManager::image($article->image) }}" alt="" loading="lazy">
                <div>
                    <h5>{{ $article->title }}</h5>
                    <p>{{ $article->body }}</p>
                    <small>{{ $article->created_at->diffForHumans() }}</small>
                </div>
            </article>
        @endforeach
    </div>
@endif
