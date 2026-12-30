<script setup>
/*
 * Reports of harm along the days they came in on, a line for each measure of how bad it was, the worst above. A report nobody has
 * finished drags its bar behind it up to today: that is how long somebody has waited for an answer. One nobody has looked at is solid,
 * one that is being assessed is hollow, one that is done is a quiet mark. Time runs from left to right in both languages.
 */
import { computed } from 'vue';
import { formatDate } from '../../../lib/format.js';
import { daysBetween } from '../../../lib/legalDuty.js';
import { HARMS, SERIOUS } from '../../../lib/legalProducts.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rows: { type: Array, required: true }, label: { type: String, required: true } });
const near = defineModel('near', { type: Number, default: null });
const { t, locale } = useI18n();

const LOOKS = { recorded: 'waits', under_assessment: 'open' };
const lookOf = ({ state }) => LOOKS[state] ?? 'done';
/** At the least a month, so that what came in yesterday does not fill the whole measure. */
const reach = computed(() => Math.max(30, ...props.rows.map((row) => daysBetween(row.reported_on, today()))) * 1.06);
const at = (day) => 100 - (Math.max(0, daysBetween(day, today())) / reach.value) * 100;
const lanes = computed(() => HARMS.map((key) => ({
    key, name: t(`legal.products.reports.howSerious.${key}`), hue: SERIOUS.includes(key) ? 'coral' : key === 'not_known' ? 'orchid' : 'amber',
    marks: props.rows.filter((row) => row.severity === key).map((row) => ({ id: row.id, look: lookOf(row), from: at(row.reported_on) })),
})));
const looks = computed(() => ['waits', 'open', 'done'].filter((look) => props.rows.some((row) => lookOf(row) === look)));
const first = computed(() => formatDate(new Date(Date.parse(`${today()}T12:00:00Z`) - Math.round(reach.value) * 86_400_000).toISOString().slice(0, 10), locale.value));
</script>

<template>
  <figure class="harm" :aria-label="label">
    <div v-for="lane in lanes" :key="lane.key" class="harm__lane" :class="[`hue-${lane.hue}`, { 'is-empty': lane.marks.length === 0 }]">
      <span class="harm__name">{{ lane.name }}</span>
      <span class="harm__days" dir="ltr" aria-hidden="true">
        <template v-for="mark in lane.marks" :key="mark.id">
          <i v-if="mark.look !== 'done'" class="harm__tail" :class="{ 'is-quiet': near !== null && near !== mark.id, 'is-hollow': mark.look === 'open' }" :style="{ insetInlineStart: `${mark.from}%` }" />
          <i class="harm__mark" :class="[`is-${mark.look}`, { 'is-quiet': near !== null && near !== mark.id }]" :style="{ insetInlineStart: `${mark.from}%` }" @pointerenter="near = mark.id" @pointerleave="near = null" />
        </template>
        <i class="harm__today" />
      </span>
    </div>
    <p class="harm__measure" aria-hidden="true"><span dir="ltr"><i><bdi>{{ first }}</bdi></i><b><bdi>{{ t('legal.shared.today') }}</bdi></b></span></p>
    <figcaption><span v-for="look in looks" :key="look" class="hue-coral"><i class="harm__mark" :class="`is-${look}`" aria-hidden="true" />{{ t(`legal.products.reports.look.${look}`) }}</span></figcaption>
  </figure>
</template>

<style scoped>
.harm { margin: 0; font-size: var(--type-1); }
.harm__lane, .harm__measure { display: grid; grid-template-columns: 6.5rem minmax(0, 1fr); gap: var(--space-4); align-items: center; }
.harm__lane { min-block-size: calc(var(--space-6) + var(--space-1)); }
.harm__name { line-height: var(--leading-head); }
.is-empty .harm__name { color: var(--text-3); }
.harm__days { position: relative; align-self: stretch; margin-inline: var(--space-3) var(--space-3); }
.harm__days::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: 50%; border-block-start: 1px solid var(--edge); }
.harm__tail { position: absolute; inset-inline-end: 0; inset-block: calc(50% - var(--space-1)); border-radius: var(--corner-pill); background: var(--hue); opacity: 0.55; }
.harm__tail.is-hollow { background: none; box-shadow: inset 0 0 0 1.5px var(--hue); }
.harm__mark { position: absolute; inset-block-start: 50%; inline-size: var(--space-5); block-size: var(--space-5); transform: translate(-50%, -50%); border-radius: var(--corner-pill); background: var(--hue); }
.harm__mark.is-open { border: 5px solid var(--hue); background: var(--fill-b); }
.harm__mark.is-done { inline-size: var(--space-3); block-size: var(--space-3); background: var(--rest-lit); }
.is-quiet { opacity: 0.35; }
.harm__today { position: absolute; inset-block: 0; inset-inline-end: 0; inline-size: 2px; background: var(--text); }
.harm__measure { margin: var(--space-2) 0 0; font-size: var(--type-0); color: var(--text-3); }
.harm__measure > span { grid-column: 2; display: flex; justify-content: space-between; }
.harm__measure i { font-style: normal; }
.harm__measure b { font-weight: var(--weight-name); color: var(--text); }
.harm figcaption { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin-block-start: var(--space-3); font-size: var(--type-0); color: var(--text-2); }
.harm figcaption span { display: inline-flex; align-items: center; gap: var(--space-2); }
.harm figcaption .harm__mark { position: static; flex: none; inline-size: var(--space-3); block-size: var(--space-3); transform: none; }
.harm figcaption .is-open { border-width: 3px; }
@media (max-width: 480px) { .harm__lane, .harm__measure { grid-template-columns: 5rem minmax(0, 1fr); gap: var(--space-2); } }
</style>
