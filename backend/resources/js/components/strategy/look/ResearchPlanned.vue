<script setup>
/*
 * The words that would leave, large and quoted, each with where it is from. What they may cost stands beside the button that sends them, and what
 * was held back beside both. Pressing the button sends these words and no others. Where it cannot begin, what stands in the way leads.
 */
import { computed, nextTick, ref, watch } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import OriginKey from './OriginKey.vue';
import OriginWords from './OriginWords.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';
import { whereOf } from '../../../lib/strategy/look.js';

const props = defineProps({
    asked: { type: Object, required: true },
    plan: { type: Object, required: true },
});

/** With the id of the research that has begun, or of the one that was asked for today already. */
const emit = defineEmits(['begun']);

const { t, locale } = useI18n();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.look.plan.${key}`, values);

/* The words stand below a long form, so they are brought before the reader each time they are asked for. */
const words = ref(null);
watch(() => props.plan, async () => {
    await nextTick();
    words.value?.scrollIntoView?.({ block: 'start' });
}, { immediate: true });

const searches = computed(() => props.plan.searches.map((one, index) => ({
    key: index, name: one.words, origin: one.origin, about: [whereOf(one, locale.value)].filter(Boolean),
})));
const addresses = computed(() => props.plan.addresses.map((address) => ({ key: address, name: address })));
const beyond = computed(() => (props.plan.beyond ?? []).map((address) => ({ key: address, name: address })));
const stopped = computed(() => props.plan.stopped.map((one, index) => ({ key: index, name: one.text, about: [{ text: said(one.why, locale.value), tone: 'danger' }] })));
const problems = computed(() => props.plan.problems.map((one) => said(one, locale.value)));
const limits = computed(() => word('limits', {
    all: formatList(Object.entries(props.plan.limits).map(([unit, most]) => t('strategy.look.run.each', { what: t(`strategy.look.units.${unit}`), n: formatNumber(most, { locale: locale.value }) })), locale.value),
}));

async function begin() {
    let answer = null;
    if (!await run(async () => { answer = await center.post('/research/runs', props.asked); })) return;
    useUiStore().toast(word(answer.meta.is_new ? 'begun' : 'askedToday'), answer.meta.is_new ? 'success' : 'info');
    emit('begun', answer.data.id);
}
</script>

<template>
  <div ref="words" class="planned" role="status">
    <Gripping form="step" :rows="[176, 150]" :wide="8">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word(plan.may_begin ? 'title' : 'titleNot')" :period="plan.may_begin ? word('subtitle') : null" :wide="12" :grips="grips">
          <SaidLines v-if="problems.length > 0" :said="problems" tone="danger" :title="word('problems')" />
          <ol v-if="searches.length > 0" class="sent" :aria-label="word('searches')"><li v-for="one in searches" :key="one.key"><q><OriginWords :words="one.name" :origin="one.origin" /></q><small v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</small></li></ol>
          <OriginKey :searches="plan.searches" />
          <section v-if="addresses.length > 0"><h3>{{ word('addresses') }}</h3><RowList bare :rows="addresses" /></section>
        </Tile>
      </template>
      <template v-if="plan.may_begin || plan.would_help.length > 0" #beside="{ grips }">
        <Tile v-if="plan.may_begin" rank="signal" :title="word('begin')" :wide="12" :grips="grips"><p class="planned__cost">{{ limits }}</p><RefusalNote :reasons="refusals" /><div><UiButton variant="primary" :loading="busy" @click="begin">{{ word('begin') }}</UiButton></div></Tile>
        <Tile v-else :title="word('wouldHelp')" :wide="12" :grips="grips"><SaidLines :said="plan.would_help" /></Tile>
      </template>
      <Tile v-if="stopped.length > 0" :title="word('stopped')" hue="amber" :wide="12"><RowList bare :rows="stopped" /></Tile>
    </Gripping>
    <p v-if="plan.is_exploratory" class="planned__note">{{ t('strategy.look.exploratory') }}</p>
    <SaidLines v-if="plan.may_begin && plan.would_help.length > 0" :said="plan.would_help" :title="word('wouldHelp')" />
    <section v-if="beyond.length > 0"><h3>{{ word('beyond') }}</h3><RowList bare :rows="beyond" /></section>
  </div>
</template>

<style scoped>
.planned { scroll-margin-block-start: 170px; display: grid; gap: var(--space-4); }
.planned h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); }
.planned__note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.planned__cost { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.sent { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-4) var(--space-5); margin: auto 0 0; padding: 0; list-style: none; }
.sent li { display: grid; align-content: start; gap: var(--space-1); }
.sent q { quotes: none; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
.sent small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
