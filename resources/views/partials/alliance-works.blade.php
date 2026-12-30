@php use App\Game\NewsManager; @endphp
<template v-if="alliance && isSelectedTab('works') && works">
    <div class="art-banner separator" style="background-image: url('{{ NewsManager::image('banner-works') }}')">
        <p>{{ __('messages.megastructure.banner') }}</p>
    </div>
    <div v-if="!works.is_enabled" class="modal-body">
        <p class="mb-0">{{ __('messages.megastructure.error.disabled') }}</p>
    </div>
    <template v-else>
        <div class="modal-body">
            <p class="mb-0">{{ __('messages.megastructure.help') }}</p>
        </div>
        <div v-for="item in works.items" :key="item.type" class="modal-body separator tile">
            <div class="task-item">
                <img class="art" :class="{'art-muted': !item.level}" :src="item.image" alt="">
                <div class="task-text">
                    <strong><i class="fas" :class="item.icon"></i> @{{ item.name }}</strong>
                    <small>{{ __('validation.attributes.level') }} @{{ item.level }} / @{{ item.max_level }}</small>
                    <p class="mb-1">@{{ item.description }}</p>
                    <small v-if="item.effect" class="d-block highlight-success">@{{ item.effect }}</small>
                    <small v-if="item.next_effect" class="d-block">{{ __('messages.megastructure.next') }}: @{{ item.next_effect }}</small>
                    <small v-else class="d-block highlight-warning">{{ __('messages.megastructure.error.done') }}</small>
                    <div v-if="item.place" class="works-place">
                        <button type="button" class="btn btn-sm btn-primary" @click="openPlace(item)">
                            <i class="fas fa-shield-alt"></i> {{ __('messages.siege.defend') }}
                        </button>
                        <small>{{ __('messages.siege.health') }} @{{ item.place.health }} %</small>
                        <small>{{ __('messages.siege.guards') }}: @{{ item.place.guards | number(0) }}</small>
                        <small v-if="item.place.sieges" class="highlight-danger">{{ __('messages.siege.under_attack') }}</small>
                    </div>
                    <template v-if="item.cost">
                        <div class="progress">
                            <div class="progress-bar bg-warning" :style="{width: `${item.energy / item.cost.energy * 100}%`}"></div>
                        </div>
                        <small>{{ __('validation.attributes.energy') }}: @{{ item.energy | number(0) }} / @{{ item.cost.energy | number(0) }}</small>
                        <div class="progress">
                            <div class="progress-bar bg-success" :style="{width: `${item.material / item.cost.material * 100}%`}"></div>
                        </div>
                        <small>{{ __('messages.megastructure.material') }}: @{{ item.material | number(0) }} / @{{ item.cost.material | number(0) }}</small>
                    </template>
                </div>
                <button v-if="item.cost" type="button" class="btn btn-sm btn-success" :aria-expanded="donation.type === item.type ? 'true' : 'false'" @click="startDonation(item)">
                    {{ __('messages.megastructure.donate') }}
                </button>
            </div>
            <form v-if="donation.type === item.type && item.cost" class="works-form" @submit.prevent="donate(item)">
                <div class="form-group">
                    <label for="works-energy">{{ __('validation.attributes.energy') }} <small>(@{{ works.energy | number(0) }})</small></label>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <button type="button" class="btn btn-primary" title="{{ __('messages.megastructure.max') }}" @click="donation.energy = maxEnergy(item)">
                                <i class="fas fa-bolt"></i>
                            </button>
                        </div>
                        <input id="works-energy" v-model.number="donation.energy" class="form-control" type="number" min="0" :max="maxEnergy(item)">
                    </div>
                </div>
                <div v-if="works.resources.length" class="form-group">
                    <label for="works-resource">{{ __('messages.megastructure.resource') }}</label>
                    <div class="input-group">
                        <select id="works-resource" v-model.number="donation.resource_id" class="form-control" @change="donation.quantity = ''">
                            <option v-for="resource in works.resources" :key="resource.id" :value="resource.id">@{{ resource.name }} (@{{ resource.quantity | number(0) }})</option>
                        </select>
                        <input v-model.number="donation.quantity" class="form-control" type="number" min="0" :max="maxQuantity(item)" aria-label="{{ __('messages.megastructure.quantity') }}" placeholder="{{ __('messages.megastructure.quantity') }}">
                        <div class="input-group-append">
                            <button type="button" class="btn btn-primary" @click="donation.quantity = maxQuantity(item)">{{ __('messages.megastructure.max') }}</button>
                        </div>
                    </div>
                    <small v-if="donation.quantity">{{ __('messages.megastructure.material') }}: +@{{ Math.round(donation.quantity * donationResource.value) | number(0) }}</small>
                </div>
                <button type="submit" class="btn btn-block btn-success" :disabled="isSubmitted || !(donation.energy || donation.quantity)">
                    {{ __('messages.megastructure.donate_now') }}
                </button>
            </form>
        </div>
        <div v-if="works.donations.length" class="modal-body separator">
            <h5>{{ __('messages.megastructure.donors') }}</h5>
            <ol class="enemy-damages">
                <li v-for="item in works.donations" :key="item.username" :class="{'highlight-success': item.is_own}">
                    @{{ item.username }}: <i class="fas fa-bolt"></i> @{{ item.energy | number }} · {{ __('messages.megastructure.material') }} @{{ item.material | number }}
                </li>
            </ol>
        </div>
    </template>
</template>
