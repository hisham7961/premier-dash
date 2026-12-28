<script setup>
/* Who they are to us and why, how much is known of each side of them, and the pages that are read. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RivalPages from './RivalPages.vue';
import ScoreCard from '../ScoreCard.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/rivals.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ rival: { type: Object, required: true } });
const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { fields } = useRivalForms();
const dialog = useDialog(() => emit('changed'));
const word = (key, values) => t(`strategy.rivals.overview.${key}`, values);
const mayJudge = computed(() => auth.can('strategy.evaluate_sources'));

/** The answers that stand against each other on a term of their prices, one time each. */
const answersOn = (term) => {
    const said = new Set([props.rival, ...(props.rival.terms?.also_said ?? [])].map((one) => one[term]).filter((one) => one && one !== 'unknown'));

    return [...said].map((one) => t(`strategy.rivals.words.${term}.${one}`)).join(locale.value === 'ar' ? '، ' : ', ');
};
const facts = computed(() => {
    const { kind, markets, scope, tax, shipping, terms, address, aliases } = props.rival;
    const termsOf = (one) => `${t(`strategy.rivals.words.tax.${one.tax}`)}. ${t(`strategy.rivals.words.shipping.${one.shipping}`)}`;
    const saidOn = (term, value) => (terms?.disputed?.includes(term) ? word('twoAnswers', { said: answersOn(term) }) : `${t(`strategy.rivals.words.${term}.${value}`)}.`);
    const before = (kind.is_said_by_a_person ? kind.worked_out !== kind.value : true) && kind.out_of_date ? sentenceOf(kind.out_of_date, locale.value) : null;
    const line = (key, value, more = {}) => ({ key, label: word(key), value, sentence: true, ...more });

    return [
        line('kind', labelOf(kind, locale.value), { note: kind.is_said_by_a_person
            ? word('saidBy', { name: asWritten(kind.said_by ?? word('somebody')), day: formatDate(kind.said_at, locale.value) })
            : [word('workedOut'), before].filter(Boolean).join(' ') }),
        line('because', kind.is_said_by_a_person ? asWritten(kind.said_because) : sentencesOf(kind.because, locale.value).join(' ') || null),
        // What somebody said goes first, and what was worked out is still told where it differs.
        line('reckoned', kind.is_said_by_a_person && kind.worked_out && kind.worked_out !== kind.value ? t(`strategy.rivals.words.kinds.${kind.worked_out}`) : null, { note: [before, ...sentencesOf(kind.worked_out_because, locale.value)].filter(Boolean).join(' ') }),
        ...(kind.also_said ?? []).map((other, at) => line('alsoSaid', labelOf(other, locale.value), {
            key: `alsoSaid${at}`, note: [word('saidBy', { name: asWritten(other.by ?? word('somebody')), day: formatDate(other.at, locale.value) }), other.because ? asWritten(other.because) : null].filter(Boolean).join(' '),
        })),
        line('markets', markets?.length ? formatList(markets.map((code) => countryName(code, locale.value)), locale.value) : t('strategy.parts.notKnown')),
        line('scope', scope ? asWritten(scope) : null),
        line('terms', `${saidOn('tax', tax)} ${saidOn('shipping', shipping)}`, { note: word(terms?.disputed?.length ? 'termsDisputed' : 'termsNote') }),
        ...(terms?.also_said ?? []).map((other, at) => line('alsoSaid', [termsOf(other), other.scope ? asWritten(other.scope) : null].filter(Boolean).join(' '), {
            key: `alsoTerms${at}`, note: word('saidBy', { name: asWritten(other.by ?? word('somebody')), day: formatDate(other.at, locale.value) }),
        })),
        line('address', address, { sentence: false }),
        line('aliases', aliases?.length ? aliases.map(asWritten).join(locale.value === 'ar' ? '، ' : ', ') : null),
    ];
});
const score = computed(() => (props.rival.fit ? { ...props.rival.fit, blockers: [] } : null));
const partName = (key) => sentenceOf(props.rival.fit.parts.find((part) => part.key === key)?.label, locale.value) ?? key;

const columns = computed(() => [
    { key: 'label', label: word('side'), primary: true }, { key: 'count', label: word('known'), sentence: true }, { key: 'last', label: word('lastSeen') },
]);
/** Products and prices are counted by their items: a price is no saying beside them. */
const sides = computed(() => props.rival.dimensions.map((one) => {
    const byItem = ['product', 'price'].includes(one.value) && one.count > 0;
    const count = one.count > 0 ? word(byItem ? 'items' : 'seen', { n: formatNumber(one.count, { locale: locale.value }) }) : sentenceOf(one.why_none, locale.value);

    return { id: one.value, label: labelOf(one, locale.value), count, last: one.last_seen_on ? formatDate(one.last_seen_on, locale.value) : null, to: byItem ? { product: 'items', price: 'prices' }[one.value] : one.count > 0 ? `evidence&dimension=${one.value}` : null };
}));

const sayKind = () => dialog.ask(() => ({
    title: word('changeKind'), body: word('changeKindNote'), fields: fields.kind.value, held: props.rival.kind.is_said_by_a_person ? { kind: props.rival.kind.value, because: props.rival.kind.said_because } : {},
    send: (body) => center.patch(`/rivals/${props.rival.id}`, { kind: body.kind ?? null, ...(body.kind ? { because: body.because } : {}) }),
}));
/** What two answers stand on is left open: whoever saves says which one holds. */
const sayTerms = () => dialog.ask(() => {
    const { terms, tax, shipping, scope } = props.rival;
    const isOpen = (key) => (terms?.disputed ?? []).includes(key);

    return {
        title: word('changeTerms'), body: word('changeTermsNote'),
        fields: fields.terms.value.map((field) => (isOpen(field.key) ? { ...field, hint: [word('twoToSettle', { said: answersOn(field.key) }), field.hint].filter(Boolean).join(' ') } : field)),
        held: Object.fromEntries(Object.entries({ tax, shipping, scope }).filter(([key]) => !isOpen(key))),
        send: (body) => center.patch(`/rivals/${props.rival.id}`, body),
    };
});
</script>

<template>
  <CenterRegion :title="word('who')">
    <template v-if="mayJudge" #actions>
      <UiButton size="sm" @click="sayKind">{{ word('changeKind') }}</UiButton>
      <UiButton size="sm" @click="sayTerms">{{ word('changeTerms') }}</UiButton>
    </template>
    <FactList :facts="facts" />
  </CenterRegion>

  <ScoreCard v-if="score" :title="word('fit')" :score="score" :name-of="partName" :confidence="rival.confidence"><p v-if="rival.fit.out_of_date" class="note" role="status">{{ sentenceOf(rival.fit.out_of_date, locale) }}</p><p class="note">{{ word('fitNote') }}</p></ScoreCard>
  <NothingYet v-else :text="word('noFit')" />

  <CenterRegion :title="word('sides')" :subtitle="word('sidesNote')" framed>
    <DataTable :columns="columns" :rows="sides" :row-to="(row) => (row.to ? `/strategy/competitors/${rival.id}?tab=${row.to}` : null)" />
  </CenterRegion>

  <RivalPages :rival="rival" @changed="emit('changed')" />
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
