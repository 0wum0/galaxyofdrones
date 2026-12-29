@php
    use App\Game\LoginBonusManager;
    use App\Game\NewsManager;

    $images = collect(range(0, 4))->map(fn ($chest) => NewsManager::image($chest ? "daily-chest-{$chest}" : 'daily-crate'));
@endphp
<daily-reward inline-template>
    <div class="daily-reward modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="login" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('messages.reward.title') }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="daily-hero" :class="{open: !!opened, still: isStill, chest: current.chest}" style="background-image: url('{{ NewsManager::image('banner-daily') }}')">
                    <div class="daily-box">
                        <span class="daily-rays"></span>
                        @foreach ($images as $chest => $image)
                            <img v-if="current.chest === {{ $chest }}" src="{{ $image }}" alt="">
                        @endforeach
                        <span v-for="spark in opened ? sparks : []" :key="spark.id" class="daily-spark" :style="spark.style"></span>
                    </div>
                    <div class="daily-now">
                        <h4 v-if="login.is_claimable" v-text="`{{ __('messages.reward.today', ['day' => '${login.day}']) }}`"></h4>
                        <h4 v-else class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.reward.claimed') }}</h4>
                        <p class="daily-gain">
                            @include('partials.reward', ['reward' => 'current.reward'])
                            <span v-if="current.chest"><i class="fas fa-shield-alt"></i> {{ __('messages.reward.shield') }}</span>
                        </p>
                        <button v-if="login.is_claimable" type="button" class="btn btn-success btn-lg" :disabled="isSubmitted" @click="claim()">
                            <i class="fas fa-gift"></i>
                            {{ __('messages.task.claim') }}
                        </button>
                        <template v-else>
                            <p>{{ __('messages.reward.next') }} @{{ resetAt | fromNow }}.</p>
                            <button v-if="opened" type="button" class="btn btn-primary" data-dismiss="modal">{{ __('messages.reward.done') }}</button>
                        </template>
                    </div>
                </div>
                <div class="modal-body">
                    <p v-if="isFailed" class="highlight-danger" role="alert">{{ __('messages.task.failed') }}</p>
                    <p v-if="login.used_shields" class="highlight-success"><i class="fas fa-shield-alt"></i> {{ __('messages.reward.saved') }}</p>
                    <p v-if="login.lost_streak > 1" v-text="`{{ __('messages.reward.lost', ['count' => '${login.lost_streak}']) }}`"></p>
                    <div class="daily-stats">
                        <div>
                            <i class="fas fa-fire"></i>
                            <strong>@{{ login.streak }}</strong>
                            <small>{{ __('messages.reward.streak') }}</small>
                        </div>
                        <div>
                            <i class="fas fa-trophy"></i>
                            <strong>@{{ login.record }}</strong>
                            <small>{{ __('messages.reward.record') }}</small>
                        </div>
                        <div>
                            <i class="fas fa-shield-alt"></i>
                            <strong>@{{ login.shields }} / @{{ login.max_shields }}</strong>
                            <small>{{ __('messages.reward.shields') }}</small>
                        </div>
                    </div>
                    <div class="daily-weeks">
                        <button v-for="(day, index) in chests"
                                :key="day.day"
                                type="button"
                                class="daily-week"
                                :class="{active: index === selectedWeek, done: day.is_claimed}"
                                @click="selectWeek(index)">
                            <span class="daily-week-image">
                                @foreach ($images->slice(1) as $chest => $image)
                                    <img v-if="day.chest === {{ $chest }}" src="{{ $image }}" alt="">
                                @endforeach
                                <i v-if="day.is_claimed" class="fas fa-check"></i>
                            </span>
                            <small v-text="`{{ __('messages.reward.week', ['week' => '${index + 1}']) }}`"></small>
                        </button>
                    </div>
                    <div class="daily-days">
                        <div v-for="day in week" :key="day.day" class="daily-day" :class="{done: day.is_claimed, active: day.is_claimable, chest: day.chest}">
                            <strong>{{ __('messages.task.day') }} @{{ day.day }}</strong>
                            @foreach ($images as $chest => $image)
                                <img v-if="day.chest === {{ $chest }}" src="{{ $image }}" alt="">
                            @endforeach
                            @include('partials.reward', ['reward' => 'day.reward'])
                            <i v-if="day.is_claimed" class="daily-check fas fa-check"></i>
                        </div>
                    </div>
                    <div class="daily-help">
                        <img src="{{ NewsManager::image('daily-shield') }}" alt="">
                        <p>{{ __('messages.reward.shield_help', ['max' => LoginBonusManager::MAX_SHIELDS]) }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</daily-reward>
