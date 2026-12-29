<script setup>
/*
 * Where a template or a draft stands, what is still missing, and what it belongs to.
 *
 * Approved words are words somebody may take outside, and never a contract. The page says which of
 * the two there is.
 */
import { computed } from 'vue';
import RecordLead from '../RecordLead.vue';
import Stations from '../../marks/Stations.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { named } from '../../../lib/legalWords.js';
import { openPlaces, toneOf } from '../../../lib/contractTexts.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ text: { type: Object, required: true } });

const { t, locale } = useI18n();

const says = (key, values) => t(`legal.contractText.says.${key}`, values);
const moment = (value) => formatDateTime(value, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });
const isDraft = computed(() => props.text.kind === 'draft');

const why = computed(() => {
    const { state, approval, version_in_use: inUse, ended_by: by, ended_at: at } = props.text;

    return {
        awaiting_approval: () => says('asked', { who: named(approval.requested_by), when: moment(approval.requested_at) }),
        refused: () => says('refused', { who: named(approval.decided_by), when: moment(approval.decided_at) }),
        approved: () => (isDraft.value ? says('outside') : says('usable', { n: number(inUse) })),
        put_aside: () => says('aside', { who: named(by), when: moment(at) }),
        signed: () => says('signed'),
    }[state]?.() ?? null;
});

/** What a person wrote about it: with the request, with the refusal, or when they put it aside. */
const wrote = computed(() => ({
    awaiting_approval: props.text.approval?.request_note,
    refused: props.text.approval?.decision_note,
    put_aside: props.text.ended_because,
}[props.text.state] ?? null));

/** How far it is: its words, whoever approves them, and what a draft and a template are for. One that was put aside has left the way. */
const way = computed(() => {
    const stands = { in_work: ['now', 'ahead', 'ahead'], refused: ['done', 'late', 'ahead'], awaiting_approval: ['done', 'now', 'ahead'], approved: ['done', 'done', isDraft.value ? 'now' : 'done'], signed: ['done', 'done', 'done'] }[props.text.state];

    return stands && ['wayWritten', 'wayApproved', isDraft.value ? 'waySigned' : 'wayUsed'].map((key, at) => ({ key, name: t(`legal.folder.${key}`), state: stands[at] }));
});

const open = computed(() => openPlaces(props.text, locale.value));
const notes = computed(() => {
    const { version, version_in_use: inUse, in_the_way: lacks, erased_at: erased } = props.text;

    return [
        saidIn(props.text.withheld_because, locale.value),
        erased && says('erased', { when: moment(erased) }),
        // Open places are said by name instead.
        ...(props.text.state === 'approved' ? [] : lacks.filter(({ key }) => key !== 'open_places').map((one) => inLocale(one, 'text', locale.value))),
        isDraft.value && open.value !== null && says('open', { places: open.value }),
        inUse !== null && inUse !== version && says('stillUsed', { n: number(inUse) }),
    ].filter(Boolean);
});
</script>

<template>
  <RecordLead :label="t('legal.contractText.stands')" :statement="inLocale(text.state_label, 'name', locale)" :why="why" :notes="notes" :standing-title="t('legal.folder.nextStep')" stands-in="lime">
    <template v-if="wrote" #answer><blockquote class="wrote"><bdi>{{ wrote }}</bdi></blockquote></template>
    <template v-if="way" #default><Stations :items="way" :label="t('legal.contractText.stands')" /></template>
    <template v-if="$slots.step" #standing><slot name="step" /></template>
  </RecordLead>
</template>

<style scoped>
.wrote { margin: var(--space-2) 0 0; max-width: 44rem; font-size: var(--type-2); line-height: var(--leading-read); overflow-wrap: anywhere; }
</style>
