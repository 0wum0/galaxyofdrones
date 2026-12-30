@php
    use App\Game\ForumManager;
    use App\Game\NewsManager;
    use App\Models\ForumTopic;

    $texts = collect(trans('messages.forum'))->only([
        'title', 'found', 'latest', 'failed', 'wrote', 'delete', 'cancel', 'delete_confirm', 'delete_topic_confirm',
    ]);
    $avatar = '<img class="art art-sm" :src="%1$s.avatar" alt="" loading="lazy">';
@endphp
<forum url="{{ route('api_forum') }}" :texts="{{ $texts->toJson() }}" inline-template>
    <div class="forum modal fade" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div v-if="home || list || topic" class="modal-content">
                <div class="modal-header">
                    <button v-if="view !== 'home'" type="button" class="btn btn-sm btn-outline-primary forum-back" @click="back()">
                        <i class="fas fa-arrow-left"></i>
                        <span class="sr-only">{{ __('messages.forum.back') }}</span>
                    </button>
                    <h5 class="modal-title">@{{ heading }}</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>

                <template v-if="view === 'home'">
                    <div class="art-banner" style="background-image: url('{{ NewsManager::image('banner-forum') }}')">
                        <p>{{ __('messages.forum.banner') }}</p>
                    </div>
                    <div class="modal-body forum-bar">
                        <form class="input-group" role="search" @submit.prevent="find()">
                            <input type="search" class="form-control" maxlength="100" v-model="search"
                                   placeholder="{{ __('messages.forum.search') }}" aria-label="{{ __('messages.forum.search') }}">
                            <div class="input-group-append">
                                <button class="btn btn-primary" :disabled="!search.trim()">
                                    <i class="fas fa-search"></i><span class="sr-only">{{ __('messages.forum.search') }}</span>
                                </button>
                            </div>
                        </form>
                        <button type="button" class="btn btn-primary" @click="openList({})">
                            <i class="fas fa-clock"></i> {{ __('messages.forum.latest') }}
                        </button>
                        <button v-if="unreadCount" type="button" class="btn btn-outline-primary" @click="readAll()">
                            <i class="fas fa-check-double"></i> {{ __('messages.forum.read_all') }}
                        </button>
                    </div>
                    <div v-for="group in home.groups" :key="group.id" class="modal-body separator forum-group">
                        <h5>@{{ group.name }}</h5>
                        <button v-for="item in group.categories" :key="item.id" type="button" class="forum-category"
                                :class="{new: item.unread_count}" @click="openList({category: item.id})">
                            <img class="art" :src="item.image" alt="" loading="lazy">
                            <span class="forum-main">
                                <strong>
                                    @{{ item.name }}
                                    <span v-if="item.unread_count" class="badge badge-danger">@{{ item.unread_count }} {{ __('messages.forum.new') }}</span>
                                    <i v-if="item.is_team" class="fas fa-lock" title="{{ __('messages.forum.team_only') }}"></i>
                                </strong>
                                <span>@{{ item.description }}</span>
                                <small v-if="item.last">
                                    <i class="fas fa-comment"></i> @{{ item.last.title }} · @{{ item.last.author }}, @{{ item.last.created_at | fromNow }}
                                </small>
                            </span>
                            <small class="forum-count"><b>@{{ item.topic_count | number }}</b> {{ __('messages.forum.topics') }}</small>
                        </button>
                    </div>
                </template>

                <template v-if="view === 'list'">
                    <div v-if="category" class="modal-body forum-intro">
                        <img class="art" :src="category.image" alt="">
                        <p>@{{ category.description }}</p>
                        <button v-if="category.can_create" type="button" class="btn btn-success" @click="write()">
                            <i class="fas fa-pen"></i> {{ __('messages.forum.create') }}
                        </button>
                    </div>
                    <p v-if="!list.topics.data.length" class="modal-body separator text-center mb-0">
                        <template v-if="filter.q">{{ __('messages.forum.nothing') }}</template>
                        <template v-else-if="category && category.can_create">{{ __('messages.forum.empty') }}</template>
                        <template v-else>{{ __('messages.forum.empty_read') }}</template>
                    </p>
                    <button v-for="item in list.topics.data" :key="item.id" type="button" class="modal-body separator tile forum-topic"
                            :class="{new: item.is_unread}" @click="openTopic(item.id)">
                        {!! sprintf($avatar, 'item.author') !!}
                        <span class="forum-main">
                            <strong>
                                <i v-if="item.is_pinned" class="fas fa-thumbtack" title="{{ __('messages.forum.pinned') }}"></i>
                                <i v-if="item.is_closed" class="fas fa-lock" title="{{ __('messages.forum.closed') }}"></i>
                                @{{ item.title }}
                                <span v-if="item.is_unread" class="badge badge-danger">{{ __('messages.forum.new') }}</span>
                                @include('partials.forum-status', ['status' => 'item.status'])
                            </strong>
                            <small>
                                @{{ item.author.name }}<template v-if="!category"> · @{{ item.category }}</template><template v-if="item.last">
                                · @{{ item.last.author }}, @{{ item.last.created_at | fromNow }}</template>
                            </small>
                        </span>
                        <small class="forum-count">
                            <span title="{{ __('messages.forum.replies') }}"><i class="fas fa-comment"></i> @{{ item.reply_count | number }}</span>
                            <span v-if="item.like_count" title="{{ __('messages.forum.like') }}"><i class="fas fa-thumbs-up"></i> @{{ item.like_count | number }}</span>
                        </small>
                    </button>
                    @include('partials.pager')
                </template>

                <form v-if="view === 'write'" @submit.prevent="create()">
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="required" for="forum-title">{{ __('messages.forum.topic_title') }}</label>
                            <input id="forum-title" class="form-control form-control-lg" minlength="3" maxlength="120" required
                                   v-model="title" placeholder="{{ __('messages.forum.topic_placeholder') }}">
                        </div>
                        <div class="form-group">
                            <label class="required" for="forum-body">{{ __('messages.forum.body') }}</label>
                            <textarea id="forum-body" class="form-control" rows="8" maxlength="10000" required v-model="body"></textarea>
                        </div>
                        <small><i class="fas fa-eye"></i> {{ __('messages.forum.public') }}</small>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-success btn-lg btn-block" :disabled="isSubmitted">{{ __('messages.forum.send') }}</button>
                    </div>
                </form>

                <template v-if="view === 'topic'">
                    <div class="modal-body forum-head">
                        <h4>
                            <i v-if="topic.topic.is_pinned" class="fas fa-thumbtack" title="{{ __('messages.forum.pinned') }}"></i>
                            <i v-if="topic.topic.is_closed" class="fas fa-lock" title="{{ __('messages.forum.closed') }}"></i>
                            @{{ topic.topic.title }}
                            @include('partials.forum-status', ['status' => 'topic.topic.status'])
                        </h4>
                        <button v-if="topic.is_team" type="button" class="btn btn-sm btn-outline-primary"
                                :aria-expanded="isManaging ? 'true' : 'false'" @click="isManaging = !isManaging">
                            <i class="fas fa-user-shield"></i> {{ __('messages.forum.manage') }}
                        </button>
                    </div>
                    <form v-if="isManaging" class="modal-body separator forum-manage" @submit.prevent="manage()">
                        <label>{{ __('messages.forum.topic_title') }}
                            <input class="form-control" minlength="3" maxlength="120" required v-model="form.title">
                        </label>
                        <label v-if="categories.length">{{ __('messages.forum.move') }}
                            <select class="form-control" v-model="form.category_id">
                                <option v-for="item in categories" :key="item.id" :value="item.id">@{{ item.name }}</option>
                            </select>
                        </label>
                        <label v-if="form.status">{{ __('messages.forum.status') }}
                            <select class="form-control" v-model="form.status">
                                @foreach (ForumTopic::STATUSES as $status)
                                    <option value="{{ $status }}">{{ __("messages.forum.statuses.{$status}") }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div>
                            <label class="forum-check"><input type="checkbox" v-model="form.is_pinned"> {{ __('messages.forum.pin') }}</label>
                            <label class="forum-check"><input type="checkbox" v-model="form.is_closed"> {{ __('messages.forum.close') }}</label>
                        </div>
                        <button class="btn btn-success" :disabled="isSubmitted">{{ __('messages.forum.save') }}</button>
                    </form>

                    <article v-for="post in topic.posts.data" :key="post.id" :data-post="post.id" class="modal-body separator tile forum-post"
                             :class="{new: post.is_new, team: post.author.role}">
                        <div v-if="post.is_blocked && !shownIds.includes(post.id)">
                            <i class="fas fa-ban"></i> {{ __('messages.forum.blocked') }}
                            <button type="button" class="btn btn-sm btn-link" @click="shownIds.push(post.id)">{{ __('messages.forum.show') }}</button>
                        </div>
                        <template v-else>
                            <header>
                                {!! sprintf($avatar, 'post.author') !!}
                                <div class="forum-main">
                                    <strong>
                                        <a v-if="post.author.username" href="#" @click.prevent="openUser(post.author.username)">@{{ post.author.name }}</a>
                                        <template v-else>@{{ post.author.name }}</template>
                                        @foreach (['admin', 'moderator'] as $role)
                                            <span v-if="post.author.role === '{{ $role }}'" class="badge badge-team"><i class="fas fa-user-shield"></i> {{ __("messages.team.{$role}") }}</span>
                                        @endforeach
                                        <span v-if="post.is_new" class="badge badge-danger">{{ __('messages.forum.new') }}</span>
                                    </strong>
                                    <small>
                                        @{{ post.created_at | fromNow }}<template v-if="post.edited_at">, {{ __('messages.forum.edited') }}</template><template
                                            v-if="topic.is_team && post.author.is_muted">, {{ __('messages.forum.is_muted') }}</template>
                                    </small>
                                </div>
                            </header>
                            <form v-if="editId === post.id" @submit.prevent="save(post)">
                                <textarea class="form-control" rows="6" maxlength="10000" required v-model="editBody" aria-label="{{ __('messages.forum.body') }}"></textarea>
                                <div class="forum-actions">
                                    <button class="btn btn-sm btn-success" :disabled="isSubmitted">{{ __('messages.forum.save') }}</button>
                                    <button type="button" class="btn btn-sm btn-link" @click="editId = undefined">{{ __('messages.forum.cancel') }}</button>
                                </div>
                            </form>
                            <template v-else>
                                <template v-if="post.chronicle">@include('partials.forum-chronicle')</template>
                                <div v-else class="forum-text" v-html="post.body"></div>
                                <div class="forum-actions">
                                    <button type="button" class="btn btn-sm" :class="post.is_liked ? 'btn-success' : 'btn-outline-primary'"
                                            :disabled="post.is_own" :aria-pressed="post.is_liked ? 'true' : 'false'"
                                            title="{{ __('messages.forum.like') }}" @click="like(post)">
                                        <i class="fas fa-thumbs-up"></i> @{{ post.like_count | number }}
                                        <span class="sr-only">{{ __('messages.forum.like') }}</span>
                                    </button>
                                    <button v-if="topic.topic.can_reply && !post.chronicle" type="button" class="btn btn-sm btn-link" title="{{ __('messages.forum.quote') }}" @click="quote(post)">
                                        <i class="fas fa-quote-right"></i> <span>{{ __('messages.forum.quote') }}</span>
                                    </button>
                                    <button v-if="post.can_edit" type="button" class="btn btn-sm btn-link" title="{{ __('messages.forum.edit') }}" @click="edit(post)">
                                        <i class="fas fa-pencil-alt"></i> <span>{{ __('messages.forum.edit') }}</span>
                                    </button>
                                    <button v-if="post.can_delete" type="button" class="btn btn-sm btn-link" title="{{ __('messages.forum.delete') }}" @click="remove(post)">
                                        <i class="fas fa-trash-alt"></i> <span>{{ __('messages.forum.delete') }}</span>
                                    </button>
                                    <button v-if="topic.is_team && post.author.username && !post.is_own" type="button" class="btn btn-sm btn-link"
                                            title="{{ __('messages.forum.mute') }}" @click="muted = muted === post.id ? undefined : post.id">
                                        <i class="fas fa-volume-mute"></i> <span>{{ __('messages.forum.mute') }}</span>
                                    </button>
                                    <button v-if="!post.is_own && post.author.username" type="button" class="btn btn-sm btn-link" title="{{ __('messages.report.title') }}" @click="report(post)">
                                        <i class="fas fa-flag"></i> <span>{{ __('messages.report.title') }}</span>
                                    </button>
                                </div>
                                <div v-if="muted === post.id" class="forum-actions">
                                    @foreach (array_filter(ForumManager::MUTE_DAYS) as $days)
                                        <button type="button" class="btn btn-sm btn-warning" @click="mute(post.author.username, {{ $days }})">{{ trans_choice('messages.forum.mute_days', $days) }}</button>
                                    @endforeach
                                    <button v-if="post.author.is_muted" type="button" class="btn btn-sm btn-success" @click="mute(post.author.username, 0)">{{ __('messages.forum.mute_end') }}</button>
                                </div>
                            </template>
                        </template>
                    </article>

                    @include('partials.pager')

                    <form v-if="topic.topic.can_reply" class="modal-body separator" @submit.prevent="reply()">
                        <label for="forum-reply">{{ __('messages.forum.answer') }}</label>
                        <textarea id="forum-reply" ref="reply" class="form-control" rows="4" maxlength="10000" required v-model="body"></textarea>
                        <button class="btn btn-success mt-2" :disabled="isSubmitted">
                            <i class="fas fa-paper-plane"></i> {{ __('messages.forum.answer_send') }}
                        </button>
                    </form>
                    <p v-else class="modal-body separator text-center mb-0"><i class="fas fa-lock"></i> {{ __('messages.forum.is_closed') }}</p>
                </template>

                <p v-if="error" class="modal-body separator highlight-danger mb-0" role="alert">@{{ error }}</p>
            </div>
        </div>
    </div>
</forum>
