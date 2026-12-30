<script setup>
/*
 * The first window of a market file: whether it supports selling the product there, on what that answer rests, and what it lacks.
 *
 * What limits bringing it in stands right under the answer and before the state of its registration: a registered product that may not be
 * brought in is not one that may be sold. Beside it is what only a person can decide, then what runs out along its days, and what is sold
 * and held of it. Nor does a registration say that everything else the market asks for is there.
 */
import { computed } from 'vue';
import FileBeside from './FileBeside.vue';
import LeadArea from '../../layout/LeadArea.vue';
import ListNotes from '../ListNotes.vue';
import MarketAskRows from './MarketAskRows.vue';
import MarketAsks from './MarketAsks.vue';
import Tile from '../../layout/Tile.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { endingSoon, paperName } from '../../../lib/legalProducts.js';
import { soldHere, tradeFacts } from '../../../lib/productTrade.js';
import { FEW, missingOf, theAsks } from './marketAsks.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** From `useFileActs()`. */
    acts: { type: Object, required: true },
    /** The form being fetched, by name. */
    opening: { type: String, default: null },
});
const { t, tn, locale } = useI18n();

const status = computed(() => props.file.status);
const reason = computed(() => inLocale(status.value, 'reason', locale.value));
/** What is still open or not known is the reason of the answer. Where nothing is, or nothing is in force, its registration is; a ban says so itself. */
const because = computed(() => ({
    not_yet: () => tn('legal.products.file.selling.not_yet', props.file.requirements.outstanding),
    unknown: () => t('legal.products.file.selling.unknown'),
    no: () => (status.value.permits_marketing ? null : reason.value),
    yes: () => reason.value,
})[props.file.supports_selling]());

/** What stands against the answer, whatever the registration says. */
const against = computed(() => {
    const sold = soldHere(props.file, { t, locale: locale.value });

    return [
        ...props.file.restrictions.filter((row) => row.in_force).map((row) => ({
            key: row.id, hue: row.kind === 'prohibited' ? 'coral' : 'amber', name: t(`legal.products.file.limitKind.${row.kind}`), says: inLocale(row, 'summary', locale.value),
        })),
        ...(sold ? [{ key: 'sold', hue: 'coral', name: sold.title, says: sold.why }] : []),
    ];
});
const facts = computed(() => [
    { key: 'state', label: t('legal.products.file.standing'), text: t(`legal.products.state.${status.value.status}`), isWord: true },
    status.value.expires_on && { key: 'until', label: t('legal.products.file.until'), text: formatDate(status.value.expires_on, locale.value), isWord: true },
].filter(Boolean));
const notes = computed(() => {
    const { research } = props.file;

    return [
        because.value === reason.value ? null : reason.value,
        ...status.value.caveats.map((row) => inLocale(row, 'text', locale.value)),
        [`${t(`legal.products.file.researchState.${research.state}`)}.`, inLocale(research, 'note', locale.value)].filter(Boolean).join(' '),
        ...props.file.requirements.ambiguous.map((row) => t('legal.products.file.contested', { rules: row.rule_key })),
    ].filter(Boolean);
});

const asks = computed(() => theAsks(props.file, { t, locale: locale.value }));
const persons = computed(() => asks.value.filter(({ part }) => part === 'person'));
/** Where much is missing it has a piece of its own under the answer, two beside each other. */
const missing = computed(() => (missingOf(asks.value).length > FEW ? missingOf(asks.value) : []));

const RENEWED = ['document', 'party', 'site_certificate', 'safety_document'];
const soon = computed(() => new Map(RENEWED.flatMap((what) => [...endingSoon(props.file, what).values()].map((row) => [`${what}-${row.id}`, row]))));
const numberOf = (row) => ({ document: props.file.documents, site_certificate: props.file.site_certification.certificates })[row.what]?.find(({ id }) => id === row.id)?.number ?? null;
const ends = computed(() => [...props.file.expiry].sort((a, b) => a.days - b.days).map((row) => ({
    key: `${row.what}-${row.id}`, name: paperName(row, t), under: numberOf(row), days: row.days, on: row.on, ending: props.acts.mayAssign ? soon.value.get(`${row.what}-${row.id}`) ?? null : null,
})));
const pieces = computed(() => [
    { piece: 'persons', rows: persons.value }, { piece: 'ends', rows: ends.value }, { piece: 'goods', rows: tradeFacts(props.file, { t, locale: locale.value }) },
].filter(({ rows }) => rows.length > 0));
</script>

<template>
  <LeadArea class="answer" form="step" stacked :label="t('legal.products.file.may')" :statement="t(`legal.products.file.answer.${file.supports_selling}`)" :finding="because" :facts="facts">
    <template v-if="against.length > 0" #change>
      <ul class="against">
        <li v-for="row in against" :key="row.key" :class="`block--${row.hue}`"><b>{{ row.name }}</b> <span>{{ isolateFigures(row.says) }}</span></li>
      </ul>
    </template>
    <MarketAsks :file="file" :acts="acts" :opening="opening" />
    <template v-if="notes.length > 0" #foot><ListNotes :notes="notes" /></template>

    <template v-if="pieces.length > 0" #beside="{ grips }"><FileBeside v-bind="pieces[0]" :acts="acts" :opening="opening" :grips="grips" /></template>
    <template v-if="pieces.length > 1" #others><FileBeside v-for="one in pieces.slice(1)" :key="one.piece" v-bind="one" :acts="acts" :opening="opening" /></template>
  </LeadArea>
  <Tile v-if="missing.length > 0" :title="t('legal.products.file.lacking')" :wide="12"><MarketAskRows :rows="missing" :acts="acts" :opening="opening" paired /></Tile>
</template>

<style scoped>
/* The answer is one word or two, and the page is opened for it. */
.answer :deep(.area__figure--words) { font-size: var(--type-6); line-height: var(--leading-tight); }
.against { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.against li { padding: var(--space-2) var(--space-4); border-radius: var(--corner-inner); background: var(--fill-b); color: var(--on); font-size: var(--type-1); line-height: var(--leading-body); }
.against b { font-weight: var(--weight-name); }
</style>
