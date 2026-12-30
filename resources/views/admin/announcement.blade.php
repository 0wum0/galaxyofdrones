@extends('admin.layout')

@section('subtitle', $announcement->exists ? 'Neuigkeit bearbeiten' : 'Neue Neuigkeit')

@section('content')
    <p class="breadcrumb"><a href="{{ route('admin_announcements') }}"><i class="fas fa-angle-left"></i> Alle Neuigkeiten</a></p>

    @if ($announcement->exists)
        <section class="panel">
            @if ($isChronicle)
                <h2>Das große Thema im Forum</h2>
                <p class="help">Hier steht alles, was je neu war, zum Nachlesen für alle. Änderungen sind sofort im Forum zu sehen. Veröffentlichst du später eine neue Neuigkeit, erscheint sie dort <strong>von selbst ganz oben</strong>.</p>
            @else
            <h2>{{ $announcement->published_at ? 'Veröffentlicht am '.$announcement->published_at->format('d.m.Y H:i').' Uhr' : 'So geht es weiter' }}</h2>
            <p class="help">
                @if ($announcement->published_at)
                    Du kannst die Texte weiter ändern. Die Spieler sehen sofort den neuen Stand, eine zweite Nachricht bekommen sie nicht.
                @else
                    1. Vorschau ansehen (nur du siehst sie). 2. Wenn alles passt: Veröffentlichen. Dann bekommen <strong>{{ $recipientCount }} Spieler</strong> die Nachricht ins Postfach, und das Fenster geht bei jedem einmal von selbst auf.
                @endif
            </p>
            @endif
            <p class="update-languages">
                @foreach ($languages as $language)
                    <span class="{{ $language['open'] ? 'is-open' : '' }}">
                        <i class="fas {{ $language['open'] ? 'fa-exclamation-circle' : 'fa-check-circle' }}"></i> {{ $language['name'] }}{{ $language['open'] ? ": {$language['open']} Texte fehlen" : '' }}
                    </span>
                @endforeach
            </p>
            <div class="buttons">
                <form method="post" action="{{ route('admin_announcements_preview', $announcement) }}">@csrf <button class="btn btn-primary"><i class="fas fa-eye"></i> {{ $isChronicle ? 'Im Forum ansehen' : 'Vorschau im Spiel' }}</button></form>
                @if ($languages->sum('open'))
                    <form method="post" action="{{ route('admin_announcements_translate', $announcement) }}">@csrf <button class="btn btn-outline-primary"><i class="fas fa-language"></i> Fehlendes übersetzen lassen</button></form>
                @endif
                @if (! $isChronicle && ! $announcement->published_at)
                    <form method="post" action="{{ route('admin_announcements_publish', $announcement) }}" data-confirm="Jetzt an {{ $recipientCount }} Spieler schicken? Das geht nur einmal.{{ $languages->sum('open') ? ' Achtung: Es fehlen noch Übersetzungen, diese Texte sehen alle auf Deutsch.' : '' }}">@csrf @include('admin.announcement-mail', ['isOptional' => true]) <button class="btn btn-success"><i class="fas fa-paper-plane"></i> Veröffentlichen</button></form>
                @endif
                @if (! $isChronicle)
                    <form method="post" action="{{ route('admin_announcements_preview_mail', $announcement) }}">@csrf <button class="btn btn-outline-primary"><i class="fas fa-envelope"></i> E-Mail an mich zur Probe</button></form>
                @endif
                <form method="post" action="{{ route('admin_announcements_destroy', $announcement) }}" data-confirm="{{ $isChronicle ? 'Wirklich löschen? Auch das Thema und alle Antworten im Forum verschwinden.' : 'Wirklich löschen? Auch die Nachrichten in den Postfächern verschwinden.' }}">@csrf @method('delete') <button class="btn btn-outline-danger"><i class="fas fa-trash"></i> Löschen</button></form>
            </div>
            @if ($announcement->mail_scope)
                <p class="help mt-3 mb-0">
                    <i class="fas fa-envelope"></i>
                    {{ $announcement->mailed_at ? 'Alle E-Mails sind raus.' : 'Die E-Mails gehen gerade raus.' }}
                    Verschickt: <strong>{{ (int) $mails->sent }} von {{ $mailCount }}</strong>{{ $mails->failed ? ", nicht angenommen: {$mails->failed}" : '' }}.
                    Höchstens {{ config('game.announcement.mail_day') }} am Tag, das änderst du unter „Einstellungen“ bei „E-Mail-Versand“.
                </p>
            @elseif ($announcement->published_at)
                <form method="post" class="buttons mt-3" action="{{ route('admin_announcements_mail', $announcement) }}" data-confirm="Diese E-Mail jetzt verschicken? Das geht nur einmal.">@csrf @include('admin.announcement-mail', ['isOptional' => false]) <button class="btn btn-success"><i class="fas fa-envelope"></i> Auch per E-Mail schicken</button></form>
            @endif
            @if (! $isChronicle)
                <p class="help mt-4 mb-0">In der E-Mail steht der <strong>erste Punkt</strong> mit seinem Bild und der ganzen Erklärung. „An alle“ nur nehmen, wenn es wirklich das Konto betrifft, zum Beispiel eine neue Adresse. Reine Neuigkeiten ohne Zustimmung gelten schnell als Werbung.</p>
            @endif
        </section>
    @endif

    <form method="post" data-form action="{{ $announcement->exists ? route('admin_announcements_update', $announcement) : route('admin_announcements_store') }}">
        @csrf
        <section class="panel update-head">
            @include('admin.image-picker', ['name' => 'image', 'value' => old('image', $announcement->image), 'label' => 'Kopfbild auswählen', 'class' => 'is-wide'])
            <div class="update-fields">
                <div class="field">
                    <label for="title" class="required">Überschrift</label>
                    <input class="form-control" id="title" name="title" value="{{ old('title', $announcement->content['title']) }}" maxlength="80" required>
                </div>
                <div class="field">
                    <label for="intro" class="required">Begrüßung</label>
                    <textarea class="form-control" id="intro" name="intro" rows="3" maxlength="600" required>{{ old('intro', $announcement->content['intro']) }}</textarea>
                </div>
                <div class="field">
                    <label for="outro">{{ $isChronicle ? 'Schluss' : 'Schluss (nur im Postfach)' }}</label>
                    <textarea class="form-control" id="outro" name="outro" rows="2" maxlength="600">{{ old('outro', $announcement->content['outro'] ?? '') }}</textarea>
                </div>
            </div>
        </section>

        <h2>Was ist neu?</h2>
        <div data-entries data-max="{{ $maxEntries }}">
            @foreach (old('entries', $announcement->content['entries']) as $entry)
                @include('admin.announcement-entry', ['index' => $loop->index])
            @endforeach
        </div>
        <template data-entry-template>@include('admin.announcement-entry', ['index' => 'NEW', 'entry' => ['image' => 'campaign-funke', 'badge' => 'new']])</template>

        <div class="buttons update-save">
            <button type="button" class="btn btn-outline-primary" data-entry-add><i class="fas fa-plus"></i> Punkt hinzufügen</button>
            <button class="btn btn-primary"><i class="fas fa-save"></i> Speichern</button>
        </div>
    </form>

    <dialog class="image-dialog" data-image-dialog aria-label="Bild auswählen">
        <header>
            <input class="form-control" type="search" placeholder="Suchen, zum Beispiel moon oder banner" aria-label="Bild suchen">
            <button type="button" class="btn btn-outline-primary" data-image-close>Schließen</button>
        </header>
        <div>
            @foreach ($images as $image)
                <button type="button" data-image="{{ $image }}" title="{{ $image }}"><img src="{{ App\Game\NewsManager::image($image) }}" alt="{{ $image }}" loading="lazy"></button>
            @endforeach
        </div>
    </dialog>
@endsection
