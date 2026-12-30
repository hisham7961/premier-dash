<script setup>
/*
 * All key results on one way, from where each began to what is wanted of it: the bar is how far it has come, and the mark across it is where it
 * should stand today. What is late stands apart from what is on its way, and a result nobody can place is hatched. The figures of each stand
 * in its own line beneath the drawing's page.
 */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import { formatPercent } from '../../../lib/money.js';
import { GOAL_TONES, isLate, wayOf } from '../../../lib/strategy/plans.js';
import { isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of the scorecard. */
    lines: { type: Array, required: true },
    level: { type: Number, default: 3 },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.goals.${key}`, values);
const at = (share) => `${Math.min(1, Math.max(0, share)) * 100}%`;
const rows = computed(() => props.lines.map((line) => {
    const way = wayOf(line);
    const state = sentenceOf(line.state.label, locale.value);
    const come = !isAvailable(line.reached_percent) ? null : Number(line.reached_percent.value) < 0 ? word('fartherOff') : formatPercent(line.reached_percent.value, { locale: locale.value, decimals: 0 });

    return { key: `${line.objective_key}/${line.key}`, name: line.name, state, tone: GOAL_TONES[line.state.value], look: line.state.value, come, now: way?.now ?? null, due: way?.due ?? null, isLate: isLate(line) };
}));
const groups = computed(() => [{ key: 'late', name: word('late'), rows: rows.value.filter((one) => one.isLate) }, { key: 'going', name: word('going'), rows: rows.value.filter((one) => !one.isLate && one.look !== 'not_known') }, { key: 'unknown', name: t('strategy.parts.notKnown'), rows: rows.value.filter((one) => one.look === 'not_known') }].filter((one) => one.rows.length > 0));
</script>

<template>
  <div class="run">
    <section v-for="group in groups" :key="group.key">
      <component :is="`h${level}`">{{ group.name }}</component>
      <ul>
        <li v-for="row in group.rows" :key="row.key">
          <p class="run__name"><bdi>{{ row.name }}</bdi></p>
          <div class="run__way" :class="[`is-${row.look}`, { 'is-none': row.now === null }]" aria-hidden="true">
            <i v-if="row.now !== null" class="run__now" :style="{ inlineSize: `max(6px, ${at(row.now)})` }" /><i v-if="row.due !== null" class="run__due" :style="{ 'inset-inline-start': at(row.due) }" />
          </div>
          <p class="run__come"><strong v-if="row.come" class="num">{{ isolateFigures(row.come) }}</strong><span v-else-if="group.key === 'unknown'" class="sr-only">{{ row.state }}</span><StatusChip v-else :tone="row.tone" :label="row.state" /><span v-if="row.come" class="sr-only">{{ row.state }}</span></p>
        </li>
      </ul>
    </section>
    <div class="run__under"><p class="run__feet"><span>{{ word('baseline') }}</span><span class="run__key"><i aria-hidden="true" />{{ word('expected') }}</span><span>{{ word('target') }}</span></p></div>
  </div>
</template>

<style scoped>
.run { display: grid; gap: var(--space-4); container-type: inline-size; }
.run :is(h2, h3) { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-3); }
.run ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.run li, .run__feet { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-4); }
.run p { margin: 0; }
.run__name { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.run__come strong { font-size: var(--type-4); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.run__way { grid-column: 1 / -1; position: relative; block-size: 24px; border-radius: var(--corner-mark); background: var(--control); }
.run__now { position: absolute; inset-block: 0; inset-inline-start: 0; border-radius: var(--corner-mark); background: var(--teal-hue); }
.is-behind .run__now { background: var(--amber-hue); }
.is-missed .run__now { background: var(--coral-hue); }
.run__way.is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 7px); }
.run__due { position: absolute; inset-block: -5px; inline-size: 3px; margin-inline-start: -1.5px; border-radius: 2px; background: var(--text); }
.run__feet { grid-template-columns: 1fr auto 1fr; font-size: var(--type-1); color: var(--text-3); }
.run__feet > :last-child { text-align: end; }
.run__key { display: flex; align-items: center; gap: var(--space-2); }
.run__key i { inline-size: 3px; block-size: 16px; border-radius: 2px; background: var(--text); }
@container (min-width: 40rem) {
    .run li, .run__under { display: grid; grid-template-columns: minmax(0, 13rem) minmax(0, 1fr) 4.5rem; column-gap: var(--space-4); }
    .run__way { grid-column: auto; }
    .run__come { text-align: end; }
    .run__feet { grid-column: 2; }
}
</style>
