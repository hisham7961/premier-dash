<script setup>
/* One thing an office remembers, in a list: its words, whose they are, what they rest on, and whether they are out of date. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import { calledOf, placeOf, wordOf } from '../../../lib/workforce/memory.js';
import { directionOf } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As the list of the server gives it. */
    item: { type: Object, required: true },
    /** It is the one being read, among its own versions. */
    current: { type: Boolean, default: false },
    /** Its state is said. Left out where every one of the list is in use. */
    stated: { type: Boolean, default: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.${key}`, values);
const title = computed(() => calledOf(props.item, t));
const facts = computed(() => [
    wordOf(t, 'kind', props.item.kind),
    placeOf(props.item, t, locale.value),
    props.item.source ? (props.item.source.title ?? wordOf(t, 'source', props.item.source.kind)) : wordOf(t, 'authority', props.item.authority),
    word('list.seen', { day: formatDate(props.item.observed_on, locale.value) }),
    props.item.state === 'coming' && word('list.from', { day: formatDate(props.item.valid_from, locale.value) }),
    props.item.valid_until && word('list.until', { day: formatDate(props.item.valid_until, locale.value) }),
].filter(Boolean));
</script>

<template>
  <li class="kept">
    <div class="kept__head">
      <p class="kept__name" :class="{ 'kept__name--none': item.withheld }">
        <span v-if="current"><bdi :dir="directionOf(title, locale)">{{ isolateFigures(title) }}</bdi> <span class="kept__now">{{ word('item.now') }}</span></span>
        <OpenableName v-else :to="`/workforce/memory/${item.id}`"><bdi :dir="directionOf(title, locale)">{{ isolateFigures(title) }}</bdi></OpenableName>
      </p>
      <StateMark v-if="stated" of="knowledge" :state="item.state" />
    </div>
    <p v-if="item.withheld" class="kept__text kept__text--none">{{ word(`withheld.${item.withheld}`) }}</p>
    <p v-else class="kept__text"><bdi>{{ item.text }}</bdi></p>
    <p v-if="item.out_of_date" class="kept__late">{{ wordOf(t, 'outOfDate', item.out_of_date) }}</p>
    <p v-if="item.flags.length > 0 && !item.withheld" class="kept__late">{{ word('flagged') }}</p>
    <ul class="kept__facts">
      <li v-for="fact in facts" :key="fact"><bdi :dir="directionOf(fact, locale)">{{ isolateFigures(fact) }}</bdi></li>
      <li v-if="item.hold" class="kept__hold">{{ word('list.held') }}</li>
    </ul>
  </li>
</template>

<style scoped>
.kept { padding: var(--space-4) var(--space-4); }
.kept + .kept { border-block-start: 1px solid var(--border); }
.kept__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.kept__name { margin: 0; flex: 1 1 200px; min-width: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.kept__name a { color: var(--brand-ink); text-decoration-line: underline; }
.kept__name--none { font-weight: 500; }
.kept__now { font-size: var(--type-0); font-weight: 500; color: var(--text-muted); }
.kept__text { margin: var(--space-1) 0 0; max-width: 78ch; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; line-clamp: 3; overflow: hidden; }
.kept__text--none { color: var(--text-muted); }
.kept__late { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); }
.kept__facts { list-style: none; margin: var(--space-2) 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.kept__facts li { min-width: 0; overflow-wrap: anywhere; }
.kept__hold { font-weight: 500; color: var(--text); }
</style>
