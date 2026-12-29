<div class="queue-head">
    <img class="art" src="{{ App\Game\NewsManager::image('queue') }}" alt="">
    <div>
        <h5>{{ __('messages.queue.title') }}</h5>
        <small>{{ __('messages.queue.help') }}</small>
    </div>
</div>
<ol v-if="data.queue.length" class="queue-list">
    <li v-for="item in data.queue" :key="item.id">
        <span v-if="item.unit_id" class="item item-sm" :class="{id: item.unit_id} | item('unit')"></span>
        <div>
            <strong v-if="item.unit_id">@{{ item.quantity | number }} x @{{ item.name }}</strong>
            <strong v-else>{{ __('messages.queue.level') }} @{{ item.level }}</strong>
            <small>
                <span class="highlight-warning"><i class="fas fa-bolt"></i> @{{ item.cost | number }}</span>
                <span><i class="far fa-clock"></i> @{{ item.time | timer }}</span>
            </small>
        </div>
        <button type="button" class="btn btn-sm btn-danger" title="{{ __('messages.queue.remove') }}" aria-label="{{ __('messages.queue.remove') }}" :disabled="isQueueSubmitted" @click="dequeue(item)">
            <i class="fas fa-times"></i>
        </button>
    </li>
</ol>
<p v-if="data.queue_waits_for === 'energy'" class="highlight-warning"><i class="fas fa-hourglass-half"></i> {{ __('messages.queue.energy') }}</p>
<p v-if="data.queue_waits_for === 'supply'" class="highlight-warning"><i class="fas fa-hourglass-half"></i> {{ __('messages.queue.supply') }}</p>
<p v-if="queueError" class="highlight-danger" role="alert">
    <template v-if="queueError === 'failed'">{{ __('messages.queue.failed') }}</template>
    <template v-else>@{{ queueError }}</template>
</p>
