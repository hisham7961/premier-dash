<script setup>
/*
 * Saying what one figure is called in this version of the taxonomy, how exactly it is stated there,
 * and which number of the entity's identifies it.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import ConceptPicker from './ConceptPicker.vue';
import FormFields from '../FormFields.vue';
import { taxonomies as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { nameOf } from '../../../lib/formDefinition.js';
import { openWith, sendable } from '../../../lib/formFields.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The taxonomy, and `namesOf()` what can be named in it. */
    one: { type: Object, required: true },
    names: { type: Object, required: true },
    /** `{ mapping }`: the one to change, or null for a figure with no name yet. Null while closed. */
    asked: { type: Object, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t } = useI18n();
const { busy, refusals, run, forget } = useAct();

const figure = ref({});
const rest = ref({});
const concept = ref(null);

const free = computed(() => [...props.names.figures, ...props.names.facts, ...props.names.answers]
    .filter(({ value }) => !props.one.mappings.some((mapping) => mapping.figure === value))
    .map(({ value, label, group }) => ({ value, label: `${group}: ${label}` })));
const WHAT = computed(() => [{ key: 'figure', type: 'choice', label: t('legal.filing.taxonomies.figure'), required: true, wide: true, options: free.value }]);

const named = computed(() => props.asked?.mapping?.figure ?? figure.value.figure ?? '');
const money = computed(() => props.names.figures.some(({ value }) => value === named.value));
const identifiers = computed(() => [
    ...['registration_number', 'tax_identification_number'].map((value) => ({ value, label: nameOf(props.names, `entity.${value}`) })),
    ...props.names.facts.filter(({ value }) => value.startsWith('registration.')).map(({ value, label }) => ({ value: value.slice('registration.'.length), label })),
]);
const HOW = computed(() => [
    { key: 'decimals', type: 'text', label: t('legal.filing.taxonomies.decimals'), hint: t('legal.filing.taxonomies.decimalsHint'), required: true, when: () => concept.value !== null && concept.value.unit !== 'none' },
    { key: 'opposite', type: 'yes_no', label: t('legal.filing.taxonomies.opposite'), when: () => money.value },
    { key: 'entity_identifier', type: 'choice', label: t('legal.filing.taxonomies.identifier'), required: true, options: identifiers.value },
    { key: 'entity_scheme', type: 'text', label: t('legal.filing.taxonomies.scheme'), hint: t('legal.filing.taxonomies.schemeHint'), required: true, wide: true },
]);

watch(() => props.asked, (asked) => {
    if (asked === null) return;
    forget();
    const { mapping } = asked;
    // A taxonomy identifies the entity one way, so what the last name said is offered for the next.
    const last = mapping ?? props.one.mappings.at(-1);
    figure.value = openWith(WHAT.value);
    concept.value = mapping ? { namespace: mapping.concept_namespace, name: mapping.concept_name, unit: mapping.unit, period_type: mapping.period_type } : null;
    rest.value = openWith(HOW.value, {
        decimals: last?.decimals ?? props.one.mappings.find(({ decimals }) => decimals !== null)?.decimals,
        opposite: mapping ? mapping.sign === -1 : false,
        entity_identifier: last?.entity_identifier, entity_scheme: last?.entity_scheme,
    });
}, { immediate: true });
// A name for an amount cannot hold a word, nor the other way round.
watch(money, (now, before) => { if (props.asked !== null && props.asked.mapping === null && now !== before) concept.value = null; });

async function send() {
    const done = await run(async () => {
        const { opposite, ...how } = sendable(HOW.value, rest.value);
        await api.map(props.one.id, { ...how, figure: named.value, concept_namespace: concept.value.namespace, concept_name: concept.value.name, sign: opposite ? -1 : 1 });
    });
    if (done) emit('done');
}
</script>

<template>
  <ActDialog
    :open="asked !== null"
    size="lg"
    :title="t(asked?.mapping ? 'legal.filing.taxonomies.changeName' : 'legal.filing.taxonomies.add')"
    :action="t('app.save')"
    :body="asked?.mapping ? nameOf(names, named) : null"
    :disabled="named === '' || concept === null"
    :busy="busy"
    :refusals="refusals"
    @close="emit('close')"
    @done="send"
  >
    <template v-if="asked">
      <FormFields v-if="!asked.mapping" v-model="figure" :fields="WHAT" />
      <template v-if="named !== ''">
        <ConceptPicker v-model="concept" :taxonomy="one.id" :money="money" />
        <FormFields v-model="rest" :fields="HOW" />
      </template>
    </template>
  </ActDialog>
</template>
