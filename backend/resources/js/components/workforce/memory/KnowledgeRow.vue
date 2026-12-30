<script setup>
/* One thing an office remembers, in a list: its words, whose they are, what they rest on, and whether they are out of date. */
import { computed } from 'vue';
import OneLine from '../shared/OneLine.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import { calledOf, placeOf, wordOf } from '../../../lib/workforce/memory.js';
import { amidLine, comma, directionOf } from '../../../lib/bilingual.js';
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
    /** Whose it is stands over it, and that a person said it is told once for all of them. */
    placed: { type: Boolean, default: false },
    /** It is pointed at where it is drawn. */
    lit: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.${key}`, values);
const title = computed(() => calledOf(props.item, t));
const facts = computed(() => [
    wordOf(t, 'kind', props.item.kind),
    !props.placed && placeOf(props.item, t, locale.value),
    props.item.source ? (props.item.source.title ?? wordOf(t, 'source', props.item.source.kind)) : !(props.placed && props.item.authority === 'person') && wordOf(t, 'authority', props.item.authority),
    amidLine(word('list.seen', { day: formatDate(props.item.observed_on, locale.value) })),
    props.item.state === 'coming' && amidLine(word('list.from', { day: formatDate(props.item.valid_from, locale.value) })),
    props.item.valid_until && amidLine(word('list.until', { day: formatDate(props.item.valid_until, locale.value) })),
].filter(Boolean));
</script>

<template>
  <OneLine :class="{ 'is-lit': lit }">
    <template #name>
      <span v-if="current"><bdi :dir="directionOf(title, locale)">{{ isolateFigures(title) }}</bdi> <small class="now">{{ word('item.now') }}</small></span>
      <OpenableName v-else :to="`/workforce/memory/${item.id}`"><bdi :dir="directionOf(title, locale)">{{ isolateFigures(title) }}</bdi></OpenableName>
    </template>
    <template #under>
      <p v-if="item.withheld" class="text">{{ word(`withheld.${item.withheld}`) }}</p>
      <p v-else class="text"><bdi>{{ item.text }}</bdi></p>
      <p v-if="item.out_of_date" class="late">{{ wordOf(t, 'outOfDate', item.out_of_date) }}</p>
      <p v-if="item.flags.length > 0 && !item.withheld" class="late">{{ word('flagged') }}</p>
      <span class="facts"><template v-for="(fact, i) in facts" :key="fact"><bdi :dir="directionOf(fact, locale)">{{ isolateFigures(fact) }}</bdi><template v-if="i < facts.length - 1">{{ comma(locale) }}</template></template></span>
      <strong v-if="item.hold">{{ word('list.held') }}</strong>
    </template>
    <template v-if="stated" #end><StateMark of="knowledge" :state="item.state" /></template>
    <template v-if="$slots.acts" #acts><slot name="acts" /></template>
  </OneLine>
</template>

<style scoped>
.now { font-size: var(--type-0); font-weight: 500; color: var(--text-3); }
.text, .late { flex: 0 0 100%; padding-inline-end: max(0px, 100% - 78ch); }
.is-lit { background: var(--up); box-shadow: 0 0 0 var(--space-3) var(--up); border-radius: var(--corner-small); }
.text { font-size: var(--type-2); display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; line-clamp: 3; overflow: hidden; line-height: var(--leading-read); color: var(--text-2); }
.late { color: var(--watch); }
strong { font-weight: 500; color: var(--text); }
</style>
