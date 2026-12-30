<script setup>
/*
 * What moved in the same days, on two sides of one line: what speaks for the finding, and what speaks against it or would explain it otherwise.
 * Each is led by how far it moved, with what it was and what it is under its name. What stood still or is not known is named once under both. That
 * together is not because is said with it always.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FigureValue from '../../FigureValue.vue';
import { changeOf, spanOf } from '../../../lib/strategy/guard.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ diagnosis: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);

const clues = computed(() => props.diagnosis.clues.map((one) => {
    const change = one.is_sentence ? null : changeOf(one.change, one.in_points, locale.value);

    return { ...one, id: one.key, called: said(one.name), says: said(one.said), moved: change === null ? null : one.in_points ? word('points', { value: change }) : change };
}));
const sides = computed(() => [
    { key: 'for', name: word('sides.for'), rows: clues.value.filter(({ role }) => role === 'supports') },
    { key: 'against', name: word('sides.against'), rows: clues.value.filter(({ role }) => ['contradicts', 'alternative'].includes(role)) },
]);
const quiet = computed(() => ['still', 'unknown'].map((role) => ({ role, rows: clues.value.filter((one) => one.role === role) })).filter(({ rows }) => rows.length > 0));
const days = computed(() => {
    const one = props.diagnosis.clues.find((clue) => !clue.is_sentence);

    return one ? word('cluesDays', { now: spanOf(one.days, locale.value), before: spanOf(one.days_before, locale.value) }) : null;
});
</script>

<template>
  <CenterRegion :title="word('why')" :subtitle="days ? `${said(diagnosis.note)} ${days}` : said(diagnosis.note)" :is-empty="() => clues.length === 0 && diagnosis.withheld === 0" :empty="word('whyNone')">
    <div v-if="clues.length > 0" class="sides">
      <section v-for="side in sides" :key="side.key" class="side" :class="`side--${side.key}`">
        <h3>{{ side.name }}</h3>
        <p v-if="side.rows.length === 0" class="side__none">{{ word('sides.none') }}</p>
        <ul>
          <li v-for="one in side.rows" :key="one.id">
            <span class="side__name"><strong>{{ one.called }}</strong><small v-if="one.role === 'alternative'">{{ said(one.role_said) }}</small></span>
            <b v-if="one.moved" class="side__moved">{{ isolateFigures(one.moved) }}</b>
            <span v-if="!one.is_sentence" class="side__was"><FigureValue :metric="one.before" :kind="one.kind" /><span>{{ word('became') }}</span><FigureValue :metric="one.now" :kind="one.kind" /></span>
            <span v-if="one.says" class="side__says">{{ isolateFigures(one.says) }}</span>
          </li>
        </ul>
      </section>
    </div>
    <p v-for="{ role, rows } in quiet" :key="role" class="quiet"><strong>{{ said(rows[0].role_said) }}</strong> {{ isolateFigures(inOneLine(rows.map((one) => (one.moved ? `${one.called} (${one.moved})` : one.called)), locale)) }}</p>
    <p v-if="diagnosis.withheld > 0" class="quiet">{{ tn('strategy.guard.incident.whyWithheld', diagnosis.withheld) }}</p>
  </CenterRegion>
</template>

<style scoped>
.sides { display: grid; gap: var(--space-5); }
.side h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.side ul { margin: 0; padding: 0; list-style: none; }
.side li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-4); padding-block: var(--space-3); border-block-start: 1px solid var(--line); }
.side__name strong { display: block; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.side__name small, .side__none, .side__says, .side__was, .quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.side__none { margin: 0; }
.side__moved { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); font-variant-numeric: tabular-nums; }
.side__was { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.side__says { grid-column: 1 / -1; }
.quiet { margin: var(--space-4) 0 0; }
.quiet strong { font-weight: var(--weight-name); color: var(--text-2); }
@media (min-width: 900px) {
    .sides { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0; }
    .side--for { padding-inline-end: var(--space-6); }
    .side--against { padding-inline-start: var(--space-6); border-inline-start: 2px solid var(--teal); }
}
</style>
