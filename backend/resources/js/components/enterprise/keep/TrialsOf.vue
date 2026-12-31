<script setup>
/*
 * How trying a plan went, the newest first: how it did, what was played and found and what follows, and where the time was taken, how long work took
 * to go on against what the version said that was tried. What went over the promise is coral. What a trial is worth stands in its kind: a table proves
 * less than a day on which it happened.
 */
import { computed } from 'vue';
import PapersOf from './PapersOf.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useSpans } from './useSpans.js';

const props = defineProps({ trials: { type: Array, required: true }, /** To know what the version said that was tried. */ versions: { type: Array, required: true } });
defineEmits(['decide']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const { span } = useSpans();
const HUES = { held: 'teal', partly: 'amber', not_held: 'coral' };
const rows = computed(() => props.trials.map((its) => {
    const aim = props.versions.find(({ version }) => version === its.version)?.back_within_minutes ?? null;
    const most = Math.max(its.took_minutes ?? 0, aim ?? 0);
    const share = (minutes) => (minutes / most) * 100;

    return {
        its, key: its.id, hue: HUES[its.outcome] ?? 'sky', name: inOneLine([say(its.kind_title), formatDate(its.on_day, locale.value)], locale.value), outcome: say(its.outcome_title), took: its.took_minutes ? span(its.took_minutes) : null,
        bar: its.took_minutes ? { within: share(aim === null ? its.took_minutes : Math.min(its.took_minutes, aim)), over: aim !== null && its.took_minutes > aim ? share(its.took_minutes - aim) : 0, aim: aim === null ? null : share(aim) } : null, aim: aim === null ? null : word('againstAim', { span: span(aim) }),
        lines: [word('playedLine', { text: its.played }), word('foundLine', { text: its.found }), its.follows ? word('followsLine', { text: its.follows }) : null].filter(Boolean),
        by: word('byOfVersion', { name: its.recorded_by ?? word('somebody'), n: its.version }), decision: its.decision ? word('decisionLine', { name: its.decided_by ?? word('somebody'), text: its.decision }) : null,
    };
}));
</script>

<template>
  <ul class="trials">
    <li v-for="row in rows" :key="row.key" :class="`hue-${row.hue}`">
      <div>
        <p class="trials__outcome"><i aria-hidden="true" />{{ row.outcome }}</p>
        <p class="trials__name">{{ row.name }}</p>
        <p>{{ row.by }}</p>
      </div>
      <div>
        <p v-for="line in row.lines" :key="line" class="trials__line">{{ line }}</p>
        <PapersOf v-if="row.its.papers?.length > 0" :papers="row.its.papers" />
        <p v-if="row.decision" class="trials__decision">{{ row.decision }}</p>
        <UiButton v-if="row.its.may_decide" size="sm" variant="secondary" :aria-label="calledBy(word('decideDo'), `${word('decideDo')}: ${row.name}`)" @click="$emit('decide', row.its)">{{ word('decideDo') }}</UiButton>
      </div>
      <div v-if="row.bar" class="trials__took">
        <p class="trials__figure">{{ row.took }}</p>
        <span class="trials__bar" dir="ltr" aria-hidden="true"><Stretch hue="teal" :round="4" :style="{ inlineSize: `${row.bar.within}%` }" /><Stretch v-if="row.bar.over > 0" hue="coral" :round="4" :style="{ inlineSize: `${row.bar.over}%` }" /><i v-if="row.bar.aim !== null" :style="{ insetInlineStart: `${row.bar.aim}%` }" /></span>
        <p v-if="row.aim">{{ row.aim }}</p>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.trials { margin: 0; padding: 0; list-style: none; }
.trials li { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 6fr) minmax(0, 3fr); gap: var(--space-3) var(--space-5); padding-block: var(--space-4); border-block-start: 1px solid var(--border); }
.trials li:first-child { border-block-start: 0; }
.trials p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.trials .trials__outcome { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--hue-ink); }
.trials__outcome i { flex: none; inline-size: 12px; block-size: 12px; background: var(--hue); border-radius: 50%; }
.trials .trials__name, .trials .trials__line { color: var(--text); }
.trials .trials__decision { margin-block: var(--space-2); padding-inline-start: var(--space-3); color: var(--text); border-inline-start: 2px solid var(--border-strong); }
.trials .trials__line + .btn { margin-block-start: var(--space-2); }
.trials .trials__figure { font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); color: var(--text); }
.trials__bar { position: relative; display: flex; gap: var(--space-1); block-size: 12px; margin-block: var(--space-2); }
.trials__bar :deep(svg) { block-size: 100%; }
.trials__bar i { position: absolute; inset-block: calc(-1 * var(--space-1)); inline-size: 3px; transform: translateX(-50%); background: var(--text); border-radius: var(--corner-mark); }
@media (max-width: 900px) { .trials li { grid-template-columns: minmax(0, 1fr); } }
</style>
