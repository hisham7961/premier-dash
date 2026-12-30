<script setup>
/*
 * The results that wait, on the desks they wait at: whoever has to look, how many lie there and which has lain longest, and beside them the faces of
 * those who did them, the oldest first, each the way to its review. The reader's own desk comes first with the ring of now, then what nobody
 * was asked to look at, then the fullest. What the answer only counts is said in one line.
 */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { amidLine, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    /** How many wait in all. */
    all: { type: Number, required: true },
    /** Those that are told one by one, the oldest first. */
    reviews: { type: Array, required: true },
    /** The number of the reader as a reviewer, `u1`, and how many wait for them, as the server counts. */
    reader: { type: String, required: true },
    own: { type: Number, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.${key}`, values);
/** More faces than these on one desk are said by its figure alone. */
const MOST = 18;
const isNarrow = useNarrow('row');
const size = computed(() => (isNarrow.value ? 40 : 44));
const titled = (one) => one.order.title ?? word('review.noTitle');
const desks = computed(() => [...Map.groupBy(props.reviews, ({ reviewer }) => reviewer?.id ?? null)].map(([id, waiting]) => ({
    id, waiting, who: waiting[0].reviewer, isMine: id === props.reader, held: id === props.reader ? props.own : waiting.length, key: id ?? 'nobody',
    name: id === props.reader ? word('overview.mine') : id === null ? word('overview.nobodyAsked') : inLocale(waiting[0].reviewer, 'name', locale.value),
    to: id === null ? null : `/workforce/quality/reviews?state=waiting&reviewer=${id === props.reader ? 'me' : id}`,
})).sort((one, other) => (other.isMine - one.isMine) || ((other.id === null) - (one.id === null)) || (other.held - one.held)));
const rest = computed(() => props.all - props.reviews.length);
const says = (one) => inOneLine([titled(one), one.made_by && `${word('review.madeBy')} ${inLocale(one.made_by, 'name', locale.value)}`, amidLine(word('review.askedAt', { when: formatDateTime(one.asked_at, locale.value) }))].filter(Boolean), locale.value);
const near = ref(null);
</script>

<template>
  <div class="desks" @mouseleave="near = null">
    <ul class="desks__all">
      <li v-for="desk in desks" :key="desk.key" class="desk" :class="{ 'is-mine': desk.isMine }">
        <b class="desk__count">{{ formatNumber(desk.held, { locale }) }}</b>
        <div class="desk__who">
          <OpenableName :to="desk.to"><bdi>{{ desk.name }}</bdi></OpenableName>
          <small><bdi>{{ titled(desk.waiting[0]) }}</bdi></small>
        </div>
        <ul class="desk__pile">
          <li v-for="one in desk.waiting.slice(0, MOST)" :key="one.id" @mouseenter="near = one" @focusin="near = one" @focusout="near = null">
            <OpenableName class="desk__one" :to="one.to" :aria-label="isolateFigures(says(one))"><WhoFace v-if="one.made_by" :who="one.made_by" :size="size" /><i v-else :style="{ inlineSize: `${size}px`, blockSize: `${size}px` }" /></OpenableName>
          </li>
        </ul>
      </li>
    </ul>
    <p class="desks__told" aria-hidden="true">{{ near ? isolateFigures(says(near)) : '' }}</p>
    <OpenableName v-if="rest > 0" class="desks__rest" to="/workforce/quality/reviews?state=waiting">{{ isolateFigures(tn('workforce.quality.overview.more', rest)) }}</OpenableName>
  </div>
</template>

<style scoped>
.desks { container: desks / inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); min-width: 0; }
.desks ul { margin: 0; padding: 0; list-style: none; }
.desk { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: var(--space-2) var(--space-4); padding-block: var(--space-3); border-block-start: 1px solid var(--line); }
.desk__count { min-inline-size: 1.4em; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); font-variant-numeric: tabular-nums; }
.desk__who { display: grid; min-width: 0; line-height: var(--leading-body); font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.desk__who small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.desk__pile { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: var(--space-2); }
.desk__one { display: grid; border-radius: 28%; }
.desk__one i { display: block; border: 2px dashed var(--text-3); border-radius: 28%; }
.is-mine .desk__one { outline: 3px solid var(--signal); outline-offset: 2px; }
.is-mine .desk__pile { gap: var(--space-4); padding: var(--space-1); }
.desks__told { min-block-size: 1.6em; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.desks__rest { justify-self: start; display: inline-flex; align-items: center; min-height: 44px; font-weight: var(--weight-word); }
@container desks (min-width: 34rem) {
    .desk { grid-template-columns: auto minmax(0, 11rem) minmax(0, 1fr); }
    .desk__pile { grid-column: auto; }
}
@media (max-width: 640px) { .desks__told { display: none; } }
</style>
