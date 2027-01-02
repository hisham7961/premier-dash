<script setup>
/*
 * What our creatives are about, in a word of the company; the platforms neither tell it nor see it. What do our ads talk about, and which of
 * them has nobody said anything about? The words lead, each with its creatives as dots, and those without a word as rings beside them. On
 * lime stands the text that most creatives without a word share, so that one answer says the most.
 *
 * A platform counts each picture and each film of a text as a creative of its own: here a text is one row with its forms under its name, and
 * the word is given to all of them in one window, where any of them can be left out.
 *
 * How many carry no word is the server's own count. The words are counted from the newest page of the whole list, and it says so where there are more.
 */
import { computed } from 'vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StateBlock from '../../../components/StateBlock.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WordsOfCreatives from '../../../components/enterprise/marketing/WordsOfCreatives.vue';
import { asWritten, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { byAccount, hueOf, nextOf, textsOf, toBeSaid, wordsOf } from '../../../lib/enterprise/creatives.js';
import { formatNumber } from '../../../lib/format.js';
import { listOver } from '../../../composables/centerList.js';
import { onSignal } from '../../../lib/signal.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.marketing.themes.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/creative-themes', own), ['search', 'without']);
const { rows, meta, filters, set } = list;
const mayWrite = computed(() => useAuthStore().can('enterprise.improve'));
const known = computed(() => list.resource.data.value?.themes ?? []);

/* The whole list, for what leads: the rows in hand where nothing narrows them, or else asked for beside them. */
const isWhole = computed(() => !list.isNarrowed.value && (meta.value?.current_page ?? 1) === 1);
const whole = useEnterpriseResource((ask) => ask('/creative-themes'), { ready: () => !isWhole.value });
const none = useEnterpriseResource((ask) => ask('/creative-themes', { without: 1 }));
/** Once a word was given, all that is shown is asked again. */
const reload = () => Promise.all([list.resource.load(), none.load(), isWhole.value ? null : whole.load()]);
const all = computed(() => (isWhole.value ? list.resource.data.value : whole.data.value));
const total = computed(() => all.value?.meta?.total ?? null);
const without = computed(() => none.data.value?.meta?.total ?? null);
const isComing = computed(() => (none.data.value === null && !none.error.value) || (all.value === null && !whole.error.value));
/** Whether a piece stands over the list, or will once its answers are here. */
const isLed = computed(() => isComing.value || (total.value !== null && without.value !== null));

const newest = computed(() => all.value?.data ?? []);
const words = computed(() => wordsOf(newest.value));
const bare = computed(() => newest.value.filter(({ theme }) => !theme).length);
const howMany = computed(() => (total.value > newest.value.length ? word('newest', { n: formatNumber(newest.value.length, { locale: locale.value }) }) : null));
const next = computed(() => nextOf(textsOf(none.data.value?.data ?? [])));

const formName = ({ format }) => t(`enterprise.marketing.themes.formats.${format ?? 'unknown'}`);
/** Where a text ran and in which forms: a line for each account. */
const formsOf = ({ creatives }) => [...Map.groupBy(creatives, ({ account }) => account)].map(([account, its]) => word('formsIn', {
    account: asWritten(account),
    forms: inOneLine([...Map.groupBy(its, formName)].map(([form, { length: n }]) => (n > 1 ? word('formTimes', { form, n: formatNumber(n, { locale: locale.value }) }) : form)), locale.value),
}));
const isSaidAnywhere = computed(() => rows.value.some(({ theme }) => theme));
const lines = computed(() => textsOf(rows.value).map((text) => ({ key: text.key, name: text.name, about: formsOf(text), text })));
const marksOf = ({ words: its, without: rest }) => [...its.map((one) => ({ ...one, hue: hueOf(one.name, known.value) })), ...(rest > 0 && isSaidAnywhere.value ? [{ name: null, count: rest, hue: null }] : [])];

const on = computed(() => (filters.value.without === '1' ? 'without' : 'all'));
const chosen = computed(() => (filters.value.without === '1' ? '' : words.value.find(({ name }) => name === filters.value.search)?.name ?? null));
const lenses = computed(() => [{ key: 'all', label: word('lensAll'), held: null }, { key: 'without', label: word('withoutOne'), held: null }]);
const choose = (key) => set({ without: key === 'without' ? '1' : '' });
/** A word is what the search finds: it stands in the field while the list is kept to it. */
const pick = (one) => set({ search: one || '', without: one === '' ? '1' : '' });

const dialog = useDialog(reload);
const callOf = (text) => word(text.words.length > 0 ? 'changeIt' : 'say');
function say(text) {
    const { creatives } = text;
    const itsForm = (one) => inOneLine([formName(one), one.account], locale.value);
    const isAlone = (one) => creatives.filter((other) => itsForm(other) === itsForm(one)).length === 1;
    const held = toBeSaid(text);
    dialog.ask({
        title: word('say'), about: text.name, note: word('means'), action: t('app.save'), said: word('kept'),
        held: { theme: held.every(({ theme }) => theme === held[0].theme) ? held[0].theme ?? '' : '', creatives: held.map(({ id }) => id) },
        fields: [
            { key: 'theme', type: 'text', label: word('theme'), hint: word('hint'), options: known.value.map((value) => ({ value, label: value })), wide: true },
            ...(creatives.length > 1 ? [{ key: 'creatives', type: 'several', label: word('forWhich'), required: true, wide: true, options: creatives.map((one) => ({ value: one.id, label: inOneLine([itsForm(one), isAlone(one) ? null : asWritten(one.key), one.theme ? asWritten(one.theme) : null], locale.value) })) }] : []),
        ],
        // One account after the other: what was told already is told again without harm where the second one is refused.
        async send({ theme, creatives: ticked }) {
            for (const its of byAccount(creatives.filter(({ id }) => creatives.length === 1 || ticked.includes(id)))) await api.put('/creative-themes', { ...its, theme: theme ?? null });
        },
    });
}
</script>

<template>
  <EnterprisePage :title="t('enterprise.marketing.pages.themes')" :purpose="word('subtitle')">
    <ResourceState :resource="list.resource" page>
      <template #coming="{ state, closed, again }">
        <!-- Where it fails narrowed, what it is narrowed by stays, so that it can be taken away. -->
        <Register v-if="list.isNarrowed.value && !['loading', 'forbidden'].includes(state)" opening="line" lost :label="word('noun')" :noun="word('noun')" :lenses="lenses" :on="on" @lens="choose">
          <template #bar><FilterBar><SearchField id="themes-search" :label="word('search')" :model-value="filters.search" @update:model-value="set({ search: $event })" /></FilterBar></template>
          <StateBlock :state="state" :rows="6" v-bind="closed" @retry="again" />
        </Register>
        <PageComing v-else :state="state" form="step" :wide="8" :rows="[260]" @retry="again" />
      </template>
      <NothingYet v-if="rows.length === 0 && !list.isNarrowed.value" :text="word('nothing')" :means="word('subtitle')"><OpenableLink to="/enterprise/integrations/catalogue">{{ t('enterprise.center.pages.catalogue') }}</OpenableLink></NothingYet>
      <template v-else>
        <PageComing v-if="isComing" state="loading" form="step" :wide="8" :rows="[260]" />
        <component :is="next ? Gripping : 'div'" v-else-if="total !== null && without !== null" v-bind="next ? { form: 'step', wide: 8, rows: [260] } : {}">
          <template #[next?`lead`:`default`]="told">
            <Tile rank="lead" :title="word('about')" :period="howMany" :wide="12" :grips="told?.grips">
              <div class="says" :class="{ 'says--across': !next || words.length === 0 }">
              <p class="said"><FigureText class="said__n" :value="total - without" kind="count" /> <span>{{ word('ofAll', { n: formatNumber(total, { locale: locale }) }) }}</span></p>
              <WordsOfCreatives class="said__words" :words="words" :known="known" :without="bare" :on="chosen" @pick="pick" />
              </div>
              <p v-if="words.length === 0" class="said__why">{{ word('subtitle') }}</p>
            </Tile>
          </template>
          <template v-if="next" #beside="{ grips }">
            <Tile v-bind="onSignal(mayWrite)" class="next" :title="word('mostWithout')" :wide="12" :grips="grips">
              <p class="next__name"><bdi>{{ next.name }}</bdi></p>
              <p v-for="line in formsOf(next)" :key="line" class="next__forms">{{ line }}</p>
              <div v-if="mayWrite" class="next__acts"><UiButton variant="primary" :aria-label="calledBy(word('say'), `${word('say')}: ${next.name}`)" @click="say(next)">{{ word('say') }}</UiButton></div>
            </Tile>
          </template>
        </component>

        <!-- Where how many have a word could not be had, nothing leads over the list, and its own head does. -->
        <Register :class="{ under: isLed }" :opening="isLed ? 'line' : 'band'" :label="word('noun')" :noun="word('noun')" :held="meta?.total ?? rows.length" :lenses="lenses" :on="on" @lens="choose">
          <template #bar>
            <FilterBar><SearchField id="themes-search" :label="word('search')" :model-value="filters.search" @update:model-value="set({ search: $event })" /></FilterBar>
          </template>
          <StateBlock v-if="rows.length === 0" state="empty" depth="line" :body="word('noneInLens')" :retryable="false" />
          <RowList v-else :rows="lines">
            <template #aside="{ row }">
              <p v-if="marksOf(row.text).length > 0" class="marks">
                <span v-for="one in marksOf(row.text)" :key="one.name ?? ''" class="marks__one" :class="[`hue-${one.hue}`, { 'marks__one--none': one.name === null }]"><i aria-hidden="true" /><bdi>{{ one.name ?? word('notSaid') }}</bdi><FigureText v-if="row.text.creatives.length > 1 && marksOf(row.text).length > 1" :value="one.count" kind="count" /></span>
              </p>
            </template>
            <template v-if="mayWrite" #acts="{ row }"><UiButton size="sm" variant="secondary" :aria-label="calledBy(callOf(row.text), `${callOf(row.text)}: ${row.name}`)" @click="say(row.text)">{{ callOf(row.text) }}</UiButton></template>
          </RowList>
          <template v-if="meta && meta.last_page > 1" #foot><TablePager :meta="meta" @page="(page) => set({ page })" /></template>
        </Register>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.said { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: var(--space-3) 0 0; color: var(--text-2); }
.said__n { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); color: var(--text); }
.said__words { margin-block-start: var(--space-4); }
@media (min-width: 900px) { .says--across { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); gap: var(--space-5); } }
.said__why { max-inline-size: 60ch; margin: auto 0 0; padding-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.next p { margin: 0; overflow-wrap: anywhere; }
.next .next__name { margin-block-start: var(--space-3); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.next__name + .next__forms { padding-block-start: var(--space-2); }
.next .next__forms { font-size: var(--type-1); line-height: var(--leading-body); }
.next__acts { margin-block-start: auto; padding-block-start: var(--space-4); }
.under { margin-block-start: var(--space-4); }
.marks { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); max-inline-size: 28rem; min-block-size: 32px; margin: 0; font-size: var(--type-1); }
.marks__one { display: inline-flex; align-items: center; gap: var(--space-2); overflow-wrap: anywhere; }
.marks__one i { flex: none; inline-size: var(--space-3); block-size: var(--space-3); background: var(--hue); border-radius: var(--corner-pill); }
.marks__one--none { color: var(--text-2); }
.marks__one--none i { background: none; border: 1.5px solid var(--text-3); }
</style>
