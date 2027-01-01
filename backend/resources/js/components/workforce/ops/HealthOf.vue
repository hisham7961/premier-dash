<script setup>
/*
 * How the running stands, of one office or of the whole installation: the way of the work through the server with the place where it stands still, beside it
 * what wants a look, then the open work, the skills and what is left to know. What is done when something goes wrong is folded.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableName from '../../OpenableName.vue';
import RunningWay from './RunningWay.vue';
import SkillsUsed from './SkillsUsed.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inOneLine, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { modelSays, soLong, troubleIn } from '../../../lib/workforce/health.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `GET health`, or `GET /center/running`, which names no company. */
    now: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.health.${key}`, words);
const count = (value) => formatNumber(value, { locale: locale.value });
const trouble = computed(() => troubleIn(props.now, { t, tn }, locale.value));

/** More open work than this is a figure alone. */
const MOST = 120;
const dots = computed(() => (props.now.work.open <= MOST ? props.now.work.open : 0));
const offices = computed(() => (props.now.offices ? inOneLine(Object.entries(props.now.offices).map(([state, many]) => `${count(many)} ${t(`workforce.parts.states.office.${state}`)}`), locale.value) : null));
/** What else is to know of the runs. Those that are nought are named together. */
const lines = computed(() => {
    const { runs, heard, models } = props.now;

    return [
        ['models', modelSays(models, t, tn), models.state === 'open'],
        ...(runs.seconds_most === null ? [] : [['most', soLong(runs.seconds_most, tn)]]),
        ['again', runs.tried_again], ['taken', runs.taken_up_again], ['tokens', runs.tokens], ['pages', runs.pages], ['heard', heard.came], ['heardWaiting', heard.waiting],
    ];
});
/** Where nothing wants a look these say it beside the way, and nowhere else. */
const WELL = ['models', 'most'];
const told = computed(() => lines.value.filter(([key, value]) => value !== 0 && (trouble.value.length > 0 || !WELL.includes(key))));
/** What is told elsewhere on the page only where there is some of it is among these as well. */
const noughts = computed(() => [['failed', props.now.runs.failed], ['overdue', props.now.work.overdue], ['missedShort', props.now.schedules.missed], ['money', props.now.work.waits_for_a_budget], ...lines.value].filter(([, value]) => value === 0));
const rules = computed(() => [{ key: 'what', label: word('what') }, { key: 'done', label: word('does'), prose: true }, { key: 'asks', label: word('asked') }]);
</script>

<template>
  <div class="health">
    <Gripping form="step" :wide="8" :rows="[220, 200]">
      <template #lead="{ grips }"><RunningWay :now="now" :grips="grips" /></template>
      <template #beside="{ grips }">
        <Tile :hue="trouble.length > 0 ? 'coral' : 'teal'" :title="word('alarms')" :grips="grips">
          <template v-if="trouble.length > 0">
            <p class="trouble__count num">{{ count(trouble.length) }}</p>
            <ul class="trouble"><li v-for="one in trouble" :key="one.key"><OpenableName :to="one.to">{{ isolateFigures(one.text) }}</OpenableName></li></ul>
          </template>
          <template v-else>
            <p class="trouble__none">{{ word('good') }}</p>
            <dl class="well"><div v-for="[key, value] in lines.filter(([key]) => WELL.includes(key))" :key="key"><dt>{{ word(key) }}</dt><dd>{{ isolateFigures(value) }}</dd></div></dl>
          </template>
        </Tile>
      </template>
    </Gripping>

    <TileGrid>
      <Tile :title="word('work')" :wide="now.tools.length > 0 ? 5 : 7">
        <div class="open">
          <p><strong class="num">{{ count(now.work.open) }}</strong><span>{{ word('open') }}</span></p>
          <p v-if="now.work.overdue > 0" class="is-late"><strong class="num">{{ count(now.work.overdue) }}</strong><span>{{ word('overdue') }}</span></p>
        </div>
        <p v-if="dots > 0" class="open__dots" :class="{ 'open__dots--large': dots <= 60 }" aria-hidden="true"><i v-for="n in dots" :key="n" :class="{ 'is-late': n <= now.work.overdue }" /></p>
        <dl class="lines">
          <div v-if="offices"><dt>{{ word('offices') }}</dt><dd>{{ isolateFigures(offices) }}</dd></div>
          <div v-if="now.work.oldest"><dt>{{ word('oldest') }}</dt><dd>{{ isolateFigures(formatDateTime(now.work.oldest, locale)) }}</dd></div>
          <div v-if="now.work.waits_for_a_budget > 0"><dt>{{ word('money') }}</dt><dd class="num">{{ count(now.work.waits_for_a_budget) }}</dd></div>
        </dl>
      </Tile>
      <SkillsUsed v-if="now.tools.length > 0" :tools="now.tools" :wide="7" />
      <!-- Where no skill was used that is one more thing said of the runs, and no empty piece beside the work. -->
      <Tile :title="word('runs')" :wide="now.tools.length > 0 ? 12 : 5">
      <dl class="told">
        <div v-for="[key, value, bad] in told" :key="key"><dt>{{ word(key) }}</dt><dd :class="{ bad }"><span v-if="typeof value === 'number'" class="num">{{ count(value) }}</span><template v-else>{{ isolateFigures(value) }}</template></dd></div>
        <div v-if="now.tools.length === 0"><dt>{{ word('tools') }}</dt><dd>{{ word('noTools') }}</dd></div>
      </dl>
      <!-- What there is none of is said in one line and takes no row each. -->
      <p v-if="noughts.length > 0" class="noughts">{{ word('noughts', { names: formatList(noughts.map(([key]) => word(key)), locale) }) }}</p>
      </Tile>
    </TileGrid>

    <FoldedPart :label="word('done')" :says="word('doneSays')">
      <DataTable :columns="rules" :rows="now.what_is_done" row-key="key">
        <template #cell-what="{ row }">{{ saidIn(row.what, locale) }}</template>
        <template #cell-done="{ row }">{{ saidIn(row.done, locale) }}</template>
        <template #cell-asks="{ row }">{{ row.by_itself && row.asks === 'nobody' ? word('byItself') : word(`whom.${row.asks}`) }}</template>
      </DataTable>
    </FoldedPart>
  </div>
</template>

<style scoped>
.health { display: grid; gap: var(--space-3); }
.health > * { min-width: 0; }
.trouble__count { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.trouble__none { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
.well { display: grid; gap: var(--space-3); margin: auto 0 0; padding-block-start: var(--space-4); }
.well dt { font-size: var(--type-1); }
.well dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.trouble { display: grid; gap: var(--space-3); margin: var(--space-3) 0 0; padding: 0; list-style: none; max-width: 48ch; font-size: var(--type-2); line-height: var(--leading-body); }
.trouble li:first-child { font-size: var(--type-3); font-weight: var(--weight-name); }
.open { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); }
.open p, .open__dots { margin: 0; }
.open strong { display: block; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.open span { font-size: var(--type-1); color: var(--text-2); }
.open .is-late strong { color: var(--coral-ink); }
.open__dots { display: flex; flex-wrap: wrap; gap: var(--space-1); margin-block: var(--space-4); }
.open__dots i { inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: var(--sky-hue); }
.open__dots--large { gap: var(--space-2); }
.open__dots--large i { inline-size: 24px; block-size: 24px; }
.open__dots .is-late { background: var(--coral-hue); }
.lines { margin-block-start: auto !important; }
.lines, .told { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lines > div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); padding-block: var(--space-1); }
.lines dt, .told dt { color: var(--text-3); }
.lines dd, .told dd { margin: 0; font-weight: var(--weight-name); color: var(--text); }
.told { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: var(--space-4) var(--space-6); }
.told dd { font-size: var(--type-3); line-height: var(--leading-head); }
.told .bad { color: var(--coral-ink); }
.noughts { margin: auto 0 0; padding-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
