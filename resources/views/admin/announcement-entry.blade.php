@php
    $field = "entries[{$index}]";
@endphp
<fieldset class="panel update-entry" data-entry>
    @include('admin.image-picker', ['name' => "{$field}[image]", 'value' => $entry['image'] ?? '', 'label' => 'Bild auswählen'])
    <div class="update-fields">
        @if ($isChronicle)
            <div class="field">
                <label>Hier beginnt ein neues Kapitel <input class="form-control" name="{{ $field }}[chapter]" value="{{ $entry['chapter'] ?? '' }}" maxlength="60" placeholder="Leer lassen, wenn der Punkt zum Kapitel darüber gehört"></label>
                <input type="hidden" name="{{ $field }}[chapter_image]" value="{{ $entry['chapter_image'] ?? '' }}">
            </div>
        @endif
        <div class="fields">
            <div class="field">
                <label class="required">Name <input class="form-control" name="{{ $field }}[title]" value="{{ $entry['title'] ?? '' }}" maxlength="60" required></label>
            </div>
            <div class="field">
                <label>Art
                    <select class="form-control" name="{{ $field }}[badge]">
                        @foreach ($badges as $key => $badge)
                            <option value="{{ $key }}" @selected(($entry['badge'] ?? '') === $key)>{{ $badge }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="field">
                <label>Knopf öffnet
                    <select class="form-control" name="{{ $field }}[target]">
                        <option value="">Kein Knopf</option>
                        @foreach ($targets as $key => $target)
                            <option value="{{ $key }}" @selected(($entry['target'] ?? '') === $key)>{{ $target }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </div>
        <div class="field">
            <label class="required">Kurztext für das Fenster <input class="form-control" name="{{ $field }}[text]" value="{{ $entry['text'] ?? '' }}" maxlength="160" required></label>
        </div>
        <div class="field">
            <label>Ausführliche Erklärung für das Postfach
                <textarea class="form-control" name="{{ $field }}[detail]" rows="3" maxlength="1200" placeholder="Leer lassen, wenn der Kurztext reicht.">{{ $entry['detail'] ?? '' }}</textarea>
            </label>
        </div>
        <div class="buttons">
            <button type="button" class="btn btn-sm btn-outline-primary" data-entry-move="-1"><i class="fas fa-arrow-up"></i> Nach oben</button>
            <button type="button" class="btn btn-sm btn-outline-primary" data-entry-move="1"><i class="fas fa-arrow-down"></i> Nach unten</button>
            <button type="button" class="btn btn-sm btn-outline-danger" data-entry-remove><i class="fas fa-trash"></i> Entfernen</button>
        </div>
    </div>
</fieldset>
