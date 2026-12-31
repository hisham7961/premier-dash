<script setup>
/*
 * A procedure as it is written, in the order somebody thinks of it: what it is, how it is done, why, and for a new one who answers for it and who
 * may read it. Beside the boxes it stands as it will be read: its steps as the road that grows with each, or, where a version is in force, what
 * the new one would change of it, with what the cases say about the steps they went around.
 */
import { computed, reactive } from 'vue';
import FormAndEffect from '../../layout/FormAndEffect.vue';
import FormFields from '../../legal/FormFields.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import SaysAgainst from './SaysAgainst.vue';
import SheetPart from '../../layout/SheetPart.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import WhatItSays from './WhatItSays.vue';
import { formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { mustBeDone } from '../../../lib/enterprise/written.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useForm } from '../../../composables/useForm.js';
import { useI18n } from '../../../i18n/index.js';
import { useProcedureForm } from './useProcedureForm.js';

const props = defineProps({
    /** What may be chosen, as the server tells it. */
    offered: { type: Object, required: true },
    /** What the boxes open with. */
    held: { type: Object, required: true },
    /** Another version is written, and not a new procedure. */
    isVersion: Boolean,
    /** The version in force, where there is one, and how it was followed. */
    now: { type: Object, default: null },
    followed: { type: Object, default: null },
    label: { type: String, required: true },
    /** `(body) => Promise` */
    send: { type: Function, required: true },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const { about, name, how, why, kinds } = useProcedureForm();
const parts = computed(() => [
    { key: 'what', title: word('whatItIs'), fields: [...(props.isVersion ? [] : [{ key: 'kind', type: 'choice', cards: true, label: word('kind'), required: true, options: kinds() }]), ...name()] },
    { key: 'how', title: word('howItsDone'), fields: how(props.offered) },
    { key: 'why', title: word('whyNow'), fields: why() },
    ...(props.isVersion ? [] : [{ key: 'who', title: word('whoReads'), fields: about(props.offered) }]),
]);
const form = useForm(reactive({
    fields: computed(() => parts.value.flatMap(({ fields }) => fields)),
    held: { says_in: props.held.legal_document_id ? 'paper' : 'here', ...props.held },
    send: ({ says_in: _, ...body }) => props.send({ needs: [], ...body, steps: (body.steps ?? []).map((step) => ({ ...step, is_must: mustBeDone(step) })) }),
    said: word('draftKept'),
}));
const { values, errors, busy, refusals, changed, open, submit } = form;
open();
defineExpose({ changed });

const paper = computed(() => {
    if (values.value.says_in !== 'paper') return null;
    const chosen = props.offered.papers.find(({ id }) => String(id) === String(values.value.legal_document_id));

    return chosen ? { id: chosen.id, title: chosen.title, link: `/legal/documents/${chosen.id}` } : null;
});
const typed = computed(() => ({
    title: values.value.title, summary: values.value.summary || null, text: values.value.says_in === 'paper' ? null : values.value.text || null, paper: paper.value,
    steps: (values.value.steps ?? []).filter(({ text }) => text?.trim()).map((step) => ({ ...step, activity: step.activity || null })),
}));
const isEmpty = computed(() => typed.value.steps.length === 0 && !typed.value.text && !typed.value.summary && !typed.value.paper);
const toldOf = (step) => {
    const its = props.followed?.is_known && step.activity ? props.followed.steps.filter(({ activity }) => activity === step.activity) : [];

    return inOneLine(its.map((one) => `${sentenceOf(one.title, locale.value)}: ${formatNumber(one.count, { locale: locale.value })}`), locale.value) || null;
};
const readers = computed(() => {
    const chosen = props.offered.rights.filter(({ value }) => (values.value.needs ?? []).includes(value)).map(({ title }) => title[locale.value] ?? title.en);

    return word('readBy', { who: inOneLine(chosen, locale.value) || word('needsNothingMore') });
});

async function done() {
    const sent = await submit();
    if (sent !== null) emit('done', sent.answer);
}
</script>

<template>
  <FormAndEffect :label="label" :effect-label="word(now ? 'whatChanges' : 'willRead')" @send="done">
    <SheetPart v-for="part in parts" :key="part.key" beside :level="2" :title="part.title"><FormFields v-model="values" :fields="part.fields" :errors="errors" /></SheetPart>
    <SheetPart v-if="refusals.length > 0" class="hand"><RefusalNote :reasons="refusals" /></SheetPart>
    <template #summary><bdi class="line">{{ values.title || word('noTitleYet') }}</bdi></template>
    <template #effect>
      <SaysAgainst v-if="now" :version="typed" :now="now" :told-of="toldOf" tight />
      <template v-else>
        <p class="name" :class="{ 'name--none': !values.title }"><bdi>{{ values.title || word('noTitleYet') }}</bdi></p>
        <template v-if="!isVersion"><p v-if="values.kind" class="quiet">{{ word(`procedureKinds.${values.kind}`) }}</p><p class="quiet">{{ readers }}</p></template>
        <template v-if="isEmpty">
          <div class="shape" aria-hidden="true"><template v-for="n in 3" :key="n"><Stretch look="empty" :round="8" /><Stretch look="rest" :round="6" :style="{ inlineSize: `${[86, 64, 74][n - 1]}%` }" /></template></div>
          <p class="quiet">{{ word('stepsWillStand') }}</p>
        </template>
        <WhatItSays v-else class="says" :version="typed" small />
      </template>
      <p class="quiet">{{ word('writeSays') }}</p>
    </template>
    <template #acts><RefusalNote class="desk" :reasons="refusals" /><UiButton type="submit" variant="primary" :loading="busy">{{ word('keepDraft') }}</UiButton></template>
  </FormAndEffect>
</template>

<style scoped>
.name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.line { display: -webkit-box; overflow: hidden; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
.name--none { color: var(--text-3); }
.quiet { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.name + .quiet, .name + .quiet + .quiet { margin-block-start: var(--space-1); }
.says { margin-block-start: var(--space-4); }
/* The road as it will be, before its first step is written. */
.shape { display: grid; grid-template-columns: 32px minmax(0, 1fr); grid-auto-rows: 52px; gap: var(--space-1) var(--space-4); align-items: center; margin-block-start: var(--space-4); }
.shape svg:nth-child(odd) { block-size: 100%; }
.shape svg:nth-child(even) { block-size: 12px; }
/* What is still wanted stands over the button at a desk, and in a hand at the foot of the form, for the button lies over it there. */
.hand { display: none; }
@media (max-width: 899px) { .hand { display: block; } .desk { display: none; } }
</style>
