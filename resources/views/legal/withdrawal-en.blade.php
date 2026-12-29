<h2>Your right of withdrawal</h2>
<p>
    If you buy Solarion as a consumer, you can generally withdraw from the contract within 14 days without giving a reason. The
    period starts on the day of the purchase. It is enough to send us the withdrawal before the period ends, for example by
    email, by letter or with the form below.
</p>
@include('legal.address')

<h2>Effects of the withdrawal</h2>
<p>
    If your withdrawal is valid, we return all payments no later than 14 days after we have received it, with the same means of
    payment and without fees. We take the bought Solarion back from your account.
</p>

<h2>Early expiry</h2>
<p>
    Solarion is digital content and is credited immediately. Your right of withdrawal expires if you have expressly agreed during
    the purchase that we start the delivery before the period ends, you have acknowledged that you lose your right of withdrawal
    because of this, and we have confirmed the contract by email (section 356(5) of the German Civil Code). Was it a mistake? Write
    to us anyway, we usually find a solution.
</p>

<h2>Withdraw from the contract</h2>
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
