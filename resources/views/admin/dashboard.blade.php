@extends('admin.layout')

@section('subtitle', 'Übersicht')

@section('content')
    <h1>Übersicht</h1>

    <div class="tiles">
        @foreach ($stats as [$title, $value, $icon, $key, $hint])
            <a class="tile" href="{{ route('admin_index', $key) }}">
                <span class="tile-title"><i class="fas {{ $icon }}"></i> {{ $title }}</span>
                <strong>{{ number_format($value, 0, ',', '.') }}</strong>
                <small>{{ $hint }}</small>
            </a>
        @endforeach
    </div>

    <div class="columns">
        @foreach ($charts as $title => $days)
            @include('admin.chart')
        @endforeach

        <section class="panel">
            <h2>Zustand</h2>
            <table class="list">
                @foreach ($status as [$title, $isGood, $value])
                    <tr>
                        <th scope="row">{{ $title }}</th>
                        <td>
                            <i class="fas {{ $isGood ? 'fa-check-circle text-success' : 'fa-exclamation-triangle text-warning' }}"></i>
                            <span class="sr-only">{{ $isGood ? 'In Ordnung:' : 'Achtung:' }}</span>
                            {{ $value }}
                        </td>
                    </tr>
                @endforeach
            </table>
        </section>

        <section class="panel">
            <h2>Neue Spieler</h2>
            <table class="list">
                @foreach ($newUsers as $user)
                    <tr>
                        <td><a href="{{ route('admin_edit', ['spieler', $user->id]) }}">{{ $user->username }}</a></td>
                        <td class="number">{{ $user->created_at?->locale('de')->diffForHumans() }}</td>
                    </tr>
                @endforeach
            </table>
        </section>

        <section class="panel">
            <h2>Beste Spieler</h2>
            <table class="list">
                <tr><th>Spieler</th><th class="number">Stufe</th><th class="number">Planeten</th></tr>
                @foreach ($topUsers as $user)
                    <tr>
                        <td><a href="{{ route('admin_edit', ['spieler', $user->id]) }}">{{ $user->username }}</a></td>
                        <td class="number">{{ $user->level }}</td>
                        <td class="number">{{ $user->planets_count }}</td>
                    </tr>
                @endforeach
            </table>
        </section>
    </div>
@endsection
