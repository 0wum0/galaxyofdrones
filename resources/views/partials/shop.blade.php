@php
    use App\Game\NewsManager;

    $seconds = (int) config('game.speedup.seconds');
    $time = $seconds % 3600
        ? __('messages.speedup.minutes', ['count' => round($seconds / 60)])
        : __('messages.speedup.hours', ['count' => $seconds / 3600]);
@endphp
<shop url="{{ route('api_shop') }}"
      ad-url="{{ route('api_shop_ad') }}"
      speedup-url="{{ str_replace('/x/0', '/__type__/__id__', route('api_speedup', ['x', 0])) }}"
      client="{{ config('game.ads.client') }}"
      :is-test="{{ json_encode((bool) config('game.ads.is_test')) }}"
      :texts="{{ json_encode([
          'adImage' => NewsManager::image('solarion-ad'),
          'empty' => __('messages.speedup.empty'),
          'ask' => __('messages.speedup.ask', ['count' => config('game.ads.reward')]),
          'noAd' => __(Gate::allows('admin') ? 'messages.speedup.no_ad_admin' : 'messages.speedup.no_ad'),
          'noAdLeft' => __('messages.speedup.no_ad_left'),
          'watchFor' => __('messages.speedup.watch', ['count' => config('game.ads.reward')]),
          'wait' => __('messages.speedup.wait'),
          'gone' => __('messages.speedup.gone'),
          'failed' => __('messages.speedup.failed'),
          'watch' => __('messages.ad.watch'),
          'consent' => __('messages.ad.consent'),
          'consentLinks' => '<a href="'.route('privacy').'#werbung" target="_blank">'.e(__('messages.ad.more')).'</a>',
          'accept' => __('messages.ad.accept'),
          'loading' => __('messages.ad.loading'),
          'rewarded' => __('messages.ad.rewarded'),
          'dismissed' => __('messages.ad.dismissed'),
          'unavailable' => __('messages.ad.unavailable'),
          'shop' => __('messages.shop.open'),
          'cancel' => __('messages.cancel'),
          'results' => [
              'paid' => __('messages.shop.paid'),
              'pending' => __('messages.shop.pending'),
              'cancelled' => __('messages.shop.cancelled'),
          ],
      ]) }}" inline-template>
    <div class="shop modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="data" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.shop.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-shop') }}')">
                    <p>{{ __('messages.shop.banner') }}</p>
                </div>
                <div class="modal-body separator shop-balance">
                    <img src="{{ NewsManager::image('solarion') }}" alt="">
                    <div>
                        <h5>{{ __('messages.shop.balance') }}: <span class="highlight-warning">@{{ data.solarion }}</span></h5>
                        @if (config('game.speedup.is_enabled'))
                            <p class="mb-1">{{ __('messages.shop.use_speedup', ['count' => config('game.speedup.cost'), 'time' => $time]) }}</p>
                        @endif
                        <p class="mb-0">{{ __('messages.shop.use_free') }}</p>
                    </div>
                </div>
                @if (config('game.pass.is_enabled'))
                    <div class="modal-body separator shop-pack">
                        <img src="{{ NewsManager::image('pass') }}" alt="">
                        <div>
                            <strong>{{ __('messages.pass.title') }}</strong>
                            <p class="mb-1">{{ __('messages.pass.shop') }}</p>
                            <button type="button" class="btn btn-sm btn-warning" @click="openPass()"><i class="fas fa-ticket-alt"></i> {{ __('messages.pass.open') }}</button>
                        </div>
                    </div>
                @endif
                @if (App\Game\OfficerManager::isEnabled())
                    <div class="modal-body separator shop-balance">
                        <img src="{{ NewsManager::image('officer-energy') }}" alt="">
                        <div>
                            <strong>{{ __('messages.officer.title') }}</strong>
                            <p class="mb-1">{{ __('messages.officer.shop') }}</p>
                            <button type="button" class="btn btn-sm btn-primary" @click="openOfficers()"><i class="fas fa-user-tie"></i> {{ __('messages.officer.open') }}</button>
                        </div>
                    </div>
                @endif
                @if (config('game.skin.is_enabled'))
                    <div class="modal-body separator shop-balance">
                        <img src="{{ NewsManager::image('skins') }}" alt="">
                        <div>
                            <strong>{{ __('messages.skin.title') }}</strong>
                            <p class="mb-1">{{ __('messages.skin.shop') }}</p>
                            <button type="button" class="btn btn-sm btn-primary" @click="openSkins()"><i class="fas fa-paint-roller"></i> {{ __('messages.skin.open') }}</button>
                        </div>
                    </div>
                @endif
                @if (App\Game\DecorManager::isEnabled())
                    <div class="modal-body separator shop-balance">
                        <img src="{{ NewsManager::image('decor') }}" alt="">
                        <div>
                            <strong>{{ __('messages.decor.tab') }}</strong>
                            <p class="mb-1">{{ __('messages.decor.shop') }}</p>
                            <button type="button" class="btn btn-sm btn-primary" @click="openStyle()"><i class="fas fa-flag"></i> {{ __('messages.decor.title') }}</button>
                        </div>
                    </div>
                @endif
                <div v-if="data.ads.is_enabled" class="modal-body separator shop-balance">
                    <img src="{{ NewsManager::image('solarion-ad') }}" alt="">
                    <div>
                        <strong>{{ __('messages.ad.title') }}</strong>
                        <p class="mb-1">{{ __('messages.ad.text', ['count' => config('game.ads.reward')]) }}</p>
                        <button type="button" class="btn btn-sm btn-success mr-2" :disabled="!data.ads.left" @click="watch()">
                            <i class="fas fa-play"></i> {{ __('messages.ad.watch') }}
                        </button>
                        <small>{{ __('messages.ad.left') }}: @{{ data.ads.left }} / @{{ data.ads.limit }}</small>
                        <details v-if="data.ads.has_google" class="mt-2">
                            <summary>{{ __('messages.ad.consent_title') }}</summary>
                            @include('partials.ad-consent')
                        </details>
                    </div>
                </div>
                <div class="modal-body separator">
                    <h5>{{ __('messages.shop.buy') }}</h5>
                    <p v-if="data.is_season" class="mb-0">{{ __('messages.shop.season') }}</p>
                    <template v-else>
                        <p v-if="!providers.length">{{ __('messages.shop.closed') }}</p>
                        <p v-if="data.is_test" class="highlight-warning">{{ __('messages.shop.test') }}</p>
                        <div class="shop-packs">
                            <button v-for="pack in packs"
                                    :key="pack.key"
                                    type="button"
                                    class="shop-pack"
                                    :class="{active: selected && selected.key === pack.key, popular: pack.is_popular}"
                                    :disabled="!providers.length"
                                    @click="select(pack)">
                                <span v-if="pack.is_popular" class="shop-badge">{{ __('messages.shop.popular') }}</span>
                                <img :src="pack.image" alt="" loading="lazy">
                                <small>@{{ pack.name }}</small>
                                <strong class="highlight-warning">@{{ pack.solarion }} {{ __('messages.solarion.name') }}</strong>
                                <small v-if="pack.bonus > 0" class="highlight-success">@{{ pack.bonus }} % {{ __('messages.shop.bonus') }}</small>
                                <strong class="shop-price">@{{ priceOf(pack) }}</strong>
                            </button>
                        </div>
                        @if (config('game.shop.tax'))
                            <small v-if="!isStoreOnly" class="d-block mt-2">{{ __('messages.shop.tax.'.config('game.shop.tax')) }}</small>
                        @endif
                    </template>
                    <div v-if="data.missing.length" class="mt-3">
                        <p class="highlight-warning mb-1">{{ __('messages.shop.admin') }}</p>
                        <ul class="mb-0">
                            @foreach (__('messages.shop.missing') as $key => $text)
                                <li v-if="data.missing.includes('{{ $key }}')">
                                    <a href="{{ url('admin/einstellungen') }}#{{ ['legal' => 'rechtliches', 'ads' => 'werbung'][$key] ?? 'shop' }}">{{ $text }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                <div v-if="selected" ref="order" class="modal-body">
                    <h5>{{ __('messages.shop.order') }}</h5>
                    <p class="mb-2">
                        @{{ selected.solarion }} {{ __('messages.solarion.name') }}: <strong>@{{ priceOf(selected) }}</strong>.
                        {{ __('messages.shop.once') }}
                    </p>
                    <label class="shop-consent">
                        <input type="checkbox" v-model="hasConsent">
                        <span>{{ __('messages.shop.consent') }}</span>
                    </label>
                    <p>
                        {{ __('messages.shop.terms') }}
                        <a href="{{ route('terms') }}" target="_blank">{{ __('messages.legal.terms') }}</a>,
                        <a href="{{ route('withdrawal') }}" target="_blank">{{ __('messages.legal.withdrawal') }}</a>,
                        <a href="{{ route('privacy') }}" target="_blank">{{ __('messages.legal.privacy') }}</a>
                    </p>
                    <p v-if="error" class="highlight-danger" role="alert">@{{ error }}</p>
                    <div class="shop-pay">
                        @foreach (['stripe' => 'fas fa-credit-card', 'paypal' => 'fab fa-paypal', 'google' => 'fab fa-google-play', 'apple' => 'fab fa-apple'] as $provider => $icon)
                            <button v-if="providers.includes('{{ $provider }}')"
                                    type="button"
                                    class="btn btn-success"
                                    :disabled="!hasConsent || isSubmitted"
                                    @click="buy('{{ $provider }}')">
                                {{ __('messages.shop.pay') }}
                                <small class="d-block"><i class="{{ $icon }}"></i> {{ __("messages.shop.{$provider}") }}</small>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</shop>
