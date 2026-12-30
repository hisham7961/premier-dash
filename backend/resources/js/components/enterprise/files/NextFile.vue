<script setup>
/*
 * The next step with what is brought by hand. A file that waits for somebody comes first, on lime, with the way to what it
 * holds; one that is being worked on says so. Where none waits it is the source that is furthest behind, and bringing its
 * next file. `after` is the second piece under it: under a file that waits
 * the source to be brought next, and else the file that was taken in last.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { byReach, isUnderWay } from '../../../lib/enterprise/files.js';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    sources: { type: Array, required: true },
    files: { type: Array, required: true },
    at: { type: Function, required: true },
    after: Boolean,
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['bring']);
const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.${key}`, more);
const named = (one) => (one ? inLanguage(locale.value, one.name, one.name_ar) : null);

const waiting = computed(() => props.files.filter(({ state }) => ['looked', 'stopped'].includes(state.key)));
const first = computed(() => (props.after ? null : waiting.value[0] ?? props.files.find(isUnderWay) ?? null));
const others = computed(() => waiting.value.filter(({ id }) => id !== first.value?.id));
const isBusy = computed(() => waiting.value.length > 0 || props.files.some(isUnderWay));
const last = computed(() => props.files.filter(({ state, taken }) => state.key === 'taken' && taken).sort((one, other) => (one.taken.at < other.taken.at ? 1 : -1))[0] ?? null);
const behind = computed(() => byReach(props.sources, props.files).find(({ id }) => !props.after || waiting.value.every(({ source }) => source?.id !== id)) ?? null);
</script>

<template>
  <Tile v-if="first" v-bind="onSignal(!isUnderWay(first))" class="next" :title="named(first.state)" :wide="12" :grips="grips">
    <p class="next__name"><bdi>{{ first.name }}</bdi></p>
    <p v-if="isUnderWay(first)">{{ word(`file.working.${first.state.key}`) }}</p>
    <p v-else-if="first.why">{{ isolateFigures(inLanguage(locale, first.why.text, first.why.text_ar)) }}</p>
    <p v-else-if="first.kind">{{ named(first.kind) }}</p>
    <p v-if="first.source"><bdi>{{ first.source.name }}</bdi></p>
    <div class="next__act"><UiButton :variant="isUnderWay(first) ? 'secondary' : 'primary'" :to="at(first.id)" :aria-label="calledBy(word('next.look'), first.name)">{{ word('next.look') }}</UiButton></div>
    <ul v-if="others.length > 0" class="next__others"><li v-for="one in others" :key="one.id"><OpenableLink :to="at(one.id)"><bdi>{{ one.name }}</bdi></OpenableLink></li></ul>
  </Tile>
  <Tile v-else-if="behind && (!after || isBusy)" v-bind="after ? {} : onSignal(true)" class="next" :title="word('next.title')" :wide="12" :grips="grips">
    <p class="next__name next__name--source"><bdi>{{ behind.name }}</bdi></p>
    <p>{{ isolateFigures(behind.covered_to ? word('source.covered', { day: formatDate(behind.covered_to, locale) }) : behind.has_files ? named(behind.kind) : word('source.none')) }}</p>
    <div class="next__act"><UiButton :variant="after ? 'secondary' : 'primary'" :aria-label="calledBy(word('bring.title'), behind.name)" @click="emit('bring', String(behind.id))">{{ word('bring.title') }}</UiButton></div>
  </Tile>
  <Tile v-else-if="after && last && !isBusy" class="next" :title="word('next.last')" :wide="12" :to="at(last.id)">
    <p class="next__name next__name--source"><bdi>{{ last.name }}</bdi></p>
    <p>{{ isolateFigures(inOneLine([formatDateTime(last.taken.at, locale), last.rows.fresh > 0 ? tn('enterprise.files.history.fresh', last.rows.fresh, { n: formatNumber(last.rows.fresh, { locale }) }) : null], locale)) }}</p>
    <p v-if="last.source"><bdi>{{ last.source.name }}</bdi></p>
  </Tile>
</template>

<style scoped>
.next p { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.next p.next__name { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.next p.next__name--source { font-size: var(--type-3); }
.next__act { margin-block-start: var(--space-5); }
.next__others { display: grid; gap: var(--space-2); margin: var(--space-5) 0 0; padding: 0; list-style: none; font-size: var(--type-1); overflow-wrap: anywhere; }
.next__others a { color: inherit; font-weight: var(--weight-name); }
</style>
