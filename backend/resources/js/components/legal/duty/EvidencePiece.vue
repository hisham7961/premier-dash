<script setup>
/*
 * What one piece of evidence is, with the way to the paper or the entry of the books it names.
 *
 * Its own words lead where somebody typed them. Where they are only the number of what it names, the
 * thing itself is named instead.
 */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import RecordLink from '../audit/RecordLink.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { comma, inOneLine } from '../../../lib/legalDuty.js';
import { titleOf } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    /** A piece as the duty's page answers it. */
    piece: { type: Object, required: true },
    entity: { type: Number, required: true },
});

const { t, locale } = useI18n();
/** The way there, or null where this reader has no such page. The name is then a line of text. */
const opens = useOpenable();

const paper = computed(() => {
    const document = props.piece.document;
    if (!document) return null;

    return document.withheld ? { why: inLocale(document, 'reason', locale.value) } : {
        name: titleOf(document, locale.value) ?? t('legal.duty.evidence.paperNumber', { n: document.id }),
        to: opens({ name: 'legal.document', params: { document: document.id }, query: { entity: props.entity } }),
        // Whoever decides on it is told that nobody signed it, or that it is not the one in use.
        aside: document.state && document.state !== 'active' ? t(`legal.document.state.${document.state}`) : null,
    };
});

const entry = computed(() => {
    const named = props.piece.transaction;
    if (!named) return null;
    if (named.withheld) return { why: t('legal.duty.evidence.entryWithheld') };

    return {
        name: named.number ?? t(`legal.duty.evidence.entryKind.${named.what}`),
        record: { kind: named.what, link: named.standing === 'gone' ? null : { type: named.what, id: named.id }, companyId: named.company_id },
        line: inOneLine([named.party, named.on && formatDate(named.on, locale.value)], locale.value),
        amount: named.amount,
        aside: { gone: t('legal.duty.evidence.entryGone'), set_aside: t('legal.duty.evidence.entrySetAside') }[named.standing] ?? null,
    };
});

/** What the piece is called by, where nobody typed a reference of their own. */
const lead = computed(() => (props.piece.reference_is_a_number ? [entry.value, paper.value].find((one) => one?.name) ?? null : null));
const beneath = computed(() => [paper.value, entry.value].filter((one) => one && one !== lead.value));
</script>

<template>
  <span class="piece">
    <RecordLink v-if="lead?.record" :reference="lead.name" v-bind="lead.record" />
    <router-link v-else-if="lead?.to" :to="lead.to"><bdi>{{ lead.name }}</bdi></router-link>
    <bdi v-else>{{ lead?.name ?? piece.reference }}</bdi>
  </span>
  <span class="piece__line">{{ t(`legal.duty.evidenceKind.${piece.kind}`) }}{{ comma(locale) }}{{ t(`legal.duty.provenance.${piece.provenance}`) }}</span>
  <span v-for="one in beneath" :key="one.name ?? one.why" class="piece__line">
    <template v-if="one.why">{{ one.why }}</template>
    <RecordLink v-else-if="one.record" :reference="one.name" v-bind="one.record" />
    <router-link v-else-if="one.to" :to="one.to"><bdi>{{ one.name }}</bdi></router-link>
    <bdi v-else>{{ one.name }}</bdi>
  </span>
  <span v-if="paper?.aside" class="piece__line piece__warn">{{ paper.aside }}</span>
  <span v-if="entry?.amount" class="piece__line figures">
    <bdi>{{ entry.line }}</bdi>{{ comma(locale) }}<MoneyText :value="entry.amount.amount" :currency="entry.amount.currency" :decimals="entry.amount.decimals" />
  </span>
  <span v-if="entry?.aside" class="piece__line piece__warn">{{ entry.aside }}</span>
  <span v-if="piece.description" class="piece__line"><bdi>{{ piece.description }}</bdi></span>
</template>

<style scoped>
.piece { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.piece__line { display: block; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.piece a, .piece__line a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.piece__warn { font-weight: 500; color: var(--warning-text); }
</style>
