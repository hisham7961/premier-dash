<script setup>
/*
 * Saying what one figure is called in this version of the taxonomy, how exactly it is stated there,
 * and which number of the entity's identifies it. Where the taxonomy breaks the concept down, also
 * which part of it the figure is.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import ConceptPicker from './ConceptPicker.vue';
import FormFields from '../FormFields.vue';
import ListNotes from '../ListNotes.vue';
import ResourceState from '../../ResourceState.vue';
import { taxonomies as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useResource } from '../../../composables/useResource.js';
import { nameOf, twoStepChoice } from '../../../lib/formDefinition.js';
import { openWith, sendable, stillNeeded } from '../../../lib/formFields.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The taxonomy, and `namesOf()` what can be named in it. */
    one: { type: Object, required: true },
    names: { type: Object, required: true },
    /** `{ mapping }`: the one to change, or null for a figure with no name yet. Null while closed. */
    asked: { type: Object, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const { busy, refusals, run, forget } = useAct();

const figure = ref({});
const rest = ref({});
const parts = ref({});
const concept = ref(null);

const WHAT = computed(() => twoStepChoice([...props.names.figures, ...props.names.facts, ...props.names.answers], {
    key: 'figure', group: t('legal.filing.taxonomies.from'), label: t('legal.filing.taxonomies.figure'),
}));
const named = computed(() => props.asked?.mapping?.figure ?? sendable(WHAT.value, figure.value).figure ?? '');
/** What it is called already, for one that is being given another name. */
const already = computed(() => (props.asked?.mapping ? '' : props.one.mappings.filter((mapping) => mapping.figure === named.value)
    .map((mapping) => [mapping.concept_name, ...mapping.members.map((member) => member.member_name)].join(' '))
    .join(locale.value === 'ar' ? '، ' : ', ')));

const identifiers = computed(() => [
    ...['registration_number', 'tax_identification_number'].map((value) => ({ value, label: nameOf(props.names, `entity.${value}`) })),
    ...props.names.facts.filter(({ value }) => value.startsWith('registration.')).map(({ value, label }) => ({ value: value.slice('registration.'.length), label })),
]);
const HOW = computed(() => [
    { key: 'decimals', type: 'text', label: t('legal.filing.taxonomies.decimals'), hint: t('legal.filing.taxonomies.decimalsHint'), required: true, when: () => concept.value !== null && concept.value.unit !== 'none' },
    { key: 'opposite', type: 'yes_no', label: t('legal.filing.taxonomies.opposite'), when: () => concept.value?.unit === 'currency' },
    { key: 'entity_identifier', type: 'choice', label: t('legal.filing.taxonomies.identifier'), required: true, options: identifiers.value },
    { key: 'entity_scheme', type: 'text', label: t('legal.filing.taxonomies.scheme'), hint: t('legal.filing.taxonomies.schemeHint'), required: true, wide: true },
]);

/* ── The part of a breakdown it is ─────────────────────────────────────────────────────── */

const keyOf = ({ namespace, name }) => `${namespace}#${name}`;
const breakdown = useResource((signal) => api.breakdown(props.one.id, concept.value, signal));
const axes = computed(() => (concept.value === null ? [] : breakdown.data.value?.data ?? []));
/** What leaving it open means, where it may be left open. */
const placeholderOf = (axis) => (axis.default !== null ? t('legal.filing.taxonomies.wholeOf', { member: axis.default.name }) : axis.needed ? undefined : t('legal.filing.taxonomies.noPart'));
const PARTS = computed(() => axes.value.filter(({ typed }) => !typed).map((axis) => ({
    key: keyOf(axis),
    type: 'choice',
    label: axis.name,
    required: axis.needed,
    placeholder: placeholderOf(axis),
    options: axis.members.map((member) => ({ value: keyOf(member), label: member.name })),
})));
/** An axis that takes a typed value is one no document made here can carry. */
const cannot = computed(() => axes.value.filter(({ typed }) => typed).map(({ name }) => t('legal.filing.taxonomies.typedAxis', { axis: name })));

/** `ofMapping`: the members it was given before, for the concept it was given then. */
async function openParts(ofMapping = []) {
    parts.value = {};
    breakdown.clear();
    if (concept.value === null || !await breakdown.load()) return;
    parts.value = openWith(PARTS.value, Object.fromEntries(ofMapping.map((one) => [`${one.axis_namespace}#${one.axis_name}`, `${one.member_namespace}#${one.member_name}`])));
}
function choose(one) {
    concept.value = one;
    openParts();
}
const members = () => axes.value.flatMap((axis) => {
    const member = axis.members.find((one) => keyOf(one) === sendable(PARTS.value, parts.value)[keyOf(axis)]);

    return member ? [{ axis_namespace: axis.namespace, axis_name: axis.name, member_namespace: member.namespace, member_name: member.name }] : [];
});
const partsMissing = computed(() => breakdown.state.value !== 'ready' || stillNeeded(PARTS.value, parts.value).length > 0);

/* ── The whole of it ───────────────────────────────────────────────────────────────────── */

watch(() => props.asked, (asked) => {
    if (asked === null) return;
    forget();
    const { mapping } = asked;
    // A taxonomy identifies the entity one way, so what the last name said is offered for the next.
    const last = mapping ?? props.one.mappings.at(-1);
    figure.value = openWith(WHAT.value);
    concept.value = mapping ? { namespace: mapping.concept_namespace, name: mapping.concept_name, unit: mapping.unit, period_type: mapping.period_type } : null;
    openParts(mapping?.members);
    rest.value = openWith(HOW.value, {
        decimals: last?.decimals ?? props.one.mappings.find(({ decimals }) => decimals !== null)?.decimals,
        opposite: mapping ? mapping.sign === -1 : false,
        entity_identifier: last?.entity_identifier, entity_scheme: last?.entity_scheme,
    });
}, { immediate: true });
// A name for an amount cannot hold a word, nor one for a day a whole period.
watch(named, () => { if (props.asked?.mapping === null) choose(null); });

async function send() {
    const done = await run(async () => {
        const { opposite, ...how } = sendable(HOW.value, rest.value);
        await api.map(props.one.id, {
            ...how, figure: named.value, concept_namespace: concept.value.namespace, concept_name: concept.value.name, sign: opposite ? -1 : 1,
            members: members(), replaces: props.asked.mapping?.id,
        });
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
    :disabled="named === '' || concept === null || partsMissing"
    :busy="busy"
    :refusals="refusals"
    @close="emit('close')"
    @done="send"
  >
    <template v-if="asked">
      <FormFields v-if="!asked.mapping" v-model="figure" :fields="WHAT" />
      <ListNotes v-if="already" :notes="[t('legal.filing.taxonomies.already', { names: already })]" />
      <template v-if="named !== ''">
        <ConceptPicker :key="named" :model-value="concept" :taxonomy="one.id" :figure="named" @update:model-value="choose" />
        <ResourceState v-if="concept !== null" :resource="breakdown" :rows="1">
          <fieldset v-if="axes.length > 0" class="parts">
            <legend class="t-label parts__label">{{ t('legal.filing.taxonomies.parts') }}</legend>
            <p class="parts__hint">{{ t('legal.filing.taxonomies.partsHint') }}</p>
            <FormFields v-if="PARTS.length > 0" v-model="parts" :fields="PARTS" />
            <ListNotes :notes="cannot" />
          </fieldset>
        </ResourceState>
        <FormFields v-model="rest" :fields="HOW" />
      </template>
    </template>
  </ActDialog>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-2); min-width: 0; margin: 0; padding: 0; border: 0; }
.parts__label { padding: 0; color: var(--text-muted); }
.parts__hint { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
