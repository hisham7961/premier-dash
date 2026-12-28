<script setup>
/*
 * One thing that is followed: what it is now beside what it was before, when it was seen and when it was
 * only tried, what it takes, and everything that ever changed at it.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import ChangeRows from '../../../components/strategy/look/ChangeRows.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactList from '../../../components/legal/FactList.vue';
import FirstFew from '../../../components/FirstFew.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import ValueBeside from '../../../components/strategy/look/ValueBeside.vue';
import { countryName } from '../../../lib/countries.js';
import { formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { inLocale } from '../../../lib/bilingual.js';
import { paidOf, STANDS_TONES, webAddress, whereOf } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import TheRest from '../../../components/strategy/TheRest.vue';
import { useTheRest } from '../../../composables/useTheRest.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useWatchedWords } from '../../../composables/useWatchedWords.js';
import { useWatchForms } from '../../../composables/useWatchForms.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const route = useRoute();
const words = useWatchedWords();
const id = computed((before) => route.params.item ?? before);
const item = useStrategyResource((ask) => ask(`/watched/${id.value}`), { also: () => id.value });
const one = computed(() => item.data.value?.data ?? null);
const changes = computed(() => one.value?.history ?? []);
/** The changes come fifty at a time, the latest first. */
const history = useTheRest(() => changes.value, async (page) => (await center.get('/watch-changes', { item_id: id.value, per_page: 50, page })).data);
const mayWatch = computed(() => auth.can('strategy.manage_watchlists'));
const { changeFields, heldByItem } = useWatchForms(() => (mayWatch.value ? item.data.value?.meta ?? null : null));
const dialog = useDialog(() => item.load());

const word = (key, values) => t(`strategy.look.item.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const change = () => dialog.ask(() => ({
    title: word('change'), body: word('changeNote'), size: 'lg', action: t('app.save'), said: word('saved'), fields: changeFields.value, held: heldByItem(one.value), send: (body) => center.put(`/watched/${id.value}`, body),
}));

const acts = computed(() => {
    if (!mayWatch.value) return [];
    const [now, isOn] = [one.value.state.code, one.value.list.state.code === 'watched'];
    const lively = ['watched', 'snoozed'].includes(now);

    return [
        ...(lively && isOn ? [{ key: 'look', label: word('look'), main: true, said: word('looking') }] : []),
        ...(now !== 'watched' ? [{ key: 'watched', label: word(now === 'suggested' ? 'follow' : 'resume'), main: true }] : []),
        ...(now === 'watched' ? [
            { key: 'snoozed', label: word('snooze'), title: word('snooze'), body: word('snoozeNote'), fields: [{ key: 'until', type: 'date', label: word('until'), required: true }] },
            { key: 'paused', label: word('pause'), title: word('pause'), body: word('pauseNote'), reason: true },
        ] : []),
        ...(now !== 'stopped' ? [{ key: 'stopped', label: word('stop'), title: word('stop'), body: word('stopNote'), danger: true }] : []),
    ];
});
const act = (key, { reason, ...body }) => (key === 'look'
    ? center.post(`/watched/${id.value}/look`, {})
    : center.post(`/watched/${id.value}/state`, { ...body, state: key, ...(reason ? { because: reason } : {}) }));

const facts = computed(() => {
    const its = one.value;
    const own = (value) => (value === null ? t('strategy.look.watch.form.isFromTheList') : null);

    return [
        { key: 'way', label: word('way'), value: said(its.way, locale.value), sentence: true },
        { key: 'words', label: word('words'), value: its.words ?? said(its.withheld, locale.value), sentence: its.words == null },
        { key: 'only', label: word('only'), value: its.only },
        { key: 'country', label: word('country'), value: countryName(its.country, locale.value), sentence: true },
        { key: 'seen', label: word('seenAt'), value: words.at(its.seen_at) ?? word('notSeen'), sentence: true },
        { key: 'changed', label: word('changedAt'), value: words.at(its.changed_at) ?? word('neverChanged'), sentence: true },
        { key: 'next', label: word('nextAt'), value: words.next(its) ?? word('noNext'), note: tn('strategy.look.item.every', its.every_hours, { n: count(its.every_hours) }), sentence: true },
        { key: 'priority', label: t('strategy.look.watch.form.priority'), value: said(its.priority, locale.value), note: own(its.own_priority), sentence: true },
        { key: 'threshold', label: t('strategy.look.watch.form.threshold'), value: formatPercent(its.threshold, { locale: locale.value, decimals: Number(its.threshold) % 1 === 0 ? 0 : 2 }), note: own(its.own_threshold), sentence: true },
        { key: 'owner', label: t('strategy.look.watch.form.owner'), value: its.owner?.name },
        { key: 'origin', label: word('origin'), value: said(its.origin, locale.value), sentence: true },
        { key: 'cost', label: word('cost'), value: word('costIs', { pages: count(its.cost.pages), searches: count(its.cost.searches) }), note: [paidOf(its.cost.paid, locale.value) ? word('paid', { sum: paidOf(its.cost.paid, locale.value) }) : null, word('expected', { n: count(its.cost.pages_expected) })].filter(Boolean).join('. '), sentence: true },
        { key: 'find', label: word('find'), value: its.find_id ? word('findOf') : null, to: `/strategy/finds/${its.find_id}` },
    ];
});
const searches = computed(() => (one.value.searches ?? []).map((search) => ({
    key: search.id, name: search.words, about: [[whereOf(search, locale.value), said(search.state, locale.value), words.at(search.asked_at)].filter(Boolean).join('. '), said(search.reason, locale.value)],
})));
</script>

<template>
  <RecordState page :resource="item" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="one.name" :subtitle="said(one.kind, locale)">
      <template v-if="mayWatch && one.state.code !== 'stopped'" #actions><UiButton @click="change">{{ word('change') }}</UiButton></template>
      <section class="stands">
        <StatusChip :tone="STANDS_TONES[one.stands.code]" :label="said(one.stands, locale)" />
        <p>{{ words.seen(one) }}</p>
        <a v-if="webAddress(one.address)" class="way" :href="one.address" target="_blank" rel="noopener noreferrer">{{ word('open') }}</a>
        <OpenableLink v-if="one.link" class="way" :to="one.link">{{ word('openLaw') }}</OpenableLink>
        <OpenableLink class="way" :to="`/strategy/watchlists/${one.list.id}`">{{ word('ofList', { name: inLocale(one.list, 'name', locale) }) }}</OpenableLink>
      </section>
      <p v-if="words.trouble(one)" class="note note--trouble">{{ words.trouble(one) }}</p>
      <p v-if="one.list.state.code !== 'watched' && one.state.code !== 'stopped'" class="note note--trouble">{{ word('listRests') }}</p>
      <SaidLines v-if="one.state.code === 'suggested'" :said="one.because" :title="word('whySuggested')" />
      <DecisionBar :acts="acts" :act="act" @done="item.load()" />

      <CenterRegion framed :title="word('value')" :subtitle="word('valueSubtitle')" :is-empty="() => one.now === null" :empty="word('noValue')">
        <ValueBeside :now="one.now" :before="one.before" :way="one.way.code" :name="one.name" :seen-at="one.seen_at" />
      </CenterRegion>

      <CenterRegion :title="word('history')" :subtitle="word('historySubtitle')" :is-empty="() => one.history.length === 0" :empty="word(one.visits === 0 ? 'noVisit' : 'noHistory')">
        <FirstFew v-slot="{ rows }" :rows="history.rows.value" :most="10"><ChangeRows :changes="rows" :leads="false" /></FirstFew>
        <TheRest :shown="history.rows.value.length" :total="one.changes_in_all ?? 0" :next="history.next" />
      </CenterRegion>

      <CenterRegion v-if="searches.length > 0" :title="word('searches')"><RowList :rows="searches" /></CenterRegion>
      <CenterRegion :title="word('about')"><FactList :facts="facts" /></CenterRegion>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note--trouble { padding: var(--space-2) var(--space-3); color: var(--warning-text); background: var(--warning-tint); border-radius: var(--radius-sm); }
</style>
