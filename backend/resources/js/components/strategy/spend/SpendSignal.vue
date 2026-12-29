<script setup>
/*
 * What waits for a word about the budget: research that stands still first, with why and what lets it go on, else the first budget that waits
 * for an answer with all it says. Also the form that makes research stand still.
 */
import { computed } from 'vue';
import ActForm from '../../legal/ActForm.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { decimalsOf } from '../../../lib/money.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { pauseFields } from '../../../lib/strategy/spend.js';
import { useAct } from '../../../composables/useAct.js';
import { useBudgetWords } from '../../../composables/useBudgetWords.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** `{ everywhere, company, used_up }` as the server sends it. */
    pauses: { type: Object, required: true },
    /** The budget that waits, or null. */
    waiting: { type: Object, default: null },
    sources: { type: Array, required: true },
    mayManage: { type: Boolean, default: false },
    grips: { type: Object, default: null },
});
/** `act`: something is to be done with the budget that waits. */
const emit = defineEmits(['changed', 'act']);
const isAsking = defineModel('asking', { type: Boolean, default: false });

const { t, locale } = useI18n();
const api = useStrategyApi();
const ui = useUiStore();
const words = useBudgetWords();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.spend.still.${key}`, values);

const since = (one) => (one.since && one.by ? word('since', { date: formatDate(one.since, locale.value), name: asWritten(one.by) }) : '');
const said = (one, key) => ({ key, title: word(key), note: [since(one), one.because && asWritten(one.because), word('internal')].filter(Boolean).join(' ') });
const stops = computed(() => {
    const { everywhere, company, used_up: usedUp } = props.pauses;

    return [
        ...(everywhere ? [said(everywhere, everywhere.what === 'reading' ? 'everywhereReading' : 'everywhere')] : []),
        ...(company ? [{ ...said(company, company.what === 'reading' ? 'companyReading' : 'company'), ends: true }] : []),
        ...usedUp.map((one) => ({
            key: `used-${one.id}`, ends: true, note: one.watchlist ? asWritten(inLocale(one.watchlist, 'name', locale.value)) : null,
            title: word(one.cause === 'asks' ? 'asks' : 'usedUp', { work: asWritten(inLocale(one.work, 'name', locale.value)) }),
        })),
    ];
});
const items = computed(() => {
    const [stop, ...others] = stops.value;
    if (stop) return [{ ...stop, kind: word('stands'), title: isolateFigures(stop.title), note: stop.note && isolateFigures(stop.note), others, ends: stops.value.some(({ ends }) => ends) }];
    const one = props.waiting;
    if (!one) return [];

    return [{
        key: one.id, budget: one, kind: words.say('states.waiting'), title: words.nameOf(one), note: asWritten(one.because),
        figure: one.month_money === null ? null : { metric: { state: 'ok', value: one.month_money, currency: one.currency, decimals: decimalsOf(one.month_money) } },
    }];
});

async function goOn() {
    if (!await run(() => api.put('/research-pause', { what: null }))) return;
    ui.toast(word('goesOn'));
    emit('changed');
}
</script>

<template>
  <NeedsYou :title="word('stands')" :items="items" :nothing="word('nothing')" :grips="grips">
    <template #first="{ item }">
      <ul v-if="item.others?.length > 0" class="more"><li v-for="one in item.others" :key="one.key">{{ isolateFigures(one.title) }}<bdi v-if="one.note"> {{ isolateFigures(one.note) }}</bdi></li></ul>
      <p v-if="item.budget" class="terms">{{ isolateFigures([...words.linesOf(item.budget, sources), ...words.historyOf(item.budget)].join(' · ')) }}</p>
      <RefusalNote :reasons="refusals" />
    </template>
    <template #acts="{ item }">
      <UiButton v-if="mayManage && item.ends" size="sm" variant="primary" :loading="busy" @click="goOn">{{ word('goOn') }}</UiButton>
      <template v-if="item.budget"><UiButton v-for="[what, says, variant] in words.actsOf(item.budget, mayManage)" :key="what" size="sm" :variant="variant" @click="emit('act', what)">{{ words.say(says) }}</UiButton></template>
    </template>
  </NeedsYou>
  <ActForm
    :open="isAsking" :title="word('pauseTitle')" :body="word('pauseBody')" :action="word('pause')" :fields="pauseFields(t)"
    :send="(body) => api.put('/research-pause', body)" :said="word('paused')" @close="isAsking = false" @done="emit('changed')"
  />
</template>

<style scoped>
.more { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.terms { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
