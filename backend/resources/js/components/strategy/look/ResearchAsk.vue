<script setup>
/*
 * What to look for outside, in the company's public words and the person's own. Sending it asks only for the
 * plan: nothing leaves before the words were read (`ResearchPlanned`).
 */
import { computed, ref } from 'vue';
import PlainForm from '../../legal/PlainForm.vue';
import ResearchPlanned from './ResearchPlanned.vue';
import Tile from '../../layout/Tile.vue';
import { countryOptions } from '../../../lib/countries.js';
import { optionsFrom } from '../../../lib/strategy/look.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const emit = defineEmits(['begun']);
const props = defineProps({
    /** The answer of `research`: kinds, public words, limits. */
    known: { type: Object, required: true },
    /** In view. What was filled in stays while it is closed. */
    open: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.look.ask.${key}`, values);

const LIMITS = ['searches', 'pages', 'sites', 'renders'];
const words = computed(() => props.known.public_words.map((one) => ({
    value: one.key, label: (locale.value === 'ar' ? one.ar ?? one.en : one.en ?? one.ar), group: t(`strategy.look.sections.${one.section}`),
})));
const fields = computed(() => [
    { key: 'kind', type: 'choice', label: word('kind'), required: true, options: optionsFrom(props.known.kinds, locale.value) },
    { key: 'languages', type: 'several', label: word('languages'), hint: word('languagesHint'), options: ['ar', 'en'].map((value) => ({ value, label: t(`strategy.look.languages.${value}`) })) },
    ...(words.value.length > 0 ? [{ key: 'about', type: 'several', label: word('about'), hint: word('aboutHint'), options: words.value, wide: true }] : []),
    { key: 'words', type: 'words', label: word('words'), hint: word('wordsHint'), wide: true },
    { key: 'countries', type: 'several', label: word('countries'), hint: word('countriesHint'), options: countryOptions(locale.value), wide: true },
    { key: 'addresses', type: 'words', label: word('addresses'), hint: word('addressesHint'), wide: true },
    { key: 'own_limits', type: 'yes_no', label: word('ownLimits'), hint: word('ownLimitsHint', { searches: props.known.limits.usual.searches, pages: props.known.limits.usual.pages }), start: 'no' },
    ...LIMITS.map((unit) => ({
        key: unit, type: 'number', label: t(`strategy.look.units.${unit}`), hint: word('atMost', { most: props.known.limits.most[unit] }), start: String(props.known.limits.usual[unit]), when: (values) => values.own_limits === 'yes',
    })),
]);

/** What was asked and the plan that came back for it, which are begun together. */
const planned = ref(null);

async function plan({ own_limits: _own, searches, pages, sites, renders, ...rest }) {
    const limits = Object.fromEntries(Object.entries({ searches, pages, sites, renders }).filter(([, value]) => value !== undefined).map(([unit, value]) => [unit, Number(value)]));
    const asked = { ...rest, ...(Object.keys(limits).length > 0 ? { limits } : {}) };
    planned.value = null;
    const answer = await center.post('/research/plan', asked);
    planned.value = { asked, plan: answer.data };

    return answer;
}
</script>

<template>
  <div v-show="open" class="ask">
    <Tile :title="word('title')" :period="word('subtitle')" :wide="12"><PlainForm :action="word('plan')" :fields="fields" :send="plan" about="ask" /></Tile>
    <ResearchPlanned v-if="planned" :asked="planned.asked" :plan="planned.plan" @begun="(id) => emit('begun', id)" />
  </div>
</template>

<style scoped>
.ask { display: flex; flex-direction: column; gap: var(--space-2); }
</style>
