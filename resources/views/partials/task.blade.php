<task url="{{ route('api_task') }}"
      tutorial-url="{{ route('api_task_tutorial') }}"
      login-url="{{ route('api_task_login') }}"
      daily-url="{{ str_replace('/0', '/__task__', route('api_task_daily', 0)) }}"
      achievement-url="{{ str_replace('/x', '/__type__', route('api_task_achievement', 'x')) }}"
      title-url="{{ route('api_task_title') }}" inline-template>
    <div class="task modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ __('messages.task.plural') }}
                    </h5>
                    <button type="button" class="close" data-dismiss="modal">
                        &times;
                    </button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs nav-fill">
                        @foreach (['daily' => 'task.daily_title', 'achievement' => 'achievement.plural', 'login' => 'task.login', 'event' => 'event.plural', 'tutorial' => 'task.introduction'] as $tab => $title)
                            <li class="nav-item">
                                <a class="nav-link"
                                   :class="{active: isSelectedTab('{{ $tab }}')}"
                                   href="#"
                                   @click.prevent="selectTab('{{ $tab }}')">
                                    {{ __("messages.{$title}") }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <p v-if="isFailed" class="highlight-danger mt-3 mb-0" role="alert">
                        {{ __('messages.task.failed') }}
                    </p>
                </div>

                <template v-if="isSelectedTab('daily')">
                    <div v-if="!data.daily.length" class="modal-body separator">
                        <p class="text-center">{{ __('messages.task.disabled') }}</p>
                    </div>
                    <div v-for="task in data.daily" :key="task.id" class="modal-body separator task-item" :class="{done: task.is_claimed}">
                        <div class="task-text">
                            <strong>@{{ task.title }}</strong>
                            <div class="progress">
                                <div class="progress-bar" :class="{'bg-success': task.count >= task.target}" :style="{width: progress(task)}"></div>
                            </div>
                            <small>@{{ task.count | number }} / @{{ task.target | number }}</small>
                            @include('partials.reward', ['reward' => 'task.reward'])
                        </div>
                        <span v-if="task.is_claimed" class="highlight-success"><i class="fas fa-check"></i> {{ __('messages.task.claimed') }}</span>
                        <button v-else type="button" class="btn btn-sm btn-success" :disabled="!task.is_claimable || isSubmitted" @click="claimDaily(task)">
                            {{ __('messages.task.claim') }}
                        </button>
                    </div>
                    <div v-if="data.daily.length" class="modal-body separator">
                        <p class="mb-1">
                            {{ __('messages.task.daily_bonus') }}
                            @include('partials.reward', ['reward' => 'data.daily_bonus'])
                        </p>
                        <small>{{ __('messages.task.reset') }}: @{{ data.reset_at | fromNow }}</small>
                    </div>
                </template>

                <template v-if="isSelectedTab('achievement')">
                    <div class="modal-body separator">
                        <p v-if="!data.achievements.length" class="text-center mb-0">{{ __('messages.achievement.disabled') }}</p>
                        <p v-else class="mb-0">{{ __('messages.achievement.description') }}</p>
                    </div>
                    <div v-for="item in data.achievements" :key="item.type" class="modal-body separator task-item">
                        <i class="fas fa-fw achievement-icon" :class="[item.icon, {'highlight-warning': item.tier}]"></i>
                        <div class="task-text">
                            <strong>@{{ item.name }}</strong>
                            <span class="achievement-tier">
                                <i v-for="tier in item.tier_count" :key="tier" class="fa-star" :class="tier > item.tier ? 'far' : 'fas highlight-warning'"></i>
                            </span>
                            <div class="progress">
                                <div class="progress-bar" :class="{'bg-success': item.is_done || item.is_claimable}" :style="{width: progress(item)}"></div>
                            </div>
                            <template v-if="!item.is_done">
                                <small>@{{ item.count | number }} / @{{ item.target | number }}</small>
                                @include('partials.reward', ['reward' => 'item.reward'])
                                <p><small>{{ __('messages.achievement.next_title') }}: „@{{ item.next_title }}“</small></p>
                            </template>
                            <div v-if="item.titles.length" class="achievement-titles">
                                <button v-for="title in item.titles"
                                        :key="title.key"
                                        type="button"
                                        class="btn btn-sm"
                                        :class="data.title === title.key ? 'btn-warning' : 'btn-primary'"
                                        :aria-pressed="data.title === title.key ? 'true' : 'false'"
                                        :disabled="isSubmitted"
                                        @click="chooseTitle(title)">
                                    <i v-if="data.title === title.key" class="fas fa-check"></i>
                                    @{{ title.name }}
                                </button>
                            </div>
                        </div>
                        <span v-if="item.is_done" class="highlight-success"><i class="fas fa-check"></i></span>
                        <button v-else type="button" class="btn btn-sm btn-success" :disabled="!item.is_claimable || isSubmitted" @click="claimAchievement(item)">
                            {{ __('messages.task.claim') }}
                        </button>
                    </div>
                </template>

                <template v-if="isSelectedTab('event')">
                    <div v-if="!data.events.length" class="modal-body separator">
                        <p class="text-center mb-0">{{ __('messages.event.empty') }}</p>
                    </div>
                    <div v-for="event in data.events" :key="event.id" class="modal-body separator task-item">
                        <i class="fas fa-fw achievement-icon" :class="[event.icon, {'highlight-warning': event.is_running}]"></i>
                        <div class="task-text">
                            <strong>@{{ event.name }}</strong>
                            <p>@{{ event.description }}</p>
                            <small v-if="event.is_running" class="highlight-success">{{ __('messages.event.ends') }} @{{ event.ended_at | fromNow }}</small>
                            <small v-else>{{ __('messages.event.starts') }} @{{ event.starts_at | fromNow }}</small>
                        </div>
                    </div>
                </template>

                <div v-if="isSelectedTab('login')" class="modal-body separator">
                    <p v-if="!data.login" class="text-center">{{ __('messages.task.disabled') }}</p>
                    <template v-else>
                        <p>{{ __('messages.task.login_description') }}</p>
                        <div class="task-days">
                            <div v-for="day in data.login.days" :key="day.day" class="task-day" :class="{done: day.is_claimed, active: day.is_claimable}">
                                <strong>{{ __('messages.task.day') }} @{{ day.day }}</strong>
                                @include('partials.reward', ['reward' => 'day.reward'])
                                <i v-if="day.is_claimed" class="fas fa-check highlight-success"></i>
                            </div>
                        </div>
                        <button type="button" class="btn btn-success btn-block" :disabled="!data.login.is_claimable || isSubmitted" @click="claimLogin()">
                            <template v-if="data.login.is_claimable">{{ __('messages.task.claim') }}</template>
                            <template v-else>{{ __('messages.task.claimed') }}</template>
                        </button>
                    </template>
                </div>

                <template v-if="isSelectedTab('tutorial')">
                    <div v-if="!data.tutorial.length" class="modal-body separator">
                        <p class="text-center">{{ __('messages.task.disabled') }}</p>
                    </div>
                    <div v-else-if="!currentStep" class="modal-body separator">
                        <p class="text-center highlight-success">{{ __('messages.task.done') }}</p>
                    </div>
                    <div v-for="(step, index) in data.tutorial" :key="step.key" class="modal-body separator task-item" :class="{done: step.is_claimed}">
                        <div class="task-text">
                            <strong>
                                <i v-if="step.is_claimed" class="fas fa-check highlight-success"></i>
                                <template v-else>@{{ index + 1 }}.</template>
                                @{{ step.title }}
                            </strong>
                            <template v-if="step === currentStep">
                                <p>@{{ step.description }}</p>
                                <div class="progress">
                                    <div class="progress-bar" :class="{'bg-success': step.is_claimable}" :style="{width: progress(step)}"></div>
                                </div>
                                <small>@{{ step.count }} / @{{ step.target }}</small>
                            </template>
                            <span v-if="!step.is_claimed">
                                @include('partials.reward', ['reward' => 'step.reward'])
                            </span>
                        </div>
                        <template v-if="step === currentStep">
                            <button v-if="step.is_claimable" type="button" class="btn btn-sm btn-success" :disabled="isSubmitted" @click="claimTutorial()">
                                {{ __('messages.task.claim') }}
                            </button>
                            <button v-else type="button" class="btn btn-sm btn-primary" @click="show(step)">
                                {{ __('messages.task.show') }}
                            </button>
                        </template>
                    </div>
                    <div v-if="currentStep" class="modal-body separator text-center">
                        <button type="button" class="btn btn-sm btn-link" @click="toggleTutorial()">
                            <template v-if="data.is_tutorial_hidden">{{ __('messages.task.unhide') }}</template>
                            <template v-else>{{ __('messages.task.hide') }}</template>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>
</task>
