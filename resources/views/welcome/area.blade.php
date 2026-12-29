@extends('layouts.main')

@php
    $url = route('guide_area', $area['slug']);
@endphp

@section('title', "{$area['title']} – ".__('welcome.guide_title').' – '.setting('title'))
@section('description', Str::limit($area['intro'].' '.implode(' ', array_column($area['items'], 'question')), 155))
@section('canonical', $url)

@section('body')
    @include('partials.start-scene')
    <div class="welcome">
        @include('welcome.head')
        <main>
            <p class="welcome-path"><a href="{{ route('guide') }}"><i class="fas fa-arrow-left"></i> {{ __('faq.back') }}</a></p>
            <article class="welcome-article">
                <header>
                    <img src="{{ $area['image'] }}" alt="">
                    <div>
                        <h1>{{ $area['title'] }}</h1>
                        <p>{{ $area['intro'] }}</p>
                    </div>
                </header>
                @foreach ($area['items'] as $item)
                    <h2>{{ $item['question'] }}</h2>
                    <p>{{ $item['answer'] }}</p>
                @endforeach
            </article>
            <section class="welcome-hero">
                <a href="{{ route('guide_area', $next['slug']) }}" class="btn btn-primary btn-lg">{{ __('faq.next') }}: {{ $next['title'] }} <i class="fas fa-arrow-right"></i></a>
                <a href="{{ route('register') }}" class="btn btn-success btn-lg"><i class="fas fa-rocket"></i> {{ __('welcome.play') }}</a>
            </section>
        </main>
        @include('partials.legal-links')
    </div>
    @include('welcome.data', ['data' => [
        App\Http\Controllers\Web\GuideController::questions(array_map(fn ($item) => [$item['question'], $item['answer']], $area['items'])),
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => setting('title'), 'item' => route('home')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => __('welcome.guide_title'), 'item' => route('guide')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $area['title'], 'item' => $url],
            ],
        ],
    ]])
@endsection
