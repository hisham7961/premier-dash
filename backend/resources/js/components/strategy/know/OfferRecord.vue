<script setup>
/*
 * One thing the company sells. What it asks for it and what it was paid on average stand beside one
 * another and are never made one figure: the first is said, the second is of the books.
 */
import { computed } from 'vue';
import ChangeHistory from './ChangeHistory.vue';
import DecisionBar from '../DecisionBar.vue';
import EvidenceList from '../EvidenceList.vue';
import FactList from '../../legal/FactList.vue';
import FigureValue from '../../FigureValue.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OpenedRecord from './OpenedRecord.vue';
import PageSection from '../../PageSection.vue';
import RecordHead from './RecordHead.vue';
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
</script>

<template>
  <OpenedRecord :resource="offer" :back="word('back')" @back="$emit('back')">
    <template v-if="one">
      <RecordHead :name="inLocale(one, 'name', locale)" :about="know.nameOf('offer_kinds', one.kind)" :state="one.state" :state-name="know.nameOf('states', one.state)" :why="one.why">
        <div class="acts">
          <UiButton v-if="know.may.value.profile" class="acts__first" :loading="dialog.opening.value !== null" @click="dialog.ask(forms.changeOffer(one))">{{ t('strategy.know.record.change') }}</UiButton>
          <DecisionBar :acts="acts" :act="act" @done="offer.load()" />
        </div>
      </RecordHead>
      <PageSection :title="word('prices')" :subtitle="word('pricesNote')">
        <template v-if="know.may.value.profile && one.state === 'confirmed'" #actions><UiButton size="sm" @click="dialog.ask(forms.price(one))">{{ t('strategy.know.form.addPrice') }}</UiButton></template>
        <div class="prices">
          <section>
            <h3>{{ word('asked') }}</h3>
            <p v-if="asked.length === 0" class="none">{{ word('noneAsked') }}</p>
            <ul v-else>
              <li v-for="price in asked" :key="price.id">
                <p class="price">{{ priceText(price.value, price.market, words) ?? t('strategy.parts.notKnown') }}</p>
                <p class="none">{{ formatDate(price.said_on, locale) }}</p>
                <div class="chips"><StandingChip :standing="price.is_disputed ? 'conflicting' : price.standing" /><StatusChip v-if="price.state === 'proposed'" tone="warning" :label="know.nameOf('fact_states', price.state)" /></div>
                <div class="acts">
                  <router-link :to="`/strategy/knowledge?fact=${price.id}`">{{ word('openPrice') }}</router-link>
                  <UiButton v-if="know.may.value.profile && price.state === 'confirmed'" size="sm" variant="ghost" @click="dialog.ask(forms.price(one, price))">{{ t('strategy.know.form.changePrice') }}</UiButton>
                </div>
              </li>
            </ul>
          </section>
          <section>
            <h3>{{ word('paid') }}</h3>
            <p v-if="realized.length === 0" class="none">{{ word('notInBooks') }}</p>
            <ul v-else>
              <li v-for="book in realized" :key="book.name">
                <p class="price"><FigureValue :metric="book.average" kind="money" /></p>
                <p class="none"><bdi>{{ book.name }}</bdi></p>
                <SaidLines :said="book.notes" />
              </li>
            </ul>
            <p v-if="one.realized" class="none">{{ word('paidDays', { days: daysOf(one.realized.days, locale) }) }}</p>
          </section>
        </div>
      </PageSection>
      <PageSection :title="word('about')"><FactList :facts="facts" /></PageSection>
      <PageSection :title="t('strategy.parts.evidence.open')"><EvidenceList :evidence="one.evidence" /></PageSection>
      <PageSection :title="t('strategy.know.history.title')"><ChangeHistory :changes="one.history" /></PageSection>
    </template>
    <LegalDialog :dialog="dialog" />
  </OpenedRecord>
</template>

<style scoped>
.acts, .chips { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
@media (pointer: coarse) { .acts__first { min-height: 44px; } }
.acts a { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.prices { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); background: var(--surface); border-radius: var(--radius-lg); }
.prices > section { padding: var(--space-4); min-width: 0; }
.prices h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.prices ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.prices li { display: grid; justify-items: start; gap: var(--space-2); }
.price { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); font-weight: 500; color: var(--text); font-variant-numeric: tabular-nums; }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
