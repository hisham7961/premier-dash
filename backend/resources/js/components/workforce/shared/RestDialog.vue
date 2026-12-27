<script setup>
/*
 * Puts something to rest and says first what that does: what stands still, what goes on, what cannot be
 * called back and what is held in money for it. A warning is read and confirmed one by one. It sends the
 * request to the one address there is for it; what comes back is asked for, and not at rest yet.
 */
import { computed, ref, useId } from 'vue';
import ActDialog from '../../legal/ActDialog.vue';
import ResourceState from '../../ResourceState.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf, namesOf, sentenceOf } from '../../../lib/workforce/gov.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { written } from '../../../lib/workforce/cost.js';

const props = defineProps({
    /** `run`, `employee`, `department`, `schedule`, `budget`, `office` or `everything`. */
    scope: { type: String, required: true },
    /** Its number, where it is one of several. With `choices` somebody chooses it here. */
    target: { type: Number, default: null },
    /** `[{ value, label }]` */
    choices: { type: Array, default: null },
    /** What it is called. */
    name: { type: String, required: true },
    /** `stop` for an office or for everything; anything smaller is paused. */
    kind: { type: String, default: 'pause' },
    /** What changed about it while this is open. */
    note: { type: String, default: null },
});
/** `done` with what the server says of it now. */
const emit = defineEmits(['close', 'done']);

const { t, tn, locale } = useI18n();
const of = props.scope === 'everything' ? 'center' : null;
const api = useWorkforceApi(of);
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`workforce.parts.rest.${key}`, values);
const id = useId();
// Asked about once: what is put to rest is what the title says, also where the page behind goes on.
const called = props.name;
const chosen = ref(props.target);
const why = ref('');
const read = ref([]);
const missing = ref({});
const isNamed = computed(() => props.choices === null || chosen.value !== null);

const foreseen = useWorkforceResource((ask) => ask('/emergency/foreseen', { scope: props.scope, kind: props.kind, ...(chosen.value === null ? {} : { target: chosen.value }) }), { of, ready: () => isNamed.value, also: () => [chosen.value, props.note] });
const told = computed(() => foreseen.data.value?.data ?? null);
const counted = computed(() => ['running', 'waiting', 'employees', ...(props.scope === 'everything' ? ['offices'] : [])].filter((key) => told.value.work[key] > 0)
    .map((key) => tn(`workforce.parts.rest.${key}`, told.value.work[key], { n: formatNumber(told.value.work[key], { locale: locale.value }) })));
const held = computed(() => (Number(told.value?.in_flight?.amount ?? 0) > 0 ? word('inFlight', { amount: written(told.value.in_flight.amount, told.value.in_flight.currency, locale.value) }) : null));

function choose(value) {
    chosen.value = value ? Number(value) : null;
    read.value = [];
    missing.value = {};
}

async function go() {
    const said = why.value.trim();
    missing.value = {
        target: isNamed.value ? null : word('chooseFirst'), why: said === '' ? t('workforce.parts.stop.reasonMissing') : null,
        read: (told.value?.warnings ?? []).every(({ key }) => read.value.includes(key)) ? null : word('confirmMissing'),
    };
    if (Object.values(missing.value).some(Boolean)) return;
    let answer = null;
    const body = { scope: props.scope, kind: props.kind, why: said, confirmed: read.value, ...(chosen.value === null ? {} : { target: chosen.value }) };
    if (await run(async () => { answer = await api.post('/emergency', body); })) emit('done', answer?.data ?? null);
}
</script>

<template>
  <ActDialog
    open danger size="lg" :holds="why !== ''" :title="word(`title.${kind}`, { name: asWritten(called) })" :body="word(`body.${kind}`)" :action="word(kind)"
    :busy="busy" :refusals="refusals" :disabled="told?.may === false" @close="$emit('close')" @done="go"
  >
    <p v-if="note" class="rest__note" role="status">{{ note }}</p>
    <UiField v-if="choices" required :label="word('choose')" :error="missing.target" :for-id="`${id}-what`">
      <UiSelect :id="`${id}-what`" :model-value="chosen" :options="[{ value: '', label: '' }, ...choices]" @update:model-value="choose" />
    </UiField>
    <ResourceState v-if="isNamed" :resource="foreseen" :rows="3">
      <div v-if="told" class="rest">
        <ul v-if="!told.may" class="rest__no"><li v-for="one in told.problems" :key="one.code">{{ sentenceOf(one, locale) }}</li></ul>
        <template v-else>
          <div><h3>{{ word('would') }}</h3><p>{{ isolateFigures(counted.length > 0 ? formatList(counted, locale) : word('nothing')) }}</p></div>
          <fieldset v-if="told.warnings.length > 0" class="rest__warn">
            <legend>{{ word('warnings') }}</legend>
            <label v-for="one in told.warnings" :key="one.key"><input v-model="read" type="checkbox" :value="one.key"><span>{{ nameOf(one, locale) }} <strong>{{ word('confirm') }}</strong></span></label>
            <p v-if="missing.read" class="rest__missing" role="alert">{{ missing.read }}</p>
          </fieldset>
          <div v-if="told.cannot.length > 0"><h3>{{ word('cannot') }}</h3><ul><li v-for="one in namesOf(told.cannot, locale)" :key="one">{{ one }}</li><li v-if="held">{{ isolateFigures(held) }}</li></ul></div>
          <div v-if="told.goes_on.length > 0"><h3>{{ word('goesOn') }}</h3><ul><li v-for="one in namesOf(told.goes_on, locale)" :key="one">{{ one }}</li></ul></div>
        </template>
      </div>
    </ResourceState>
    <UiField required :label="t('workforce.parts.stop.reason')" :hint="t('workforce.parts.stop.reasonHint')" :error="missing.why" :for-id="`${id}-why`">
      <UiTextArea :id="`${id}-why`" v-model="why" @input="missing = { ...missing, why: null }" />
    </UiField>
  </ActDialog>
</template>

<style scoped>
.rest { display: grid; gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.rest__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--warning-text); }
.rest h3 { margin: 0; font-size: var(--type-1); font-weight: 500; }
.rest p, .rest ul { margin: 0; }
.rest ul { padding-inline-start: var(--space-4); }
.rest ul.rest__no { padding: var(--space-3) var(--space-3); list-style: none; color: var(--warning-text); background: var(--warning-tint); border-radius: var(--radius-sm); }
.rest__warn { display: grid; gap: var(--space-2); margin: 0; padding: var(--space-3); border: 1px solid var(--warning-text); border-radius: var(--radius-md); }
.rest__warn legend { padding-inline: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--warning-text); }
.rest__warn label { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-2); align-items: start; cursor: pointer; }
.rest__warn input { width: 18px; height: 18px; margin-block-start: var(--space-1); }
.rest .rest__missing { font-weight: 500; color: var(--danger-text); }
</style>
