<script setup>
/*
 * Where a template or a draft stands, what is still missing, and what it belongs to.
 *
 * Approved words are words somebody may take outside, and never a contract. The page says which of
 * the two there is.
 */
import { computed } from 'vue';
import AnswerLead from '../AnswerLead.vue';
import FactGrid from '../FactGrid.vue';
import Gripping from '../../layout/Gripping.vue';
import Stations from '../../marks/Stations.vue';
import Tile from '../../layout/Tile.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { named, titleOf } from '../../../lib/legalWords.js';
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

const versionOf = (title, n) => t('legal.contractText.versionOf', { title: named(title ?? t('legal.document.nameWithheld')), n: number(n) });
const belongs = computed(() => {
    const { contract, template, signed_paper: signed, paper, legal_entity_id: entity } = props.text;
    const at = (name, params) => ({ name, params, query: { entity } });

    return [
        { key: 'kind', label: t('legal.contractText.begin.type'), value: inLocale(props.text.contract_type_label, 'name', locale.value) },
        { key: 'language', label: t('legal.contractText.begin.language'), value: inLocale(props.text.language_label, 'name', locale.value) },
        contract && { key: 'contract', label: t('legal.contractText.begin.record'), value: titleOf(contract, locale.value), to: contract.to },
        template && { key: 'template', label: t('legal.contractText.begin.from'), value: versionOf(inLocale(template, 'title', locale.value), template.version), to: at('legal.contractText', { text: template.id }) },
        signed && { key: 'signed', label: t('legal.contractText.end.paper'), value: t('legal.contractText.openPaper'), to: signed.to },
        !signed && paper && { key: 'paper', label: t('legal.contractText.itsPaper'), value: t('legal.contractText.version', { n: number(paper.of_version) }), to: paper.to },
    ].filter(Boolean);
});
</script>

<template>
  <Gripping form="step" :rows="[130, 110]">
    <template #lead="{ grips }">
      <AnswerLead :label="t('legal.contractText.stands')" :statement="inLocale(text.state_label, 'name', locale)" :why="why" :notes="notes" :grips="grips">
        <template v-if="wrote" #answer><blockquote class="wrote"><bdi>{{ wrote }}</bdi></blockquote></template>
        <Stations v-if="way" :items="way" :label="t('legal.contractText.stands')" />
      </AnswerLead>
    </template>
    <template #beside="{ grips }">
      <Tile v-if="$slots.step" rank="signal" :title="t('legal.folder.nextStep')" :wide="12" :grips="grips"><slot name="step" /></Tile>
      <Tile v-else hue="graphite" :title="t('legal.folder.nextStep')" :wide="12" :grips="grips"><p class="nothing">{{ t('legal.folder.nothingLeft') }}</p></Tile>
    </template>
    <Tile :title="t('legal.folder.belongs')" :wide="12"><FactGrid :facts="belongs" /></Tile>
  </Gripping>
</template>

<style scoped>
.wrote { margin: var(--space-2) 0 0; max-width: 44rem; font-size: var(--type-2); line-height: var(--leading-read); overflow-wrap: anywhere; }
.nothing { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
</style>
