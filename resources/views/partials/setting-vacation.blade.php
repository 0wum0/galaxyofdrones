<vacation-setting v-if="isSelectedTab('profile')"
                  url="{{ route('vacation_start') }}"
                  min="{{ config('game.vacation.min_days') }}"
                  max="{{ config('game.vacation.max_days') }}" inline-template>
    <form method="post" @submit.prevent="submit()">
        <div class="modal-body separator">
            <button v-if="!isOpen" class="btn btn-sm btn-outline-primary" type="button" @click="isOpen = true">
                <i class="fas fa-umbrella-beach"></i>
                {{ __('messages.vacation.title') }}
            </button>
            <h5 v-else class="mb-0">{{ __('messages.vacation.title') }}</h5>
        </div>
        <template v-if="isOpen">
            <div class="art-banner" style="background-image: url('{{ App\Game\NewsManager::image('banner-vacation') }}')">
                <p>{{ __('messages.vacation.banner') }}</p>
            </div>
            <div class="modal-body separator">
                <ul class="vacation-rules">
                    <li><i class="fas fa-shield-alt highlight-success"></i> {{ __('messages.vacation.rule_protected') }}</li>
                    <li><i class="fas fa-pause highlight-warning"></i> {{ __('messages.vacation.rule_production') }}</li>
                    <li><i class="fas fa-tools"></i> {{ __('messages.vacation.rule_building') }}</li>
                    <li><i class="fas fa-rocket"></i> {{ __('messages.vacation.rule_fleets', ['hours' => App\Game\VacationManager::PEACE_HOURS]) }}</li>
                    <li><i class="fas fa-calendar-check"></i> {{ __('messages.vacation.rule_return', ['min' => config('game.vacation.min_days'), 'pause' => config('game.vacation.pause_days')]) }}</li>
                </ul>
                <div class="form-group">
                    <label for="vacation-days">{{ __('messages.vacation.days', ['min' => config('game.vacation.min_days'), 'max' => config('game.vacation.max_days')]) }}</label>
                    <input id="vacation-days"
                           class="form-control form-control-lg"
                           type="number"
                           :min="min"
                           :max="max"
                           v-model.number="days"
                           required>
                </div>
                <div class="form-check">
                    <label class="form-check-label">
                        <input class="form-check-input" type="checkbox" v-model="isConfirmed" required>
                        {{ __('messages.vacation.confirm', ['min' => config('game.vacation.min_days')]) }}
                    </label>
                </div>
                <p v-if="failure" class="highlight-danger mb-0 mt-3" role="alert">
                    <template v-if="failure === true">{{ __('messages.vacation.failed') }}</template>
                    <template v-else>@{{ failure }}</template>
                </p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-lg" type="button" :disabled="isSubmitted" @click="isOpen = false">
                    {{ __('messages.cancel') }}
                </button>
                <button class="btn btn-success btn-lg flex-fill" type="submit" :disabled="isSubmitted || !isConfirmed || !days">
                    {{ __('messages.vacation.start') }}
                </button>
            </div>
        </template>
    </form>
</vacation-setting>
