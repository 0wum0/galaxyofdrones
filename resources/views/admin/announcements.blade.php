@extends('admin.layout')

@section('subtitle', 'Neuigkeiten')

@section('content')
    @include('admin.hero', ['title' => 'Neuigkeiten', 'image' => 'banner-update', 'text' => 'Erzähle allen Spielern, was neu ist: kurz im Fenster, ausführlich im Postfach.'])

    <div class="buttons" style="margin: 0 0 1.25rem">
        <a class="btn btn-primary" href="{{ route('admin_announcements_create') }}"><i class="fas fa-plus"></i> Neue Neuigkeit schreiben</a>
    </div>

    <ul class="updates">
        @forelse ($announcements as $announcement)
            <li>
                <a href="{{ route('admin_announcements_edit', $announcement) }}">
                    <span class="updates-image" style="background-image: url('{{ App\Game\NewsManager::image($announcement->image) }}')">
                        @if ($announcement->forum_topic_id)
                            <b>Thema im Forum</b>
                        @elseif (! $announcement->published_at)
                            <b class="is-draft">Entwurf</b>
                        @else
                            <b>{{ $announcement->id === $latestId ? 'Im Spiel sichtbar' : 'Veröffentlicht' }}</b>
                        @endif
                    </span>
                    <strong>{{ $announcement->content['title'] }}</strong>
                    <small>
                        {{ count($announcement->content['entries']) }} Punkte ·
                        @if ($announcement->forum_topic_id)
                            steht angeheftet unter „News“
                        @elseif ($announcement->published_at)
                            {{ $announcement->published_at->format('d.m.Y H:i') }} Uhr
                            @if ($announcement->id === $latestId) · {{ $seen[$announcement->id] ?? 0 }} Spieler haben das Fenster gesehen @endif
                        @else
                            noch nicht veröffentlicht
                        @endif
                    </small>
                </a>
            </li>
        @empty
            <li class="panel">Noch keine Neuigkeit. Schreibe die erste!</li>
        @endforelse
    </ul>
@endsection
