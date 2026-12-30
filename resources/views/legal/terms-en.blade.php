<h2>1. Scope</h2>
<p>These terms apply to the game {{ setting('title') }} and to the purchase of Solarion. Your contracting party is:</p>
@include('legal.address')

<h2>2. The game</h2>
<p>
    Playing is free. Nobody has to buy anything or watch ads. One account per person is intended. If you are under 18, you need
    the permission of your parents for a purchase.
</p>
<p>
    Play fairly and respectfully. Cheating, automated playing and insults are forbidden. We can block an account in case of
    violations. You can object to this by email.
</p>
<p>
    We keep developing the game and can change rules and values if there is a good reason, for example a fair balance. The game
    can be unavailable for a short time because of maintenance.
</p>

<h2>3. Solarion</h2>
<p>
    Solarion is a currency of the game. You can find it in the game and buy it. It is only valid in this game and in the main game, not
    in the seasons. It can not be exchanged for money or transferred to other accounts. You get the right to use it in the game.
</p>

<h2>4. Purchase and prices</h2>
<p>
    You choose a pack, agree to the immediate delivery and press “Order with obligation to pay”. Then you pay with Stripe or
    PayPal. The contract is concluded with your payment. Until then you can correct mistakes by cancelling. The contract is
    concluded in German or English, depending on your setting. You get it by email, and we store the details of the purchase.
</p>
<p>
    If you buy in the app through Google Play, Google shows you the price and the confirmation and sends you the receipt. The terms of Google Play then
    also apply to the payment and to refunds. If you buy in the app for iPhone or iPad, the same applies to Apple and the terms of the App Store.
</p>
<p>
    All prices are final prices in euros.
    @if (config('game.shop.tax'))
        {{ __('messages.shop.tax.'.config('game.shop.tax')) }}
    @endif
    There are no shipping costs and no subscription.
    @if (config('game.shop.monthly_limit'))
        For your protection you can spend at most {{ config('game.shop.monthly_limit') }} euros in 30 days.
    @endif
</p>

<h2>5. Delivery</h2>
<p>We credit the Solarion as soon as the payment service confirms the payment. This usually takes only seconds.</p>

<h2>6. Withdrawal and refund</h2>
<p>
    Everything about the withdrawal is on the page <a href="{{ route('withdrawal') }}">Withdrawal</a>. If a payment is returned, we take
    the Solarion back.
</p>

<h2>7. Defects and liability</h2>
<p>
    The statutory rights apply to defects. We are liable without limit for intent and gross negligence, for injury to life, body and
    health and under the German Product Liability Act. In case of slight negligence we are only liable for essential duties of the
    contract and only for the typical, foreseeable damage.
</p>

<h2>8. End</h2>
<p>
    You can delete your account in the settings at any time. Unused Solarion then expires. If we want to end the game, we announce it
    in the game at least 30 days before and stop selling Solarion from then on. Your statutory rights concerning paid Solarion remain.
</p>

<h2>9. Final</h2>
<p>
    German law applies. If the law of your country of residence protects you better, it applies in addition. We do not take part in dispute
    resolution proceedings before a consumer arbitration board and are not obliged to do so. As of December 2026.
</p>
