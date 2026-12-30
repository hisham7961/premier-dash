<script setup>
/*
 * How far each source of files is brought: a lane for each, on the same days, and today at their end. A file is as long as
 * the days it holds; one that names no days is a stroke on the day it was brought. What is taken in is whole, what waits is an
 * outline, what was taken back is broken. The source that is furthest behind stands first, one nothing came for last.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import UiIcon from '../../UiIcon.vue';
import { dayIn, formatDate, formatDateRange } from '../../../lib/format.js';
import { LOOKS, byReach } from '../../../lib/enterprise/files.js';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../figureText.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    sources: { type: Array, required: true },
    files: { type: Array, required: true },
    /** The source the list is narrowed to. */
    chosen: { type: String, default: '' },
    near: { type: Number, default: null },
    /** Where one file is told of. */
    at: { type: Function, required: true },
});
const emit = defineEmits(['bring', 'choose']);
const { t, locale } = useI18n();
const opens = useOpenable();
const word = (key, more) => t(`enterprise.files.${key}`, more);
const named = (one) => (one ? inLanguage(locale.value, one.name, one.name_ar) : null);

const dayOf = (day) => Date.parse(`${day}T00:00:00Z`) / 86400000;
const today = dayIn(new Date().toISOString());
const daysOf = ({ from, to }) => (from === null ? null : from === to ? formatDate(from, locale.value) : formatDateRange(from, to, locale.value));
const spans = computed(() => props.files.filter(({ source }) => source).map((one) => ({ one, from: one.from ?? dayIn(one.looked.at), to: one.to ?? one.from ?? dayIn(one.looked.at) })));
const axis = computed(() => ({ first: spans.value.map(({ from }) => from).sort()[0] ?? today, last: [today, ...spans.value.map(({ to }) => to)].sort().at(-1) }));
const place = (from, to) => {
    const [begin, whole] = [dayOf(axis.value.first), dayOf(axis.value.last) - dayOf(axis.value.first) + 1];

    return { insetInlineStart: `${((dayOf(from) - begin) / whole) * 100}%`, inlineSize: `${((dayOf(to) - dayOf(from) + 1) / whole) * 100}%` };
};
const lanes = computed(() => byReach(props.sources, props.files).map((source) => ({
    source, files: spans.value.filter(({ one }) => one.source.id === source.id).reverse().map(({ one, from, to }) => ({
        one, look: LOOKS[one.state.key] ?? 'waits', isStroke: one.from === null, style: place(from, to),
        title: inOneLine([one.name, daysOf(one), named(one.state)], locale.value),
    })),
    says: source.covered_to ? word('source.covered', { day: formatDate(source.covered_to, locale.value) }) : source.has_files ? null : word('source.none'),
})));
</script>

<template>
  <div class="reach" role="group" :aria-label="word('sources.title')">
    <div v-for="{ source, files: brought, says } in lanes" :key="source.id" class="lane">
      <div class="lane__who">
        <button v-if="brought.length > 0" type="button" class="lane__name" :aria-pressed="chosen === String(source.id)" @click="emit('choose', chosen === String(source.id) ? '' : String(source.id))"><bdi>{{ source.name }}</bdi></button>
        <span v-else class="lane__name"><bdi>{{ source.name }}</bdi></span>
        <span class="lane__kind">{{ inOneLine([named(source.kind), source.currency], locale) }}</span>
      </div>
      <div class="lane__days" :class="{ 'lane__days--none': brought.length === 0 }">
        <component :is="opens(at(one.id)) ? RouterLink : 'span'" v-for="{ one, look, isStroke, style, title } in brought" :key="one.id" class="file" :class="[`file--${look}`, { 'file--stroke': isStroke, 'is-near': near === one.id }]" :style="style" :to="opens(at(one.id)) ?? undefined" :role="opens(at(one.id)) ? undefined : 'img'" :title="title" :aria-label="title"><i aria-hidden="true" /></component>
      </div>
      <p class="lane__says">{{ says === null ? '' : isolateFigures(says) }}</p>
      <button type="button" class="lane__act" :aria-label="calledBy(word('bring.title'), source.name)" :title="word('bring.title')" @click="emit('bring', String(source.id))"><UiIcon name="plus" :size="18" /></button>
    </div>
    <div class="lane lane--axis" aria-hidden="true"><div class="axis"><bdi>{{ formatDate(axis.first, locale) }}</bdi><bdi>{{ axis.last === today ? word('reach.today') : formatDate(axis.last, locale) }}</bdi></div></div>
  </div>
</template>

<style scoped>
.reach { display: grid; gap: var(--space-1); }
.lane { display: grid; grid-template-columns: minmax(8rem, 15rem) minmax(0, 1fr) 6.5rem 40px; align-items: center; gap: 0 var(--space-4); min-block-size: 52px; }
.lane__who { display: grid; justify-items: start; min-inline-size: 0; }
.lane__name { padding: 0; border: 0; background: none; color: var(--text); font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); text-align: start; overflow-wrap: anywhere; }
button.lane__name { cursor: pointer; text-underline-offset: 3px; }
button.lane__name:hover, .lane__name[aria-pressed='true'] { text-decoration-line: underline; }
.lane__kind { margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-3); }
.lane__says { margin: 0; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); font-variant-numeric: tabular-nums; }
.lane__act { display: grid; place-items: center; inline-size: 40px; block-size: 40px; border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text); cursor: pointer; }
.lane__act:hover { background: var(--text); color: var(--tile); }
/* Time runs from left to right in both languages. */
.lane__days { position: relative; direction: ltr; block-size: 32px; background: linear-gradient(var(--hatch), var(--hatch)) center / 100% 1px no-repeat; }
.lane__days--none { background: none; }
.lane__days--none::before { content: ''; position: absolute; inset: 50% 0 auto; border-block-start: 2px dashed var(--hatch); }
.file { position: absolute; inset-block: 0; display: grid; align-items: center; min-inline-size: 14px; }
.file i { display: block; block-size: 14px; border-radius: var(--corner-pill); background: var(--teal-hue); box-shadow: 0 0 0 2px var(--tile); }
.file--waits i { background: var(--tile); border: 3px solid var(--lime-hue); }
.file--back i { background: var(--tile); border: 2px dashed var(--text-3); }
.file--stroke i { inline-size: 6px; block-size: 24px; margin-inline: auto; }
.file--stroke.file--waits i { inline-size: 12px; }
.file--stroke { inline-size: 14px !important; }
.file:hover i, .file.is-near i { block-size: 26px; }
.axis { grid-column: 2; direction: ltr; display: flex; justify-content: space-between; gap: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
.lane--axis { min-block-size: 0; }
@media (max-width: 760px) {
  .lane { grid-template-columns: minmax(0, 1fr) 40px; gap: var(--space-1) var(--space-3); padding-block: var(--space-2); }
  .lane__act { grid-area: 1 / 2; }
  .lane__days, .lane__says, .axis { grid-column: 1 / -1; }
  .lane--axis { padding: 0; }
}
</style>
