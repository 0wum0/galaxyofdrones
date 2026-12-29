<h2>Dein Widerrufsrecht</h2>
<p>
    Kaufst du als Verbraucher Solarion, kannst du den Vertrag grundsätzlich innerhalb von 14 Tagen ohne Angabe von Gründen
    widerrufen. Die Frist beginnt am Tag des Kaufs. Es genügt, wenn du uns den Widerruf vor Ablauf der Frist schickst, zum
    Beispiel per E-Mail, per Brief oder mit dem Formular unten.
</p>
@include('legal.address')

<h2>Folgen des Widerrufs</h2>
<p>
    Widerrufst du wirksam, zahlen wir dir alle Zahlungen spätestens 14 Tage nach Eingang deines Widerrufs zurück, mit demselben
    Zahlungsmittel und ohne Gebühren. Das gekaufte Solarion ziehen wir von deinem Konto ab.
</p>

<h2>Vorzeitiges Erlöschen</h2>
<p>
    Solarion ist ein digitaler Inhalt und wird sofort gutgeschrieben. Dein Widerrufsrecht erlischt, wenn du beim Kauf
    ausdrücklich zugestimmt hast, dass wir vor Ablauf der Frist mit der Lieferung beginnen, du bestätigt hast, dass du dadurch
    dein Widerrufsrecht verlierst, und wir dir den Vertrag per E-Mail bestätigt haben (§ 356 Abs. 5 BGB). Hast du dich
    vertan? Schreib uns trotzdem, wir finden meistens eine Lösung.
</p>

<h2>Vertrag widerrufen</h2>
@if (session('withdrawn'))
    <p class="highlight-success" role="status">{{ __('messages.legal.withdraw.done', ['time' => session('withdrawn')]) }}</p>
@endif
<form method="post" action="{{ route('withdraw') }}">
    @csrf
    @foreach (['name' => 'text', 'email' => 'email', 'number' => 'number'] as $field => $type)
        <div class="form-group">
            <label for="{{ $field }}">{{ __("messages.legal.withdraw.{$field}") }}</label>
            <input class="form-control" type="{{ $type }}" id="{{ $field }}" name="{{ $field }}" value="{{ old($field) }}" required>
            @error($field) <small class="highlight-danger">{{ $message }}</small> @enderror
        </div>
    @endforeach
    <button class="btn btn-success">{{ __('messages.legal.withdraw.confirm') }}</button>
</form>
