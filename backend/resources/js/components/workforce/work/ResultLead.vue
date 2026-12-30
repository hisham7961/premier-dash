<script setup>
/*
 * How a result opens: who made it, the figure that leads with what it was before and one drawing of its rows, and the lines no figure tells;
 * beside it whether it counts, with the checks it held as dots and the way to its review; under that what is not known, each reason once.
 */
import { computed } from 'vue';
import Bars from '../../charts/Bars.vue';
import DotCount from '../../layout/DotCount.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Pair from '../../marks/Pair.vue';
import Posts from '../../marks/Posts.vue';
import ResultValue from './ResultValue.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StateMark from '../shared/StateMark.vue';
import Tile from '../../layout/Tile.vue';
import Untold from '../../ui/Untold.vue';
import WayTo from '../shared/WayTo.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    result: { type: Object, required: true },
    /** The first known figure with what it `was`, or null. */
    leading: { type: Object, default: null },
    lines: { type: Array, required: true },
    /** `drawnOf`, or null where no table can stand on one scale. */
    drawn: { type: Object, default: null },
    untold: { type: Array, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.result.${key}`, values);
const say = (line) => isolateFigures(inLocale(line, 'text', locale.value));
const why = computed(() => (typeof props.result.why === 'string' ? props.result.why : inLocale(props.result.why, 'text', locale.value)));
/** The look is due, and this reader may be the one who takes it. */
const isYours = computed(() => props.result.state === 'in_review' && Boolean(props.result.to_review) && useAuthStore().can('workforce.review'));
const look = computed(() => (isYours.value ? onSignal(true) : { hue: props.result.is_final ? 'teal' : 'graphite' }));
const checks = computed(() => props.result.checks ?? []);
const held = computed(() => checks.value.filter(({ passed }) => passed === true).length);
const n = (value) => formatNumber(value, { locale: locale.value });

const MOST = 6;
const name = (called) => (called !== null && typeof called === 'object' ? saidIn(called, locale.value) ?? called.title : String(called ?? ''));
const day = (value) => formatDate(value, locale.value);
const items = computed(() => (props.drawn?.rows ?? []).slice(0, props.drawn?.isTime ? undefined : MOST).map(({ key, called, at }) => ({ key, name: props.drawn.isTime ? day(called) : name(called), short: props.drawn.isTime ? day(called).replace(/[\s,]*\d{4}$/u, '') : undefined, value: at?.value ?? null, isUnsure: at?.estimated === true })));
const drawing = computed(() => (props.drawn === null ? null : inOneLine([saidIn(props.drawn.table.title, locale.value), saidIn(props.drawn.column.label, locale.value)], locale.value)));
const part = computed(() => (props.drawn && !props.drawn.isTime && props.drawn.rows.length > MOST ? word('largest', { n: n(MOST), of: n(props.drawn.rows.length) }) : null));
</script>

<template>
  <Gripping form="step" stacked :rows="[224, 200]">
    <template #lead="{ grips }">
      <Tile rank="lead" :wide="12" :title="word('answer')" :grips="grips">
        <div class="opens">
          <div class="opens__who"><WhoLine :who="result.who" :size="44" /><SinceWhen :on="result.at" /></div>
          <div v-if="leading" class="opens__figure">
            <p class="opens__label">{{ isolateFigures(saidIn(leading.label, locale)) }}</p>
            <p class="opens__value big"><ResultValue :value="leading" /></p>
            <p v-if="leading.as_of" class="opens__label">{{ isolateFigures(`${word('asOf')} ${formatDate(leading.as_of, locale)}`) }}</p>
            <div v-if="leading.was" class="opens__was"><Pair :now="leading.value" :before="leading.was.value" :hue="leading.hue" :open="leading.estimated" /><p>{{ word('before') }} <ResultValue :value="leading.was" /></p></div>
          </div>
          <div v-if="lines.length > 0" class="opens__lines"><p v-for="(line, at) in lines" :key="at" :class="{ 'opens__first': at === 0 && !leading }">{{ say(line) }}</p></div>
          <div v-if="drawn" class="opens__drawing">
            <p class="opens__label"><strong>{{ isolateFigures(drawing) }}</strong>{{ ' ' }}<span v-if="part">{{ isolateFigures(part) }}</span><span v-if="drawn.isUnsure">{{ word('estimated') }}</span></p>
            <Posts v-if="drawn.isTime" :items="items" :hue="drawn.hue" :label="drawing" :currency="drawn.currency" :kind="drawn.unit" :now="-1" :height="196" :feet="false" ends />
            <Bars v-else bare :items="items" :hue="drawn.hue" :label="drawing" :currency="drawn.currency" :kind="drawn.unit" />
          </div>
        </div>
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile v-bind="look" :title="word('counts')" :grips="grips">
        <div class="counts">
          <p class="counts__state"><StateMark of="result" :state="result.state" /></p>
          <p v-if="why">{{ isolateFigures(why) }}</p>
          <p v-if="!result.is_final">{{ word('draft') }}</p>
          <p v-if="result.is_of_a_former_aim">{{ word('former') }}</p>
          <div v-if="checks.length > 0" class="counts__checks"><DotCount :count="held" :of="checks.length" hue="chalk" large /><p>{{ isolateFigures(word('held', { n: n(held), of: n(checks.length) })) }}</p></div>
          <div class="counts__ways">
            <WayTo v-if="result.to_review" class="counts__act" :to="result.to_review">{{ word('review') }}</WayTo>
            <OpenableLink :to="result.to_order">{{ word('toWork') }}</OpenableLink>
            <OpenableLink :to="`/workforce/lessons?result=${result.id}&of=${result.order_id}`">{{ t('workforce.academy.lessons.fromResult') }}</OpenableLink>
          </div>
        </div>
      </Tile>
    </template>
    <Tile v-if="untold.length > 0" :title="word('unknown')"><Untold :groups="untold" /></Tile>
    <slot v-else name="under" />
  </Gripping>
</template>

<style scoped>
.opens { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); flex: 1 1 auto; align-content: space-between; }
.opens p, .counts p { margin: 0; overflow-wrap: anywhere; }
.opens__who { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.opens__label { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.opens__label strong { font-weight: var(--weight-name); color: var(--text); }
.opens__value { font-size: var(--type-6); font-weight: var(--weight-lead); }
.opens__value :deep(.value__how) { font-size: var(--type-1); font-weight: var(--weight-text); }
.opens__was { display: grid; gap: var(--space-2); max-inline-size: 420px; margin-block-start: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.opens__was :deep(.value__how) { display: inline; }
.opens__lines { display: grid; gap: var(--space-2); max-width: 64ch; font-size: var(--type-2); line-height: var(--leading-read); }
.opens__first { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
.opens__drawing { display: grid; gap: var(--space-3); min-width: 0; }
.counts { display: grid; gap: var(--space-3); align-content: start; flex: 1 1 auto; font-size: var(--type-1); line-height: var(--leading-body); }
.counts__state :deep(.chip) { padding: 0; min-height: 0; border: 0; color: inherit; background: none; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.counts__checks { display: grid; gap: var(--space-2); }
.counts__ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); margin-block-start: auto; }
.counts__ways a:not(.counts__act) { display: inline-flex; align-items: center; min-height: 40px; color: inherit; font-weight: var(--weight-name); }
.counts__ways .counts__act { color: var(--on-bone); background: var(--bone); }
@media (max-width: 640px) { .opens__value { font-size: var(--type-5); } .opens__first { font-size: var(--type-4); } }
</style>
