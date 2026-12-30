<script setup>
/*
 * One thing the company sells. What it asks for it and what it was paid on average stand beside one
 * another and are never made one figure: the first is said, the second is of the books.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import FigureValue from '../../FigureValue.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OpenedRecord from './OpenedRecord.vue';
import PageSection from '../../PageSection.vue';
import RecordHead from './RecordHead.vue';
import RecordSides from './RecordSides.vue';
import SaidLines from '../SaidLines.vue';
import StandingChip from '../StandingChip.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { daysOf } from '../../../lib/strategy/words.js';
import { figureNotes } from '../../../lib/figureNotes.js';
import { formatDate, formatDateTime, formatFacts, formatList } from '../../../lib/format.js';
import { periodText, priceText } from '../../../lib/strategy/know.js';
import { registerActs, useRegisterForms } from '../../../composables/useRegisterForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
defineEmits(['back']);
const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const forms = useRegisterForms(know);
const offer = useStrategyResource((ask) => ask(`/offers/${props.id}`), { also: () => props.id });
const dialog = useDialog(() => offer.load());
const word = (key, more) => t(`strategy.know.offers.${key}`, more);

const one = computed(() => offer.data.value?.data ?? null);
const words = computed(() => ({ t, locale: locale.value, nameOf: know.nameOf }));
const acts = computed(() => (know.may.value.profile ? registerActs(one.value.state, t) : []));
const act = (key, body) => api.post('/offers/decisions', { what: key, ids: [props.id], ...(body.reason ? { because: body.reason } : {}) });

const facts = computed(() => [
    { key: 'brand', label: word('brand'), value: one.value.brand ? inLocale(one.value.brand, 'name', locale.value) : null, to: one.value.brand ? `/strategy/brands/${one.value.brand.id}` : null },
    ...['family', 'category'].map((key) => ({ key, label: word(key), value: one.value[key] })),
    ...['sku', 'gtin'].map((key) => ({ key, label: word(key), value: one.value[key], mono: true })),
    ...['unit', 'pack'].map((key) => ({ key, label: word(key), value: one.value[key] })),
    { key: 'period', label: word('period'), value: periodText(one.value.period, words.value), sentence: true },
    { key: 'features', label: word('features'), value: one.value.features?.length ? formatList(one.value.features, locale.value) : null, sentence: true },
    { key: 'limits', label: word('limits'), value: one.value.limits?.length ? formatList(one.value.limits, locale.value) : null, sentence: true },
    { key: 'books', label: word('books'), value: word(one.value.is_in_the_books ? 'inBooks' : 'notInBooks'), sentence: true },
    { key: 'public', label: t('strategy.know.fact.public'), value: t(`strategy.know.fact.${one.value.is_public ? 'isPublic' : 'isNotPublic'}`), sentence: true },
    { key: 'by', label: t('strategy.know.fact.statedBy'), value: one.value.stated_by?.name },
    { key: 'decided', label: t('strategy.know.fact.decided'), value: one.value.decided_by ? formatFacts([asWritten(one.value.decided_by.name), formatDateTime(one.value.decided_at, locale.value)], locale.value) : null, sentence: true },
    { key: 'because', label: t('strategy.know.fact.because'), value: one.value.because },
    { key: 'note', label: t('strategy.know.form.note'), value: one.value.note },
]);
const asked = computed(() => one.value.published.filter(({ state }) => ['confirmed', 'proposed'].includes(state)));
const realized = computed(() => (one.value.realized?.books ?? []).map((book) => ({ ...book, notes: figureNotes([{ label: '', metric: book.average }], { t, locale: locale.value, basis: true }).map(({ text }) => text) })));
/** One scale for what is asked and what was paid, in one currency only: two currencies are never held against one another. */
const wideOf = (value) => {
    const all = [...asked.value.map((price) => price.value), ...realized.value.map(({ average }) => ({ price: average?.value, currency: average?.currency }))].filter((some) => some?.price && some.currency);
    if (!value?.price || all.length < 2 || new Set(all.map(({ currency }) => currency)).size > 1) return null;

    return `${Math.max(3, (Number(value.price) / Math.max(...all.map(({ price }) => Number(price)))) * 100)}%`;
};
</script>

<template>
  <OpenedRecord :resource="offer" :back="word('back')" @back="$emit('back')">
    <template v-if="one">
      <RecordSides :evidence="one.evidence" :history="one.history">
        <RecordHead :name="inLocale(one, 'name', locale)" :about="know.nameOf('offer_kinds', one.kind)" :state="one.state" :state-name="know.nameOf('states', one.state)" :why="one.why">
          <template #draw>
            <div class="prices">
              <section>
                <h4>{{ word('asked') }}</h4>
                <p v-if="asked.length === 0" class="none">{{ word('noneAsked') }}</p>
                <div v-for="price in asked" v-else :key="price.id" class="prices__one">
                  <p class="price">{{ priceText(price.value, price.market, words) ?? t('strategy.parts.notKnown') }}</p>
                  <i v-if="wideOf(price.value)" :style="{ inlineSize: wideOf(price.value) }" aria-hidden="true" />
                  <p class="none">{{ formatDate(price.said_on, locale) }}</p>
                  <div class="acts">
                    <StandingChip :standing="price.is_disputed ? 'conflicting' : price.standing" /><StatusChip v-if="price.state === 'proposed'" tone="warning" :label="know.nameOf('fact_states', price.state)" />
                    <router-link :to="`/strategy/knowledge?fact=${price.id}`">{{ word('openPrice') }}</router-link>
                    <UiButton v-if="know.may.value.profile && price.state === 'confirmed'" size="sm" variant="ghost" @click="dialog.ask(forms.price(one, price))">{{ t('strategy.know.form.changePrice') }}</UiButton>
                  </div>
                </div>
              </section>
              <section>
                <h4>{{ word('paid') }}</h4>
                <p v-if="realized.length === 0" class="none">{{ word('notInBooks') }}</p>
                <div v-for="book in realized" v-else :key="book.name" class="prices__one prices__one--paid">
                  <p class="price"><FigureValue :metric="book.average" kind="money" /></p>
                  <i v-if="wideOf({ price: book.average?.value, currency: book.average?.currency })" :style="{ inlineSize: wideOf({ price: book.average.value, currency: book.average.currency }) }" aria-hidden="true" />
                  <p class="none"><bdi>{{ book.name }}</bdi></p>
                  <SaidLines :said="book.notes" />
                </div>
                <p v-if="one.realized" class="none">{{ word('paidDays', { days: daysOf(one.realized.days, locale) }) }}</p>
              </section>
            </div>
            <p class="none">{{ word('pricesNote') }}</p>
          </template>
          <div class="acts">
            <UiButton v-if="know.may.value.profile" class="acts__first" :loading="dialog.opening.value !== null" @click="dialog.ask(forms.changeOffer(one))">{{ t('strategy.know.record.change') }}</UiButton>
            <UiButton v-if="know.may.value.profile && one.state === 'confirmed'" size="sm" @click="dialog.ask(forms.price(one))">{{ t('strategy.know.form.addPrice') }}</UiButton>
            <DecisionBar :acts="acts" :act="act" :about="inLocale(one, 'name', locale)" @done="offer.load()" />
          </div>
        </RecordHead>
        <PageSection :title="word('about')"><FactList :facts="facts" /></PageSection>
      </RecordSides>
    </template>
    <LegalDialog :dialog="dialog" />
  </OpenedRecord>
</template>

<style scoped>
.acts, .chips { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
@media (pointer: coarse) { .acts__first { min-height: 44px; } }
.acts a { font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration-line: underline; }
.prices { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: var(--space-5); inline-size: 100%; }
.prices > section { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.prices h4 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.prices__one { display: grid; justify-items: start; gap: var(--space-1); }
.prices__one > i { block-size: 14px; border-radius: var(--corner-inner); background: linear-gradient(90deg, var(--violet-deep), var(--violet-lit)); }
.prices__one--paid > i { background: linear-gradient(90deg, var(--azure-deep), var(--azure-lit)); }
.price { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-figure); color: var(--text); font-variant-numeric: tabular-nums; }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
