<script setup>
/* One thing they offer: the course of its price with what is known of it beside it, then which of our offers it stands beside, and at the end every reading. What most readings say of tax, delivery and place is said once over them. */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import FactList from '../../legal/FactList.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import MatchRows from './MatchRows.vue';
import NothingYet from '../../legal/NothingYet.vue';
import PriceLines from './PriceLines.vue';
import RecordState from '../../legal/RecordState.vue';
import RivalPrice from './RivalPrice.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts, formatList } from '../../../lib/format.js';
import { historyOf, labelOf } from '../../../lib/strategy/rivals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useTellApart } from '../../../composables/useTellApart.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ rival: { type: Object, required: true }, id: { type: String, required: true } });
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { fields, named } = useRivalForms();
const at = computed(() => `/rivals/${props.rival.id}/items/${props.id}`);
const item = useStrategyResource((ask) => ask(at.value), { also: () => at.value });
const one = computed(() => item.data.value?.data ?? null);
const dialog = useDialog(() => item.load());
const evidence = ref(null);
const word = (key, values) => t(`strategy.rivals.item.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const mayJudge = computed(() => auth.can('strategy.evaluate_sources') && ['suggested', 'confirmed'].includes(props.rival.state.value));
const listed = (words) => (words?.length ? words.map(asWritten).join(locale.value === 'ar' ? '، ' : ', ') : null);

const facts = computed(() => {
    const { kind_label: kind, brand, category, size, period, identifiers, features, limits, address } = one.value;
    const line = (key, value, more = {}) => ({ key, label: word(key), value, sentence: true, ...more });

    return [
        line('kind', sentenceOf(kind, locale.value)), line('brand', brand, { sentence: false }), line('category', category, { sentence: false }),
        line('size', sentenceOf(size?.said, locale.value) ?? word('noSize')), line('period', period ? labelOf(period, locale.value) : null),
        line('gtin', identifiers?.gtin, { mono: true, sentence: false }), line('features', listed(features) ?? word('noFeatures')), line('limits', listed(limits)),
        line('seen', word('fromTo', { from: day(one.value.first_seen_on), to: day(one.value.last_seen_on) }), { note: one.value.gone_since ? word('gone', { day: day(one.value.gone_since) }) : null }),
        line('address', address, { sentence: false }),
    ];
});
const history = computed(() => historyOf(one.value.history));
const lines = computed(() => [{ key: 'list', name: word('listPrices'), points: history.value.points }]);
const columns = computed(() => ['day', 'kind', 'price', 'terms', 'where'].map((key) => ({ key, label: word(`columns.${key}`), primary: key === 'day' })));
const readings = computed(() => [...one.value.history].reverse().map((price) => ({
    id: price.id, price, isTold: [price.tax, price.shipping].some(({ value }) => value !== 'unknown'), day: day(price.seen_on), kind: sentenceOf(price.kind_label, locale.value),
    terms: [labelOf(price.tax, locale.value), labelOf(price.shipping, locale.value)].join('. '),
    where: [price.place ? countryName(price.place, locale.value) : null, price.seller ? asWritten(price.seller) : null].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ') || word('noPlace'),
})));

const grid = useTellApart(columns, readings, { keep: ['day', 'price'] });

const enterPrice = () => dialog.ask(() => ({ title: word('enterPrice'), about: inLocale(one.value, 'name', locale.value), body: word('enterPriceNote'), size: 'lg', action: word('enterPrice'), fields: fields.price.value, held: { currency: one.value.history.at(-1)?.amount.currency ?? '' }, send: (body) => center.post(`${at.value}/prices`, body) }));
/** Our offers are asked for when somebody wants to lay one beside it. */
const ours = useStrategyResource((ask) => ask('/rival-comparisons'), { ready: () => false });
const matchByHand = () => dialog.ask(async () => {
    const answer = await ours.load();
    if (answer === null) throw ours.error.value;

    return {
        title: word('match'), about: inLocale(one.value, 'name', locale.value), body: word('matchNote'), action: t('app.save'),
        fields: [
            { key: 'offer', type: 'choice', label: word('ourOffer'), required: true, options: answer.meta.offers_to_choose.map((offer) => ({ value: offer.key, label: inLocale(offer, 'name', locale.value) })) },
            { key: 'verdict', type: 'choice', label: word('verdict'), required: true, options: named('verdicts', ['exact', 'substitute', 'refused']) },
            { key: 'because', type: 'long', label: word('because'), required: true, when: ({ verdict }) => verdict === 'refused' },
        ],
        send: (body) => center.put('/rival-matches', { ...body, item: one.value.id }),
    };
});
</script>

<template>
  <RecordState :resource="item" :title="word('missing')" :body="word('missingBody')">
    <template v-if="one">
      <div class="pair">
        <CenterRegion :title="word('prices')" :subtitle="word('pricesNote')">
          <template v-if="mayJudge" #actions><UiButton size="sm" variant="primary" @click="enterPrice">{{ word('enterPrice') }}</UiButton></template>
          <PriceLines v-if="history.currency" :title="word('listPrices')" :lines="lines" :currency="history.currency" :method="history.isConverted ? [t('strategy.rivals.chart.converted')] : []" />
          <NothingYet v-else-if="one.history.length === 0" :text="word('noPrices')" />
        </CenterRegion>
        <CenterRegion :title="inLocale(one, 'name', locale)"><FactList :facts="facts" /></CenterRegion>
      </div>

      <CenterRegion :title="word('matches')" :subtitle="word('matchesNote')">
        <template v-if="mayJudge" #actions><UiButton size="sm" @click="matchByHand">{{ word('match') }}</UiButton></template>
        <MatchRows v-if="one.matches.length > 0" :matches="one.matches" @done="item.load()" />
        <NothingYet v-else :text="word('noMatches')" />
      </CenterRegion>

      <CenterRegion v-if="one.history.length > 0" :title="word('readings')">
        <p v-if="grid.notes.length > 0" class="usual">{{ grid.notes.join(' ') }}</p>
        <DataTable :columns="grid.columns" :rows="readings" :most="8">
          <template #cell-kind="{ row }"><span :class="{ 'sr-only': grid.isQuiet(row, 'kind') }">{{ row.kind }}</span></template>
          <template #cell-terms="{ row }"><span :class="{ 'sr-only': grid.isQuiet(row, 'terms'), untold: !row.isTold }">{{ row.terms }}</span></template>
          <template #cell-where="{ row }"><span :class="{ 'sr-only': grid.isQuiet(row, 'where'), untold: !row.price.place && !row.price.seller }">{{ row.where }}</span></template>
          <template #cell-price="{ row }"><div class="paid"><RivalPrice :price="row.price" plain /><UiButton class="rests" size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: formatFacts([row.kind, row.day], locale) })" @click="evidence = row.price">{{ t('strategy.parts.evidence.open') }}</UiButton></div></template>
        </DataTable>
      </CenterRegion>
      <LegalDialog :dialog="dialog" />
      <EvidenceDialog :path="evidence ? `/rivals/${rival.id}/evidence?of=price&id=${evidence.id}` : null" :what="evidence ? inLocale(one, 'name', locale) : null" @close="evidence = null" />
    </template>
  </RecordState>
</template>

<style scoped>
.pair { display: grid; gap: var(--space-2); }
@media (min-width: 1180px) { .pair { grid-template-columns: minmax(0, 8fr) minmax(0, 4fr); } }
.rests { padding-inline: 0; white-space: nowrap; }
.paid { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-4); }
.untold { color: var(--text-3); }
.usual { margin: 0 0 var(--space-3); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
