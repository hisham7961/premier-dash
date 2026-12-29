<script setup>
/*
 * Where a template or a draft stands, what is still missing, and what it belongs to.
 *
 * Approved words are words somebody may take outside, and never a contract. The page says which of
 * the two there is.
 */
import { computed } from 'vue';
import StandingLead from '../StandingLead.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { named, titleOf } from '../../../lib/legalWords.js';
import { openPlaces, toneOf } from '../../../lib/contractTexts.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ text: { type: Object, required: true } });

const { t, locale } = useI18n();
const openable = useOpenable();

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
        { key: 'kind', label: t('legal.contractText.begin.type'), text: inLocale(props.text.contract_type_label, 'name', locale.value) },
        { key: 'language', label: t('legal.contractText.begin.language'), text: inLocale(props.text.language_label, 'name', locale.value) },
        contract && { key: 'contract', label: t('legal.contractText.begin.record'), text: titleOf(contract, locale.value), to: contract.to },
        template && { key: 'template', label: t('legal.contractText.begin.from'), text: versionOf(inLocale(template, 'title', locale.value), template.version), to: at('legal.contractText', { text: template.id }) },
        signed && { key: 'signed', label: t('legal.contractText.end.paper'), text: t('legal.contractText.openPaper'), to: signed.to },
        !signed && paper && { key: 'paper', label: t('legal.contractText.itsPaper'), text: t('legal.contractText.version', { n: number(paper.of_version) }), to: paper.to },
    ].filter(Boolean);
});
</script>

<template>
  <StandingLead :label="t('legal.contractText.stands')" :standing="inLocale(text.state_label, 'name', locale)" :tone="toneOf(text)" :why="why" :notes="notes">
    <template v-if="wrote" #answer><blockquote class="wrote"><bdi>{{ wrote }}</bdi></blockquote></template>
    <dl class="belongs">
      <div v-for="one in belongs" :key="one.key">
        <dt>{{ one.label }}</dt>
        <dd>
          <router-link v-if="one.to && openable(one.to)" :to="one.to"><bdi>{{ isolateFigures(one.text) }}</bdi></router-link>
          <bdi v-else>{{ isolateFigures(one.text) }}</bdi>
        </dd>
      </div>
    </dl>
  </StandingLead>
</template>

<style scoped>
.wrote { margin: var(--space-2) 0 0; padding-inline-start: var(--space-3); max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); border-inline-start: 2px solid var(--border-strong); overflow-wrap: anywhere; }
.belongs { display: grid; margin: 0; line-height: var(--leading-body); }
.belongs > div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-1) var(--space-3); padding-block: var(--space-2); border-block-end: 1px solid var(--border); }
.belongs > div:last-child { border-block-end: 0; }
.belongs dt { color: var(--text-muted); }
.belongs dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.belongs a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
</style>
