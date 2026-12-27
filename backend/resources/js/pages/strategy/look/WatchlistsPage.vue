<script setup>
/* The lists of what is followed, the one the center fills with its suggestions, and what changed lately on any of them. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import ChangeRows from '../../../components/strategy/look/ChangeRows.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RowList from '../../../components/legal/RowList.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { LIST_TONES, optionsFrom } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRouter } from 'vue-router';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useWatchForms } from '../../../composables/useWatchForms.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const router = useRouter();
const word = (key, values) => t(`strategy.look.watch.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const lists = useStrategyResource((ask) => ask('/watchlists'));
const meta = computed(() => lists.data.value?.meta ?? null);
const mayWatch = computed(() => auth.can('strategy.manage_watchlists'));
const { listFields, listBody } = useWatchForms(() => (mayWatch.value ? meta.value : null));
const dialog = useDialog((answer) => router.push(`/strategy/watchlists/${answer.data.id}`));
const add = () => dialog.ask(() => ({ title: word('newList'), size: 'lg', action: word('makeList'), said: word('madeList'), fields: listFields.value, send: (body) => center.post('/watchlists', listBody(body)) }));

/** How what stands on a list stands, in the order the server names the states in. */
const standing = (one) => formatList(meta.value.stands.filter(({ code }) => one.stands[code] > 0).map((state) => t('strategy.look.run.each', { what: said(state, locale.value), n: count(one.stands[state.code]) })), locale.value);
const pages = (one) => (one.pages_a_month === null
    ? word('pagesUsed', { n: count(one.pages_this_month), expected: count(one.pages_expected) })
    : word('pagesOf', { n: count(one.pages_this_month), most: count(one.pages_a_month), expected: count(one.pages_expected) }));
const about = (one) => [said(one.about, locale.value), inLocale(one, 'about_name', locale.value) ?? one.party?.name].filter(Boolean).join(': ');
const row = (one) => ({
    key: one.id, name: inLocale(one, 'name', locale.value), to: `/strategy/watchlists/${one.id}`, state: said(one.state, locale.value), tone: LIST_TONES[one.state.code],
    about: [
        [about(one), tn('strategy.look.watch.items', one.items, { n: count(one.items) }), one.owner ? word('ownedBy', { name: one.owner.name }) : null].filter(Boolean).join('. '),
        standing(one) || null,
        one.items > 0 ? [pages(one), one.changed_at ? word('lastChange', { when: formatDateTime(one.changed_at, locale.value) }) : null].filter(Boolean).join('. ') : null,
        one.paused_because ? word('pausedBecause', { because: one.paused_because }) : null,
    ],
});
const own = computed(() => (lists.data.value?.data ?? []).filter((one) => !one.is_the_centers).map(row));
const suggested = computed(() => (lists.data.value?.data ?? []).filter((one) => one.is_the_centers).map(row));

const changes = useStrategyList((ask, params) => ask('/watch-changes', { per_page: 10, ...params }), ['weight', 'watched', 'days'], { under: 'changes', opens: { days: 365 } });
const any = computed(() => ({ value: '', label: t('strategy.look.any') }));
const weights = computed(() => [any.value, ...optionsFrom(changes.meta.value?.weights, locale.value)]);
const kinds = computed(() => [any.value, ...optionsFrom(meta.value?.kinds, locale.value)]);
const days = computed(() => [7, 30, 90, 365].map((n) => ({ value: n === 30 ? '' : String(n), label: word('days', { n: count(n) }) })));
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.watchlists')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/strategy/coverage">{{ t('strategy.look.pages.coverage') }}</OpenableLink>
      <UiButton v-if="mayWatch" variant="primary" :disabled="meta === null" @click="add">{{ word('newList') }}</UiButton>
    </template>

    <CenterRegion :title="word('lists')" :resource="lists">
      <RowList v-if="own.length > 0" :rows="own" />
      <NothingYet v-else :text="word('noLists')" />
    </CenterRegion>
    <CenterRegion v-if="suggested.length > 0" :title="word('suggested')" :subtitle="word('suggestedSubtitle')"><RowList :rows="suggested" /></CenterRegion>

    <CenterRegion :title="word('changes')" :subtitle="word('changesSubtitle')" :resource="changes.resource">
      <FilterBar class="filters">
        <UiField :label="word('period')" for-id="changes-days"><UiSelect id="changes-days" :options="days" :model-value="changes.filters.value.days" @update:model-value="changes.set({ days: $event })" /></UiField>
        <UiField :label="word('weight')" for-id="changes-weight"><UiSelect id="changes-weight" :options="weights" :model-value="changes.filters.value.weight" @update:model-value="changes.set({ weight: $event })" /></UiField>
        <UiField :label="t('strategy.look.kind')" for-id="changes-kind"><UiSelect id="changes-kind" :options="kinds" :model-value="changes.filters.value.watched" @update:model-value="changes.set({ watched: $event })" /></UiField>
      </FilterBar>
      <ChangeRows v-if="changes.rows.value.length > 0" :changes="changes.rows.value" />
      <NothingHere v-else :list="changes" :none="word(own.length + suggested.length === 0 ? 'nothingFollowed' : 'noChanges')" :opens-with="word('days', { n: count(30) })" />
      <TablePager v-if="changes.meta.value?.last_page > 1" :meta="changes.meta.value" :per-page-options="[changes.meta.value.per_page]" @page="changes.set({ page: $event })" />
    </CenterRegion>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
