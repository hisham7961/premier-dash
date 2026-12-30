<script setup>
/*
 * Where several companies meet: a market, a kind of business, a supplier, a competitor. Each is a question somebody
 * has to answer and no result, so beside it stand the ways to go on with it. Whose profile says nothing is always
 * named, because an empty list would read as if they had nothing in common.
 */
import { computed } from 'vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten, calledBy, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ groups, findings, not_known }` */
    ground: { type: Object, required: true },
    called: { type: Function, required: true },
    /** Whether the reader may write about them. */
    writes: { type: Boolean, default: false },
});
const emit = defineEmits(['together']);

/** What hangs on one supplier, is done twice or may collide wants to be watched; the others are chances and plain facts. */
const WATCHED = ['double', 'dependency', 'conflict'];
/** What working together would most likely be about, for each kind that was found. */
const ABOUT = { same_market: 'market', one_is_there: 'market', both_would_open: 'market', same_supply: 'supply' };
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.ground.${key}`, values);
const nameOf = (one) => (one.country ? countryName(one.country, locale.value) : inLocale(one, 'name', locale.value));
const findings = computed(() => props.ground.findings.map((one, index) => ({ ...one, id: index, called: nameOf(one), reads: word(`reads.${one.reads_as}`), isWatched: WATCHED.includes(one.reads_as), leads: ['double', 'conflict'].includes(one.reads_as) })));
const notKnown = computed(() => props.ground.not_known.map((one) => `${asWritten(props.called(one.company_id))}: ${sentenceOf(one.said, locale.value)}`));
</script>

<template>
  <div class="ground">
    <ul v-if="findings.length > 0">
      <li v-for="one in findings" :key="one.id">
        <p class="ground__reads" :class="{ 'is-watched': one.isWatched }"><UiIcon :name="one.isWatched ? 'alert' : 'link'" :size="16" />{{ one.reads }}</p>
        <h3 v-if="one.called"><bdi>{{ one.called }}</bdi></h3>
        <p>{{ sentenceOf(one.said, locale) }}</p>
        <p class="ground__who"><span v-for="id in one.company_ids" :key="id"><bdi>{{ called(id) }}</bdi></span></p>
        <div v-if="writes || one.leads" class="ground__acts">
          <UiButton v-if="writes" size="sm" :aria-label="calledBy(word('together'), one.called ? `${word('together')}: ${one.called}` : word('together'))" @click="emit('together', { company_ids: one.company_ids, about: ABOUT[one.kind] })">{{ word('together') }}</UiButton>
          <OpenableLink v-if="one.leads" class="ground__way" to="/strategy/portfolio/capital">{{ word('toCapital') }}</OpenableLink>
        </div>
      </li>
    </ul>
    <NothingYet v-else :text="word(notKnown.length > 0 ? 'noneAmongKnown' : 'none')" />
    <SaidLines :said="notKnown" :title="word('notKnown')" />
  </div>
</template>

<style scoped>
.ground { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.ground ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); gap: var(--space-6) var(--space-6); margin: 0; padding: 0; list-style: none; }
.ground li { display: grid; align-content: start; justify-items: start; gap: var(--space-1); min-width: 0; }
.ground p { margin: 0; }
.ground h3 { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.ground__reads { display: inline-flex; align-items: center; gap: var(--space-2); font-weight: var(--weight-name); color: var(--text-2); }
.ground__reads.is-watched { color: var(--warning-text); }
.ground__who { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); color: var(--text-3); }
.ground__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); margin-block-start: var(--space-2); }
.ground__way { display: inline-flex; align-items: center; min-height: 40px; font-weight: var(--weight-name); color: var(--text); }
</style>
