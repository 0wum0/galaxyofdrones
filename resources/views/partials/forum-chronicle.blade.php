{{-- The topic with everything that is new: pictures, chapters and short texts. A tap opens the explanation. --}}
<div class="chronicle">
    <div class="announcement-hero" :style="{backgroundImage: `url('${post.chronicle.image}')`}">
        <h3 v-text="post.chronicle.title"></h3>
    </div>
    <p class="chronicle-intro" v-text="post.chronicle.intro"></p>
    <nav class="chronicle-nav" aria-label="{{ __('messages.updates.chapters') }}">
        <button v-for="(chapter, index) in post.chronicle.chapters" :key="index" type="button" @click="openChapter(index)">
            <span v-text="chapter.name"></span> <b v-text="chapter.entries.length"></b>
        </button>
    </nav>
    <section v-for="(chapter, index) in post.chronicle.chapters" :key="index" :data-chapter="index">
        <h4 :style="{backgroundImage: `url('${chapter.image}')`}"><span v-text="chapter.name"></span></h4>
        <div class="chronicle-grid">
            <details v-for="(entry, number) in chapter.entries" :key="number" :class="`is-${entry.badge}`">
                <summary>
                    <img :src="entry.image" alt="" loading="lazy">
                    <span>
                        <strong v-text="entry.title"></strong>
                        <small v-text="entry.text"></small>
                    </span>
                    @include('partials.announcement-badge')
                    <i class="fas fa-chevron-down"></i>
                </summary>
                <p v-text="entry.detail"></p>
                <button v-if="entry.event" type="button" class="btn btn-sm btn-outline-primary" @click="openWindow(entry.event)">
                    {{ __('messages.updates.try') }} <i class="fas fa-angle-right"></i>
                </button>
            </details>
        </div>
    </section>
    <p class="chronicle-outro" v-text="post.chronicle.outro"></p>
</div>
