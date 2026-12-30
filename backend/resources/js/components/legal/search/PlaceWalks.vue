<script setup>
/*
 * What the public bodies of a place publish: the sites they are read from, each time those were searched,
 * and what every search turned up, kept and left.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ActForm from '../ActForm.vue';
import FoldedPart from '../FoldedPart.vue';
import NothingYet from '../NothingYet.vue';
import OpenableLink from '../OpenableLink.vue';
import SheetPart from '../../layout/SheetPart.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { DRAFTING_TONES } from '../../../lib/legalLaw.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { lawSearch as api } from '../../../api/endpoints.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useFollowing } from '../../../composables/useBooks.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The place, as its own page has it. */
    place: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const words = (key, values) => t(`legal.lawSearch.walks.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });

/** Every search there was, and the one that is open: one a link names, or else the newest until another is chosen. */
const route = useRoute();
const asked = ref({ page: 1, per_page: 10 });
const chosen = ref(/^[1-9]\d*$/.test(route.query.walk ?? '') ? Number(route.query.walk) : null);
const list = useCompanyResource((signal) => api.walks(props.place.id, asked.value, signal), () => JSON.stringify([props.place.id, asked.value]));
const walks = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const openId = computed(() => chosen.value ?? walks.value[0]?.id ?? null);
const opened = useCompanyResource(
    async (signal) => (openId.value === null ? null : (await api.walk(props.place.id, openId.value, signal)).data),
    () => openId.value,
);
const walk = computed(() => (openId.value === null ? null : opened.data.value));
useFollowing(opened, () => walk.value?.is_under_way === true);
watch(() => walk.value?.is_under_way, (now, before) => { if (before === true && now === false) list.load(); });

const topicOf = (one) => (one.topic_name ? said(one.topic_name, locale.value) : words('everySubject'));
const nameOf = (one) => inOneLine([topicOf(one), formatDate(one.asked_at, locale.value)], locale.value);
/** What a search did not come to, which its state alone does not say. */
const notWhole = (one) => inOneLine([
    one.sites_not_read > 0 && tn('legal.lawSearch.walks.sitesNotRead', one.sites_known, { n: count(one.sites_not_read), of: count(one.sites_known) }),
    one.lists_not_read > 0 && tn('legal.lawSearch.walks.listsNotRead', one.lists_not_read, { n: count(one.lists_not_read) }),
    one.left_over > 0 && tn('legal.lawSearch.walks.leftOver', one.left_over, { n: count(one.left_over) }),
].filter(Boolean), locale.value);
const about = computed(() => [
    words(walk.value.asked_by ? 'beganBy' : 'began', { cause: said(walk.value.cause, locale.value), name: asWritten(walk.value.asked_by), when: formatDateTime(walk.value.asked_at, locale.value) }),
    walk.value.cause.code === 'company'
        ? words('onCompany')
        : !walk.value.is_under_way && inOneLine([tn('legal.lawSearch.walks.pages', walk.value.pages, { n: count(walk.value.pages) }), tn('legal.lawSearch.walks.searches', walk.value.searches, { n: count(walk.value.searches) })], locale.value),
    walk.value.why && said(walk.value.why, locale.value),
    !walk.value.is_under_way && notWhole(walk.value),
].filter(Boolean));

/** The sites as they are known now, each with how it went in the search that is open. */
const sites = computed(() => {
    const read = walk.value?.sites ?? [];
    const known = meta.value.sites.map((site) => ({ ...site, ...read.find(({ host }) => host === site.host) }));

    return [...known, ...read.filter(({ host }) => !known.some((site) => site.host === host))].map((site) => ({
        key: site.host,
        name: asWritten(site.host),
        about: [
            said(site.known_by, locale.value),
            site.not_read && words('siteNotRead', { why: said(site.not_read, locale.value) }),
            !site.not_read && site.pages > 0 && tn('legal.lawSearch.walks.sitePages', site.pages, { n: count(site.pages) }),
        ],
    }));
});

const AT_FIRST = 5;
const all = ref(false);
const groups = computed(() => ['observed', 'known', 'refused'].map((state) => {
    const rows = walk.value.finds.filter((find) => find.state.code === state).map((find) => ({
        key: find.id,
        name: (find.source && inLocale(find.source, 'name', locale.value)) ?? find.title ?? find.host,
        to: find.source && { name: 'legal.source', params: { source: find.source.id } },
        about: [said(find.how, locale.value), state === 'known' && find.source && said(find.source.review_state, locale.value), find.why && said(find.why, locale.value)],
        address: find.address,
    }));

    return { state, title: words(state), rows: all.value ? rows : rows.slice(0, AT_FIRST), of: rows.length };
}).filter(({ of }) => of > 0));
const isCut = computed(() => groups.value.some(({ rows, of }) => of > rows.length));
const earlier = computed(() => walks.value.filter(({ id }) => id !== openId.value));

/* ── Asking for one ────────────────────────────────────────────────────────────────────── */

const isAsking = ref(false);
const mayAsk = computed(() => meta.value?.may_ask === true && meta.value.sites.length > 0 && props.place.is_active && !walks.value.some((one) => one.is_under_way));
const fields = computed(() => [{ key: 'topic', type: 'choice', label: t('legal.place.subject'), placeholder: words('everySubject'), options: meta.value.subjects.map((one) => ({ value: one.code, label: said(one, locale.value) })), wide: true }]);

function begun() {
    // The newest is the one that is open.
    choose(null);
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
  <SheetPart :level="2" beside id="public-bodies" :title="words('title')" :note="words('note')">
    <template v-if="mayAsk" #acts><UiButton size="sm" @click="isAsking = true">{{ words('ask') }}</UiButton></template>

    <ResourceState :resource="list" :rows="4">
      <template v-if="sites.length > 0">
        <h3 class="title">{{ words('sites') }}</h3>
        <RowList bare :rows="sites" />
      </template>
      <NothingYet v-else :text="words('noSite')"><OpenableLink :to="{ name: 'legal.sources', query: { part: 'looking' } }" class="go">{{ words('nameSite') }}</OpenableLink></NothingYet>
      <NothingYet v-if="openId === null && sites.length > 0" class="after" :text="words('never')" />

      <NothingYet v-if="opened.error.value?.status === 404" class="after" :text="words('gone')" />
      <ResourceState v-else-if="openId !== null" :resource="opened" :rows="4">
        <div v-if="walk" class="run">
          <p class="run__name"><bdi>{{ nameOf(walk) }}</bdi> <StatusChip :tone="DRAFTING_TONES[walk.state.code] ?? 'neutral'" :label="said(walk.state, locale)" /></p>
          <p v-for="line in about" :key="line" class="run__about">{{ isolateFigures(line) }}</p>
          <p v-if="walk.is_under_way" class="run__about">{{ words('underWay') }}</p>
        </div>
        <template v-if="walk && !walk.is_under_way">
          <component :is="group.state === 'refused' ? FoldedPart : 'section'" v-for="group in groups" :key="group.state" :label="group.state === 'refused' ? inOneLine([group.title, count(group.of)], locale) : null" class="group">
            <h3 v-if="group.state !== 'refused'" class="title">{{ group.title }}</h3>
            <RowList bare :rows="group.rows">
              <template #within="{ row }"><p class="where"><a :href="row.address" target="_blank" rel="noopener noreferrer" dir="ltr">{{ row.address }}</a></p></template>
            </RowList>
          </component>
          <!-- Where no site was read there is nothing to say of what they hold, and why stands above. -->
          <NothingYet v-if="groups.length === 0 && walk.sites_known > walk.sites_not_read" :text="words('nothing')" />
          <UiButton v-if="isCut || all" size="sm" variant="ghost" class="more" @click="all = !all">{{ all ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: count(walk.finds.length) }) }}</UiButton>
        </template>
      </ResourceState>

      <div v-if="earlier.length > 0" class="earlier">
        <h3 class="title">{{ words('earlier') }}</h3>
        <ul>
          <li v-for="one in earlier" :key="one.id">
            <button type="button" @click="choose(one.id)"><bdi>{{ nameOf(one) }}</bdi></button>
            <span v-if="!one.is_under_way">{{ isolateFigures(words('counts', { observed: count(one.observed), refused: count(one.refused) })) }}</span>
            <span v-if="!one.is_under_way && notWhole(one)">{{ isolateFigures(notWhole(one)) }}</span>
          </li>
        </ul>
      </div>
      <TablePager v-if="meta?.last_page > 1" :meta="meta" :per-page-options="[10, 25, 50]" @page="turn({ page: $event })" @per-page="turn({ page: 1, per_page: $event })" />
    </ResourceState>

    <ActForm v-if="isAsking" open :title="words('ask')" :action="words('ask')" :body="words('askBody')" :fields="fields" :send="(body) => api.askForWalk(place.id, body)" @close="isAsking = false" @done="begun" />
  </SheetPart>
</template>

<style scoped>
.title { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.after { margin-block-start: var(--space-3); }
.run { margin-block: var(--space-4) var(--space-2); }
.run p { margin: 0; line-height: var(--leading-body); }
.run__name { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-1); font-weight: 500; }
.run__about { max-width: 46rem; font-size: var(--type-1); color: var(--text-muted); }
.group + .group { margin-block-start: var(--space-3); }
.where { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.where a { color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.more { margin-block-start: var(--space-2); }
.go { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.earlier { margin-block-start: var(--space-3); }
.earlier ul { margin: 0; padding: 0; list-style: none; }
.earlier li { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.earlier button { min-height: 36px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.earlier button:hover { text-decoration: underline; }
</style>
