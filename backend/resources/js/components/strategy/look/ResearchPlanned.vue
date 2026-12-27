<script setup>
/*
 * The words that would leave, each with where it is from, and what was held back. Pressing the button sends
 * these words and no others.
 */
import { computed, nextTick, ref, watch } from 'vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { whereOf } from '../../../lib/strategy/look.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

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
    key: index, name: one.words,
    about: [
        whereOf(one, locale.value),
        one.origin.map((part) => word('from', { text: part.text, from: said(part.from, locale.value) })).join('. '),
    ],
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
  <PageSection framed :title="word(plan.may_begin ? 'title' : 'titleNot')" :subtitle="plan.may_begin ? word('subtitle') : null">
    <div ref="words" class="planned" role="status">
      <SaidLines v-if="problems.length > 0" :said="problems" tone="danger" :title="word('problems')" />
      <p v-if="plan.is_exploratory" class="planned__note">{{ t('strategy.look.exploratory') }}</p>
      <SaidLines v-if="plan.would_help.length > 0" :said="plan.would_help" :title="word('wouldHelp')" />
      <section v-if="stopped.length > 0">
        <h3>{{ word('stopped') }}</h3>
        <RowList bare :rows="stopped" />
      </section>
      <section v-if="searches.length > 0">
        <h3>{{ word('searches') }}</h3>
        <RowList bare :rows="searches" />
      </section>
      <section v-if="addresses.length > 0">
        <h3>{{ word('addresses') }}</h3>
        <RowList bare :rows="addresses" />
      </section>
      <section v-if="beyond.length > 0">
        <h3>{{ word('beyond') }}</h3>
        <RowList bare :rows="beyond" />
      </section>
      <p v-if="plan.may_begin" class="planned__note">{{ limits }}</p>
      <RefusalNote :reasons="refusals" />
      <div v-if="plan.may_begin"><UiButton variant="primary" :loading="busy" @click="begin">{{ word('begin') }}</UiButton></div>
    </div>
  </PageSection>
</template>

<style scoped>
.planned { scroll-margin-block-start: 170px; display: grid; gap: var(--space-4); padding: var(--space-4) var(--space-5) var(--space-5); }
@media (max-width: 640px) { .planned { padding: 0; } }
.planned h3 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.planned__note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
