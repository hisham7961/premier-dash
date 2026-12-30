<script setup>
/*
 * Where the law of this place is published, as far as a search of the web could tell: the pages and the
 * bodies it brought up, one subject at a time, and what somebody made of each.
 *
 * All of them are proposals. Nobody has opened one here, the name and the kind are a model's words, and
 * a page is read only once a person has made a source of it, accepted that and allowed its site.
 */
import { computed, ref, watch } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ActForm from '../ActForm.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RefusalNote from '../RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { isolateFigures } from '../../figureText.js';
import { legalPlaces as api, legalSources } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { authorityBody, authorityFields, DRAFTING_TONES, FOUND_TONES } from '../../../lib/legalLaw.js';
import { heldFromFind, languageName, LANGUAGES, sourceBody, sourceFields } from '../../../lib/legalSources.js';
import { useAct } from '../../../composables/useAct.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useFollowing } from '../../../composables/useBooks.js';
import { useI18n } from '../../../i18n/index.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';

const props = defineProps({
    /** The place, as its own page has it. */
    place: { type: Object, required: true },
    /** What an authority can be, for the form that enters one. */
    kinds: { type: Array, default: () => [] },
    /** Whether this reader keeps the sources of the place. */
    mayKeep: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const choices = useChoices();
const lists = useLegalVocabulary();
const words = (key, values) => t(`legal.lookedFor.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const byAndWhen = (key, { by, at }) => words(key, { name: by ? asWritten(by) : t('legal.source.somebody'), when: formatDateTime(at, locale.value) });

/** Every search there was, and the one that is open: the newest until another is chosen. */
const asked = ref({ page: 1, per_page: 10 });
const chosen = ref(null);
const list = useCompanyResource((signal) => api.searches(props.place.id, asked.value, signal), () => JSON.stringify([props.place.id, asked.value]));
const searches = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const openId = computed(() => chosen.value ?? searches.value[0]?.id ?? null);
const opened = useCompanyResource(
    async (signal) => (openId.value === null ? null : (await api.search(props.place.id, openId.value, signal)).data),
    () => openId.value,
);
const search = computed(() => (openId.value === null ? null : opened.data.value));
useFollowing(opened, () => search.value?.is_under_way === true);
watch(() => search.value?.is_under_way, (now, before) => { if (before === true && now === false) list.load(); });

const earlier = computed(() => searches.value.filter(({ id }) => id !== openId.value));
const nameOf = (one) => inOneLine([said(one.topic_name, locale.value), one.language && languageName(one.language, locale.value), formatDate(one.asked_at, locale.value)], locale.value);
const mayAsk = computed(() => meta.value?.may_ask === true && meta.value.missing.length === 0);

/** Why nothing can be searched here just now, and who can change that. */
const why = computed(() => {
    if (meta.value === null || !props.mayKeep || mayAsk.value) return null;
    if (!meta.value.may_ask) return words('notYours');

    return [
        ...meta.value.missing.map((one) => said(one, locale.value)),
        meta.value.needs && t('legal.needs.who', { who: said(meta.value.needs.who, locale.value) }),
        words('byHand'),
    ].filter(Boolean).join(' ');
});

const about = computed(() => [
    words(search.value.begun_by_officer ? 'byOfficer' : 'asked', { name: asWritten(search.value.asked_by ?? t('legal.drafting.somebody')), when: formatDateTime(search.value.asked_at, locale.value) }),
    search.value.why && said(search.value.why, locale.value),
].filter(Boolean));

/* ── What turned up ────────────────────────────────────────────────────────────────────── */

const calledOf = (find) => inLocale(find, 'name', locale.value) ?? find.title ?? find.host;
const pageOf = (find, record) => (find.what === 'source' ? { name: 'legal.source', params: { source: record.id } } : null);

/** What this place has on record of a find already: what was made of it, or the same page entered by hand. */
function known(find) {
    const record = find.became ?? find.on_record;

    return record && { key: find.became ? 'became' : 'onRecord', to: pageOf(find, record), name: asWritten(inLocale(record, 'name', locale.value)) };
}

const rowOf = (find) => ({
    key: find.id,
    name: calledOf(find),
    about: [
        find.kind ? said(find.kind, locale.value) : find.what === 'source' && words('unnamed'),
        find.title && find.title !== calledOf(find) && words('titled', { title: asWritten(find.title) }),
        find.set_aside_before && [byAndWhen('before', find.set_aside_before), find.set_aside_before.note && asWritten(find.set_aside_before.note)].filter(Boolean).join(' '),
        find.decided_at && byAndWhen(find.state.code === 'set_aside' ? 'asideBy' : 'enteredBy', { by: find.decided_by, at: find.decided_at }),
    ],
    quote: find.note,
    state: said(find.state, locale.value),
    tone: FOUND_TONES[find.state.code] ?? 'neutral',
    known: known(find),
    open: ['proposed', 'removed'].includes(find.state.code),
    find,
});

const AT_FIRST = 5;
const all = ref(false);
const groups = computed(() => ['source', 'authority'].map((what) => {
    const rows = search.value.finds.filter((find) => find.what === what).map(rowOf);

    return { what, title: words(what === 'source' ? 'pages' : 'bodies'), rows: all.value ? rows : rows.slice(0, AT_FIRST), of: rows.length };
}).filter(({ of }) => of > 0));
const isCut = computed(() => groups.value.some(({ rows, of }) => of > rows.length));

const notes = computed(() => [
    ...search.value.not_kept.map((one) => tn('legal.lookedFor.notKept', one.count, { n: count(one.count), why: said(one, locale.value) })),
    search.value.model && words('model', { model: asWritten(search.value.model) }),
].filter(Boolean));

/* ── Asking, and deciding on what turned up ────────────────────────────────────────────── */

const doing = ref(null);
const worded = ref({});
const { busy, refusals, run } = useAct();

async function begin(act, find) {
    // What a source can be is asked for when somebody makes the first one.
    if (act === 'source' && !worded.value.kinds) {
        lists.ensure('authorities');
        if (!await run(async () => { worded.value = (await legalSources.all({ jurisdiction_id: props.place.id })).meta.worded; })) return;
    }

    doing.value = { act, find };
}

async function putBack(find) {
    if (await run(() => api.decideOnFind(props.place.id, search.value.id, find.id, { state: 'proposed' }))) again();
}

/** What was decided, and how many each search still has waiting. */
function again() {
    opened.load();
    list.load();
}

const form = computed(() => {
    const { act, find } = doing.value ?? {};
    const told = { t, locale: locale.value };

    return act && {
        ask: () => ({
            title: words('ask'),
            action: words('askIt'),
            body: words('askBody'),
            fields: [
                { key: 'topic', type: 'choice', label: t('legal.place.subject'), options: meta.value.subjects.map((one) => ({ value: one.code, label: said(one, locale.value) })), required: true, wide: true },
                { key: 'language', type: 'choice', label: words('language'), placeholder: words('anyLanguage'), options: LANGUAGES.map((code) => ({ value: code, label: languageName(code, locale.value) })), wide: true },
            ],
            send: (body) => api.askForSources(props.place.id, body),
        }),
        source: () => ({
            title: words('makeSource'),
            action: t('legal.source.add'),
            body: words('makeSourceBody'),
            size: 'lg',
            fields: sourceFields(worded.value, [props.place], lists.read('authorities') ?? [], told),
            held: { ...heldFromFind(find), kind: find.kind?.code, url: find.address, jurisdiction_id: String(props.place.id), original_language: search.value.language ?? '' },
            said: words('sourceMade'),
            send: (body) => legalSources.add({ ...sourceBody(body, [props.place]), found: find.id }),
        }),
        authority: () => ({
            title: words('makeAuthority'),
            action: t('legal.place.addAuthority'),
            body: words('makeAuthorityBody'),
            size: 'lg',
            fields: authorityFields(props.kinds, choices.acceptedText({ label: t('legal.place.knownFrom'), hint: t('legal.place.knownFromHint') }), told),
            held: { ...heldFromFind(find), kind: find.kind?.code, website: find.address },
            send: (body) => api.addAuthority(props.place.id, { ...authorityBody(body), found: find.id }),
        }),
        aside: () => ({
            title: words('asideOf', { name: asWritten(calledOf(find)) }),
            action: words('setAside'),
            fields: [{ key: 'note', type: 'long', label: words('asideWhy'), hint: words('asideWhyHint') }],
            send: (body) => api.decideOnFind(props.place.id, search.value.id, find.id, { state: 'set_aside', ...body }),
        }),
    }[act]();
});

function done() {
    const { act } = doing.value;
    if (act !== 'ask') again();
    if (act === 'source' || act === 'authority') emit('changed');
    if (act !== 'ask') return;

    // The newest is the one that is open.
    chosen.value = null;
    if (asked.value.page === 1) list.load();
    else asked.value = { ...asked.value, page: 1 };
}

function choose(id) {
    chosen.value = id;
    all.value = false;
}

/** The one that is open stays open while the list of the others is turned. */
function turn(to) {
    chosen.value = openId.value;
    asked.value = { ...asked.value, ...to };
}
</script>

<template>
  <SheetPart :level="2" beside v-if="mayKeep || searches.length > 0" :title="words('title')" :note="words('note')">
    <template v-if="mayKeep && mayAsk" #acts><UiButton size="sm" @click="begin('ask')">{{ words('ask') }}</UiButton></template>

    <ResourceState :resource="list" :rows="3">
      <NothingYet v-if="why" :text="why"><OpenableLink :to="{ name: 'legal.sources', query: { jurisdiction_id: place.id } }" class="go">{{ t('legal.place.toSources') }}</OpenableLink></NothingYet>
      <NothingYet v-else-if="openId === null" :text="words('never')" />

      <ResourceState v-if="openId !== null" :resource="opened" :rows="4">
        <div v-if="search" class="run">
          <p class="run__name"><bdi>{{ nameOf(search) }}</bdi> <StatusChip :tone="DRAFTING_TONES[search.state.code] ?? 'neutral'" :label="said(search.state, locale)" /></p>
          <p v-for="line in about" :key="line" class="run__about">{{ isolateFigures(line) }}</p>
          <p v-if="search.is_under_way" class="run__about">{{ words('underWay') }}</p>
        </div>
        <template v-if="search && !search.is_under_way">
          <RefusalNote :reasons="refusals" />
          <section v-for="group in groups" :key="group.what" class="group">
            <h3 class="group__title">{{ group.title }}</h3>
            <RowList bare :rows="group.rows">
              <template #within="{ row }">
                <p class="where"><a :href="row.find.address" target="_blank" rel="noopener noreferrer" dir="ltr">{{ row.find.address }}</a></p>
                <p v-if="row.known" class="where">
                  <OpenableName v-if="row.known.to" :to="row.known.to">{{ words(row.known.key, { name: row.known.name }) }}</OpenableName>
                  <template v-else>{{ words(row.known.key, { name: row.known.name }) }}</template>
                </p>
              </template>
              <template v-if="mayKeep" #acts="{ row }">
                <UiButton v-if="row.open && !row.known" size="sm" variant="secondary" :disabled="busy" :aria-label="inOneLine([words(row.find.what === 'source' ? 'makeSource' : 'makeAuthority'), row.name], locale)" @click="begin(row.find.what, row.find)">{{ words(row.find.what === 'source' ? 'makeSource' : 'makeAuthority') }}</UiButton>
                <UiButton v-if="row.open" size="sm" variant="ghost" :aria-label="words('asideOf', { name: row.name })" @click="begin('aside', row.find)">{{ words('setAside') }}</UiButton>
                <UiButton v-if="row.find.state.code === 'set_aside'" size="sm" variant="ghost" :disabled="busy" :aria-label="words('putBackOf', { name: row.name })" @click="putBack(row.find)">{{ words('putBack') }}</UiButton>
              </template>
            </RowList>
          </section>
          <NothingYet v-if="groups.length === 0 && search.state.code === 'done'" :text="words('none')" />
          <UiButton v-if="isCut || all" size="sm" variant="ghost" class="more" @click="all = !all">{{ all ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: count(search.finds.length) }) }}</UiButton>
          <ListNotes :notes="notes" />
        </template>
      </ResourceState>

      <div v-if="earlier.length > 0" class="earlier">
        <h3 class="earlier__title">{{ words('others') }}</h3>
        <ul class="earlier__all">
          <li v-for="one in earlier" :key="one.id">
            <button type="button" @click="choose(one.id)"><bdi>{{ nameOf(one) }}</bdi></button>
            <span v-if="one.waiting > 0" class="earlier__left">{{ tn('legal.lookedFor.waiting', one.waiting, { n: count(one.waiting) }) }}</span>
          </li>
        </ul>
      </div>
      <TablePager v-if="meta?.last_page > 1" :meta="meta" :per-page-options="[10, 25, 50]" @page="turn({ page: $event })" @per-page="turn({ page: 1, per_page: $event })" />
    </ResourceState>

    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="done" />
  </SheetPart>
</template>

<style scoped>
.run { margin: 0 0 var(--space-2); }
.run p { margin: 0; line-height: var(--leading-body); }
.run__name { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-1); font-weight: 500; }
.run__about { max-width: 46rem; font-size: var(--type-1); color: var(--text-muted); }
.group + .group { margin-block-start: var(--space-3); }
.group__title, .earlier__title { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.where { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.where a { color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.more { margin-block-start: var(--space-2); }
.go { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.earlier { margin-block-start: var(--space-3); }
.earlier__title { margin-block-end: 0; }
.earlier__all { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; padding: 0; list-style: none; }
.earlier__all li { display: flex; align-items: center; gap: 0 var(--space-2); }
.earlier__all button { min-height: 36px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.earlier__all button:hover { text-decoration: underline; }
.earlier__left { font-size: var(--type-1); color: var(--text-muted); }
</style>
