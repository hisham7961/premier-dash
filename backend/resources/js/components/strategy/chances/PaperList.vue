<script setup>
/*
 * Papers on one scale of days: each is a sheet at the day its newest version was written, with the money it needs at once at the end of its row.
 * From a sheet nobody approved yet a thread runs to today, so what has lain longest is the longest; one that is approved lies still. What an
 * outcome shares with every other paper is said once under them.
 */
import { computed } from 'vue';
import NoteLine from '../../ui/NoteLine.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Stretch from '../../marks/Stretch.vue';
import UiIcon from '../../UiIcon.vue';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, PAPER_HUES, papersInTime, sumOf } from '../../../lib/strategy/chances.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    papers: { type: Array, required: true },
    /** They are all about the opportunity in view, which is not named again. */
    ofOne: { type: Boolean, default: false },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.papers.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const time = computed(() => papersInTime(props.papers, today()));
const usual = computed(() => (props.papers.length > 1 ? theUsual(props.papers.map((one) => (one.gaps?.rows.length > 0 ? null : one.verdict?.value ?? null))) : null));
const shared = computed(() => (usual.value ? props.papers.find((one) => one.verdict?.value === usual.value) : null));
const rows = computed(() => props.papers.map((one, at) => ({
    one, ...time.value.rows[at], hue: PAPER_HUES[one.review?.value] ?? 'graphite', state: one.review ? labelOf(one.review, locale.value) : null, needed: sumOf(one.needed, locale.value),
    outcome: [
        one.verdict && one.verdict.value !== usual.value ? labelOf(one.verdict, locale.value) : null, one.gaps?.rows.length > 0 ? tn('strategy.chances.papers.lacks', one.gaps.rows.length) : null, sentenceOf(one.out_of_date, locale.value),
    ].filter(Boolean),
    about: inOneLine([one.written_on ? word('writtenAs', { n: count(one.version), when: formatDateTime(one.written_on, locale.value) }) : null, one.round > 1 ? word('round', { n: count(one.round) }) : null], locale.value),
})));
</script>

<template>
  <div class="papers">
    <div class="papers__head" aria-hidden="true">
      <span class="papers__scale" dir="ltr"><bdi v-if="time.from">{{ formatDate(time.from, locale) }}</bdi><b>{{ word('today') }}</b></span>
      <span class="papers__money">{{ word('columns.needed') }}</span>
    </div>
    <ol>
      <li v-for="row in rows" :key="row.one.id" class="paper" :class="[`is-${row.one.review?.value}`, `hue-${row.hue}`]">
        <span class="paper__is">
          <OpenableLink class="paper__name" :to="`/strategy/papers/${row.one.id}`"><bdi>{{ row.one.name }}</bdi></OpenableLink>
          <span v-if="!ofOne && row.one.opportunity" class="paper__on"><bdi>{{ inLocale(row.one.opportunity, 'title', locale) }}</bdi></span>
          <span v-if="row.state" class="paper__state">{{ row.state }}</span>
          <span v-for="line in row.outcome" :key="line" class="paper__differs">{{ isolateFigures(line) }}</span>
          <span v-if="row.about" class="paper__when">{{ isolateFigures(row.about) }}</span>
        </span>
        <span class="paper__track" dir="ltr" aria-hidden="true">
          <template v-if="row.at !== null">
            <Stretch v-if="row.lies" class="paper__thread" look="open" :hue="row.hue" :round="4" :style="{ insetInlineStart: `${row.at}%`, inlineSize: `${100 - row.at}%` }" />
            <i class="paper__sheet" :style="{ insetInlineStart: `${row.at}%` }"><UiIcon v-if="row.one.review?.value === 'approved'" name="check" :size="14" /></i>
            <small v-if="row.lies && row.days > 0" :class="{ 'is-before': row.at > 70 }" :style="row.at > 70 ? { insetInlineEnd: `${100 - row.at}%` } : null"><bdi>{{ tn('strategy.chances.papers.lies', row.days, { n: count(row.days) }) }}</bdi></small>
          </template>
        </span>
        <span class="paper__sum"><span class="sr-only">{{ word('columns.needed') }}: </span><span v-if="row.needed" class="num">{{ isolateFigures(row.needed) }}</span><small v-else>{{ word('notWorkedOut') }}</small></span>
      </li>
    </ol>
    <NoteLine v-if="shared" :notes="[word('allOf', { what: labelOf(shared.verdict, locale) })]" />
  </div>
</template>

<style scoped>
.papers { container: papers / inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.papers ol { display: grid; margin: 0; padding: 0; list-style: none; }
.papers__head, .paper { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 6fr) minmax(6.5rem, auto); align-items: center; gap: var(--space-2) var(--space-6); }
.papers__head { font-size: var(--type-1); color: var(--text-3); }
.papers__scale { grid-column: 2; display: flex; justify-content: space-between; gap: var(--space-3); padding-inline-end: 1px; }
.papers__scale b { margin-inline-start: auto; font-weight: var(--weight-name); color: var(--text); }
.papers__money { text-align: end; }
.paper { padding-block: var(--space-4); border-block-start: 1px solid var(--edge); }
.paper__is { display: grid; justify-items: start; min-inline-size: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.paper__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; }
.paper__state { font-weight: var(--weight-name); color: var(--text); }
.is-approved .paper__state { font-weight: var(--weight-text); color: var(--text-2); }
.paper__differs { color: var(--text); }
.paper__when { color: var(--text-3); }
.paper__track { position: relative; align-self: stretch; min-block-size: 56px; border-inline-end: 2px solid var(--text); }
.paper__track::before { content: ''; position: absolute; inset-block-start: calc(50% - 1px); inset-inline: 0; border-block-start: 2px dotted var(--ring-rest); }
.paper__thread { position: absolute; inset-block-start: calc(50% - 8px); block-size: 16px; }
.paper__track small { position: absolute; inset-block-start: calc(50% + 10px); inset-inline-end: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
/* A sheet with its corner turned down: whole where it holds, an outline where it is a draft. */
.paper__sheet { position: absolute; inset-block-start: calc(50% - 19px); display: grid; place-items: center; inline-size: 30px; block-size: 38px; border-radius: var(--corner-mark); clip-path: polygon(0 0, calc(100% - 10px) 0, 100% 10px, 100% 100%, 0 100%); color: var(--on); background: var(--hue); }
.paper__track small.is-before { inset-block-start: calc(50% - 2em); margin-inline-end: var(--space-2); }
.is-draft .paper__sheet { background: var(--text-3); }
.paper__sum { justify-self: end; font-size: var(--type-4); font-weight: var(--weight-figure); white-space: nowrap; }
.paper__sum small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
@container papers (max-width: 700px) {
  .papers__head, .paper { grid-template-columns: minmax(0, 1fr) auto; column-gap: var(--space-4); }
  .papers__scale { display: none; }
  .papers__money { grid-column: 1 / -1; }
  .paper { align-items: start; }
  .paper__sum { grid-row: 1; grid-column: 2; font-size: var(--type-3); }
  .paper__track { grid-column: 1 / -1; }
}
</style>
