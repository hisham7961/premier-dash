<script setup>
/*
 * The exchange rates an authority of this place publishes: each list as it was printed, the text it
 * was read from, and who decided on it.
 *
 * Nothing is worked out from a list before somebody approved it. One that was wrong is taken back with
 * a reason and stays readable, because figures were worked out from it. The rates of the books are
 * another thing and are not listed here.
 */
import { computed, reactive, ref } from 'vue';
import ActForm from '../ActForm.vue';
import NothingYet from '../NothingYet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import { legalPlaces as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { pagerOf } from '../../../lib/compliance.js';
import { said } from '../../../lib/legalDuty.js';
import { decidedOn, ratesBody, ratesFields, ratesHeld, RATE_LIST_TONES } from '../../../lib/publishedRates.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    placeId: { type: [String, Number], required: true },
    mayKeep: { type: Boolean, default: false },
    mayDecide: { type: Boolean, default: false },
});

/** A list of a whole year is long, and its first lines say what it is. */
const FIRST = 5;

const { t, tn, locale } = useI18n();
const choices = useChoices();
const asked = reactive({ page: 1, per_page: 20 });
const found = useCompanyResource((signal) => api.rates(props.placeId, { ...asked }, signal), () => JSON.stringify([props.placeId, asked]));
const lists = computed(() => found.data.value?.data ?? []);
const meta = computed(() => found.data.value?.meta ?? null);

const opened = ref([]);
const nameOf = (list) => [asWritten(inLocale(list.text, 'name', locale.value)), asWritten(list.text.version)].filter(Boolean).join(' ');
const linesOf = (list) => (opened.value.includes(list.id) ? list.rates : list.rates.slice(0, FIRST));
const rows = computed(() => lists.value.map((list) => ({
    key: list.id,
    name: nameOf(list),
    to: { name: 'legal.source', params: { source: list.text.source_id } },
    about: [
        list.source_locator && t('legal.place.rates.at', { where: asWritten(list.source_locator) }),
        ...decidedOn(list, { t, locale: locale.value }),
    ],
    state: said(list.state, locale.value),
    tone: RATE_LIST_TONES[list.state.code] ?? 'neutral',
    acts: {
        proposed: [...(props.mayKeep ? ['correct'] : []), ...(props.mayDecide ? ['refuse', 'approve'] : [])],
        approved: props.mayDecide ? ['withdraw'] : [],
    }[list.state.code] ?? [],
    list,
})));

/* ── Recording one, and deciding on it ─────────────────────────────────────────────────── */

const doing = ref(null);
const form = computed(() => {
    const { act, list } = doing.value ?? {};
    const words = { t, locale: locale.value };
    const text = choices.acceptedText({
        label: t('legal.place.rates.text'), hint: t('legal.place.rates.textHint'), required: true, wide: true,
        options: list ? [{ value: list.text.source_version_id, label: nameOf(list) }] : [],
    });
    const why = [{ key: 'reason', type: 'long', label: t('legal.place.rates.why'), required: true }];
    const decide = (body) => api.decideRates(props.placeId, list.id, act, body);

    return act && {
        record: () => ({
            title: t('legal.place.rates.record'), action: t('legal.place.rates.record'), said: t('legal.place.rates.recorded'), size: 'lg',
            body: t('legal.place.rates.recordBody'), fields: ratesFields(text, words), send: (body) => api.recordRates(props.placeId, ratesBody(body)),
        }),
        correct: () => ({
            title: t('legal.source.correctOf', { name: nameOf(list) }), action: t('app.save'), size: 'lg',
            fields: ratesFields(text, words), held: ratesHeld(list), send: (body) => api.correctRates(props.placeId, list.id, ratesBody(body, list)),
        }),
        approve: () => ({
            title: t('legal.place.rates.approveOf', { name: nameOf(list) }), action: t('legal.place.rates.approve'), body: t('legal.place.rates.approveBody'),
            fields: [{ key: 'note', type: 'long', label: t('legal.place.rates.note') }], send: decide,
        }),
        refuse: () => ({ title: t('legal.place.rates.refuseOf', { name: nameOf(list) }), action: t('legal.place.rates.refuse'), fields: why, send: decide }),
        withdraw: () => ({
            title: t('legal.place.rates.withdrawOf', { name: nameOf(list) }), action: t('legal.place.rates.withdraw'), danger: true,
            body: t('legal.place.rates.withdrawBody'), fields: why, send: decide,
        }),
    }[act]();
});
</script>

<template>
  <!-- With nothing to read and nobody to write it, there is nothing here to know. -->
  <SheetPart :level="2" beside v-if="lists.length > 0 || mayKeep || found.error.value" :title="t('legal.place.rates.title')" :note="t('legal.place.rates.subtitle')">
    <template v-if="mayKeep" #acts><UiButton size="sm" @click="doing = { act: 'record' }">{{ t('legal.place.rates.record') }}</UiButton></template>
    <ResourceState :resource="found" :rows="2">
      <RowList bare v-if="rows.length > 0" :rows="rows">
        <template #within="{ row }">
          <ul class="rates"><li v-for="rate in linesOf(row.list)" :key="rate.id ?? rate.said.en">{{ isolateFigures(said(rate.said, locale)) }}</li></ul>
          <button v-if="row.list.rates.length > FIRST && !opened.includes(row.key)" type="button" class="more" @click="opened = [...opened, row.key]">
            {{ tn('legal.place.rates.more', row.list.rates.length - FIRST) }}
          </button>
        </template>
        <template #acts="{ row }">
          <UiButton
            v-for="act in row.acts"
            :key="act"
            size="sm"
            :variant="act === 'approve' ? 'primary' : 'ghost'"
            :aria-label="act === 'correct' ? t('legal.source.correctOf', { name: row.name }) : t(`legal.place.rates.${act}Of`, { name: row.name })"
            @click="doing = { act, list: row.list }"
          >{{ act === 'correct' ? t('legal.source.correct') : t(`legal.place.rates.${act}`) }}</UiButton>
        </template>
      </RowList>
      <NothingYet v-else :text="t('legal.place.rates.none')" />
      <TablePager v-if="meta && meta.pages > 1" :meta="pagerOf(meta)" @page="asked.page = $event" @per-page="Object.assign(asked, { page: 1, per_page: $event })" />
    </ResourceState>
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="found.load()" />
  </SheetPart>
</template>

<style scoped>
.rates { margin: var(--space-1) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.more { min-height: 32px; padding: 0; border: 0; background: none; color: var(--brand-ink); font: inherit; font-size: var(--type-1); font-weight: 500; cursor: pointer; }
.more:hover { text-decoration: underline; }
</style>
