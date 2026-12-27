<script setup>
/*
 * Where several companies meet: a market, a kind of business, a supplier, a competitor. Each is a question somebody
 * has to answer and no result, so beside it stand the ways to go on with it. Whose profile says nothing is always
 * named, because an empty list would read as if they had nothing in common.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { callsBy } from '../../../lib/strategy/group.js';
import { countryName } from '../../../lib/countries.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ groups, findings, not_known }` */
    ground: { type: Object, required: true },
    scope: { type: Object, required: true },
    /** Whether the reader may write about them. */
    writes: { type: Boolean, default: false },
});
const emit = defineEmits(['together']);

const TONES = { chance: 'positive', double: 'warning', spread: 'neutral', dependency: 'warning', conflict: 'danger' };
/** What working together would most likely be about, for each kind that was found. */
const ABOUT = { same_market: 'market', one_is_there: 'market', both_would_open: 'market', same_supply: 'supply' };
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.ground.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
const all = (ids) => formatList(ids.map((id) => asWritten(called.value(id))), locale.value);
const nameOf = (one) => (one.country ? countryName(one.country, locale.value) : inLocale(one, 'name', locale.value));
const findings = computed(() => props.ground.findings.map((one, index) => ({ ...one, id: index, called: nameOf(one), who: all(one.company_ids) })));
const groups = computed(() => ['country', 'activity', 'model'].map((by) => ({
    by, facts: props.ground.groups[by].map((one) => ({ key: one.key, label: by === 'country' ? countryName(one.key, locale.value) : inLocale(one, 'name', locale.value), value: all(one.company_ids), sentence: true })),
})).filter(({ facts }) => facts.length > 0));
const notKnown = computed(() => props.ground.not_known.map((one) => `${asWritten(called.value(one.company_id))}: ${sentenceOf(one.said, locale.value)}`));
</script>

<template>
  <div class="ground">
    <ul v-if="findings.length > 0" class="ground__list">
      <li v-for="one in findings" :key="one.id">
        <div class="ground__head"><StatusChip :tone="TONES[one.reads_as]" :label="word(`reads.${one.reads_as}`)" /><strong v-if="one.called"><bdi>{{ one.called }}</bdi></strong></div>
        <p>{{ sentenceOf(one.said, locale) }}</p>
        <p class="ground__who">{{ isolateFigures(one.who) }}</p>
        <div class="ground__acts">
          <UiButton v-if="writes" size="sm" @click="emit('together', { company_ids: one.company_ids, about: ABOUT[one.kind] })">{{ word('together') }}</UiButton>
          <OpenableLink v-if="['double', 'conflict'].includes(one.reads_as)" class="ground__way" to="/strategy/portfolio/capital">{{ word('toCapital') }}</OpenableLink>
        </div>
      </li>
    </ul>
    <NothingYet v-else :text="word(notKnown.length > 0 ? 'noneAmongKnown' : 'none')" />
    <SaidLines :said="notKnown" :title="word('notKnown')" />
    <FoldedPart v-if="groups.length > 0" :label="word('groups')">
      <section v-for="group in groups" :key="group.by" class="ground__by"><h4>{{ word(`by.${group.by}`) }}</h4><FactList :facts="group.facts" /></section>
    </FoldedPart>
  </div>
</template>

<style scoped>
.ground { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.ground__list { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.ground__list li { display: grid; gap: var(--space-1); padding: var(--space-4) var(--space-4); }
.ground__list li + li { border-block-start: 1px solid var(--border); }
.ground__list p { margin: 0; color: var(--text); }
.ground__list .ground__who { color: var(--text-muted); }
.ground__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-2); }
.ground__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); }
.ground__acts:empty { display: none; }
.ground__way { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); }
.ground__by { margin-block: var(--space-2); }
.ground__by h4 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
