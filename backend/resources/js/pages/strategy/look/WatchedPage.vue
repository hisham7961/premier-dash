<script setup>
/*
 * One thing that is followed. Where it can be measured, every step it took leads, up to our last visit; otherwise what it is now beside what it
 * was. When we looked, when we look next and what may be done stand beside it, on the signal where something is wrong. Then what it takes,
 * everything that ever changed at it, and how it is followed.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import ChangeRows from '../../../components/strategy/look/ChangeRows.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactGrid from '../../../components/legal/FactGrid.vue';
import FirstFew from '../../../components/FirstFew.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TheRest from '../../../components/strategy/TheRest.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import SeenLanes from '../../../components/strategy/look/SeenLanes.vue';
import UseScales from '../../../components/strategy/look/UseScales.vue';
import ValueBeside from '../../../components/strategy/look/ValueBeside.vue';
import ValueCourse from '../../../components/marks/ValueCourse.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { moveOf, paidOf, readValue, webAddress, whereOf } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRoute } from 'vue-router';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useTheRest } from '../../../composables/useTheRest.js';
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

/** The steps of what moved last, as far back as we have them, where it is an amount: from what stood before the first change to now. */
const course = computed(() => {
    const measured = changes.value.filter(({ percent }) => percent !== null);
    const [last] = measured;
    if (!last || !one.value.seen_at) return null;
    const some = measured.filter((change) => change.kind.code === last.kind.code && change.about === last.about && change.currency === last.currency).toReversed();
    const written = (value) => readValue({ value, currency: last.currency, decimals: last.decimals, unit: last.unit }, locale.value);
    const start = Date.parse(some[0].seen_before_at ?? some[0].observed_at) - (some[0].seen_before_at ? 0 : 86400000);
    const until = Math.max(Date.parse(one.value.seen_at), Date.parse(last.observed_at));

    return {
        about: last.about, move: moveOf(last, locale.value, { leads: false }), until, drawn: `${last.kind.code}|${last.about}`,
        steps: [{ at: start, value: Number(some[0].before), says: written(some[0].before) }, ...some.map((change) => ({ at: Date.parse(change.observed_at), value: Number(change.now), says: written(change.now) }))],
        days: [formatDate(new Date(start).toISOString(), locale.value), word('lastSeen', { day: formatDate(new Date(until).toISOString(), locale.value) }), word('untilNow')],
    };
});
/** What is wrong with it, or what is asked for it: then this stands on the signal. */
const isWrong = computed(() => ['cannot', 'held', 'stale', 'suggested'].includes(one.value.stands.code) || (one.value.list.state.code !== 'watched' && one.value.state.code !== 'stopped'));
const says = computed(() => [
    one.value.stands.code === 'suggested' ? null : words.seen(one.value), words.trouble(one.value),
    one.value.list.state.code !== 'watched' && one.value.state.code !== 'stopped' ? word('listRests') : null, words.next(one.value),
].filter(Boolean).map((line) => (/[.]$/.test(line) ? line : `${line}.`)).join(' '));
const use = computed(() => {
    const { cost } = one.value;
    const paid = paidOf(cost.paid, locale.value);
    const isSearch = one.value.way.code === 'search';

    return [{ key: 'used', name: word(isSearch ? 'searchedSoFar' : 'readSoFar'), used: isSearch ? cost.searches : cost.pages, expected: null, most: null, says: [isSearch || cost.searches > 0 ? word('costIs', { pages: count(cost.pages), searches: count(cost.searches) }) : null, paid ? word('paid', { sum: paid }) : null, cost.pages_expected > 0 ? word('expected', { n: count(cost.pages_expected) }) : null].filter(Boolean).join('. ') }];
});

const facts = computed(() => {
    const its = one.value;
    const own = (value) => (value === null ? t('strategy.look.watch.form.isFromTheList') : null);

    return [
        { key: 'way', label: word('way'), value: said(its.way, locale.value), sentence: true },
        { key: 'words', label: word('words'), value: its.words ?? said(its.withheld, locale.value), sentence: its.words == null },
        { key: 'only', label: word('only'), value: its.only },
        { key: 'country', label: word('country'), value: countryName(its.country, locale.value), sentence: true },
        { key: 'changed', label: word('changedAt'), value: words.at(its.changed_at) ?? word('neverChanged'), sentence: true },
        { key: 'next', label: word('nextAt'), value: its.next_at ? words.next(its) : word('noNext'), note: tn('strategy.look.item.every', its.every_hours, { n: count(its.every_hours) }), sentence: true },
        { key: 'priority', label: t('strategy.look.watch.form.priority'), value: said(its.priority, locale.value), note: own(its.own_priority), sentence: true },
        { key: 'threshold', label: t('strategy.look.watch.form.threshold'), value: formatPercent(its.threshold, { locale: locale.value, decimals: Number(its.threshold) % 1 === 0 ? 0 : 2 }), note: own(its.own_threshold), sentence: true },
        { key: 'owner', label: t('strategy.look.watch.form.owner'), value: its.owner?.name },
        { key: 'origin', label: word('origin'), value: said(its.origin, locale.value), sentence: true },
        { key: 'find', label: word('find'), value: its.find_id ? word('findOf') : null, to: `/strategy/finds/${its.find_id}` },
    ];
});
/** The same words are searched again and again: they stand once, with every day they were asked on. */
const searches = computed(() => {
    const some = new Map();
    for (const search of one.value.searches ?? []) {
        const about = [whereOf(search, locale.value), said(search.state, locale.value), said(search.reason, locale.value)].filter(Boolean).join('. ');
        const key = `${search.words}|${about}`;
        some.set(key, { key, name: search.words, says: about, days: [...(some.get(key)?.days ?? []), ...(search.asked_at ? [formatDate(search.asked_at, locale.value)] : [])] });
    }

    return [...some.values()].map(({ key, name, says: about, days }) => ({ key, name, about: [about, formatList([...new Set(days)], locale.value)].filter(Boolean) }));
});
</script>

<template>
  <RecordState page :resource="item" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[232, 150]" @retry="again" /></template>
    <StrategyPage v-if="one" :title="one.name" :subtitle="said(one.kind, locale)">
      <template #ways>
        <OpenableLink v-if="one.link" class="way" :to="one.link">{{ word('openLaw') }}</OpenableLink>
        <OpenableLink class="way" :to="`/strategy/watchlists/${one.list.id}`">{{ word('ofList', { name: inLocale(one.list, 'name', locale) }) }}</OpenableLink>
      </template>
      <template #actions>
        <a v-if="webAddress(one.address)" class="way" :href="one.address" target="_blank" rel="noopener noreferrer">{{ word('open') }}</a>
        <UiButton v-if="mayWatch && one.state.code !== 'stopped'" @click="change">{{ word('change') }}</UiButton>
      </template>

      <Gripping form="step" :rows="[232, 150]" :wide="8">
        <template #lead="{ grips }">
          <Tile v-if="course" rank="lead" :title="word('course')" :period="course.about" :wide="12" :grips="grips">
            <p class="now"><b><bdi class="num">{{ course.move.now }}</bdi></b><span :class="course.move.is < 1 ? 'is-less' : 'is-more'"><bdi class="num">{{ course.move.change }}</bdi></span><small>{{ t('strategy.look.value.before') }} <bdi class="num">{{ course.move.before }}</bdi></small></p>
            <ValueCourse :steps="course.steps" :until="course.until" :label="course.move.says" :days="course.days" />
            <template #foot><ValueBeside :now="one.now" :before="one.before" :way="one.way.code" :name="one.name" :seen-at="one.seen_at" :drawn="course.drawn" /></template>
          </Tile>
          <Tile v-else rank="lead" class="lead" :title="word('value')" :wide="12" :grips="grips"><ValueBeside v-if="one.now !== null" :now="one.now" :before="one.before" :way="one.way.code" :name="one.name" :seen-at="one.seen_at" /><p v-else class="calm">{{ word('noValue') }}</p><template #foot><SeenLanes v-if="one.seen_at" :items="[words.lane(one)]" :label="word('looks')" :now="word('untilNow')" bare /><p v-if="one.history.length === 0 && (one.seen_at !== null || one.visits === 0)" class="none">{{ word(one.visits === 0 ? 'noVisit' : 'noHistory') }}</p></template></Tile>
        </template>
        <template #beside="{ grips }">
          <Tile :rank="isWrong ? 'signal' : null" :title="word('looks')" :wide="12" :grips="grips">
            <div class="looks"><p class="looks__stand">{{ said(one.stands, locale) }}</p><p>{{ isolateFigures(says) }}</p><SaidLines v-if="one.state.code === 'suggested'" :said="one.because" :title="word('whySuggested')" /><DecisionBar :acts="acts" :act="act" @done="item.load()" /></div>
          </Tile>
        </template>
        <Tile :title="word('cost')" hue="sky" :wide="12"><UseScales :scales="use" /></Tile>
      </Gripping>

      <CenterRegion v-if="one.history.length > 0" :title="word('history')" :subtitle="word('historySubtitle')">
        <FirstFew v-slot="{ rows }" :rows="history.rows.value" :most="10"><ChangeRows :changes="rows" :leads="false" /></FirstFew>
        <TheRest :shown="history.rows.value.length" :total="one.changes_in_all ?? 0" :next="history.next" />
      </CenterRegion>

      <CenterRegion v-if="searches.length > 0" :title="word('searches')"><RowList :rows="searches" /></CenterRegion>
      <CenterRegion :title="word('about')"><FactGrid :facts="facts" /></CenterRegion>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.now { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-4); margin: 0; }
.now b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.now span { font-size: var(--type-3); font-weight: var(--weight-figure); }
.now small { font-size: var(--type-2); color: var(--text-2); }
.is-less { color: var(--coral-ink); }
.is-more { color: var(--teal-ink); }
.lead :deep(.values b) { font-size: var(--type-5); }
.calm { margin: auto 0 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.none { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.looks { display: grid; gap: var(--space-3); align-content: start; }
.looks p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.looks .looks__stand { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
</style>
