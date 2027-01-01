<script setup>
/*
 * The closing of every set of books the reader may see: the next filing that waits on one of them,
 * what each still needs, and who signed the rest.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ClosingTabs from '../../components/legal/closing/ClosingTabs.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import FirstFew from '../../components/FirstFew.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiIcon from '../../components/UiIcon.vue';
import YearOfBooks from '../../components/legal/closing/YearOfBooks.vue';
import { isolateFigures } from '../../components/figureText.js';
import { closing as api } from '../../api/endpoints.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { inLocale, inOneLine } from '../../lib/bilingual.js';
import { bySoonest, someOf, stillOpen } from '../../lib/closing.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { OWN_BOOKS } from '../../lib/legalEntities.js';
import { today } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';

/** Signed periods shown before somebody asks for the rest. */
const RECENT = 12;

/** An entity's own books among those of companies: they have no number of theirs. */
const ownOf = (entity) => `${OWN_BOOKS} ${entity}`;

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const chosen = useFilterStore();
const router = useRouter();

const list = useCompanyResource((signal) => api.periods(signal));
const periods = computed(() => list.data.value?.data?.periods ?? []);
const meta = computed(() => list.data.value?.meta ?? {});

const unfinished = computed(() => periods.value.filter(({ status }) => status !== 'approved').sort(bySoonest));
const signed = computed(() => periods.value.filter(({ status }) => status === 'approved'));
const every = ref(false);
const shown = computed(() => (every.value ? signed.value : signed.value.slice(0, RECENT)));

const several = computed(() => new Set(periods.value.map((row) => row.company_id ?? ownOf(row.legal_entity_id))).size > 1);
const name = (row) => inLocale(row, 'name', locale.value);
const open = (row) => ({ name: 'legal.closing.period', params: { period: row.id } });

/** What stands under the name of a period: whose it is, and which time it is being closed. */
const about = (row) => [several.value && inLocale(row, 'company', locale.value), row.version > 1 && t('legal.closing.versions.one', { n: formatNumber(row.version, { locale: locale.value }) })].filter(Boolean);
const waits = (row) => (row.waiting ? t(`legal.closing.waits.${row.waiting.stage}`) : null);
/** One name, or the two that a year takes. */
const approvedBy = ({ approved }) => (approved ? someOf([approved.by, approved.with].filter(Boolean), { t, locale: locale.value }) : '—');

/* ── The filing that waits ─────────────────────────────────────────────────────────────── */

const next = computed(() => unfinished.value.find((row) => row.next_filing) ?? null);
/** Every period that filing is drawn from. */
const behind = computed(() => formatList(unfinished.value.filter((row) => row.next_filing?.obligation_id === next.value?.next_filing.obligation_id).map(name), locale.value));

/** Whose answer it waits for and what is still to be done in it, or that nothing is. */
const leftOf = (row) => {
    const said = [waits(row), stillOpen(row.open_work, { tn, locale: locale.value })].filter(Boolean);

    return said.length > 0 ? inOneLine(said, locale.value) : t('legal.closing.nothingLeft');
};
/** What is filed from it: the day, and which filing where the lead does not name it already; or that none is on record. */
const filingOf = ({ next_filing: filing }) => (filing === null || filing === undefined
    ? `${t('legal.closing.filing')}: ${t('legal.closing.noFiling')}`
    : inOneLine([t('legal.closing.filedOn', { on: formatDate(filing.due_on, locale.value) }), filing.obligation_id !== next.value?.next_filing.obligation_id && inLocale(filing, 'title', locale.value)], locale.value));

/* ── The lists ─────────────────────────────────────────────────────────────────────────── */

/** Who approved, once over all of them where it was the same for each. */
const byAll = computed(() => { const each = new Set(signed.value.map(approvedBy)); return each.size === 1 ? [...each][0] : null; });

/* ── Opening one ───────────────────────────────────────────────────────────────────────── */

const dialog = useDialog((made) => router.push({ name: 'legal.closing.period', params: { period: made.data.id } }));

/**
 * The books being looked at that this reader prepares: a period can only be opened in one of them. A
 * company that is not on Odoo is none of those the top bar chooses between, so its books are always here.
 */
const books = computed(() => [
    ...auth.companies
        .filter(({ id }) => (chosen.companies.length === 0 || chosen.companies.includes(id)) && meta.value.may_open_for?.includes(id))
        .map(({ id, name: label }) => ({ key: String(id), label, of: { company_id: id } })),
    ...(meta.value.may_open_own_books_of ?? []).map((row) => ({ key: ownOf(row.id), label: inLocale(row, 'name', locale.value), of: { legal_entity_id: row.id } })),
]);
const mayOpen = computed(() => books.value.length > 0);

function lastMonth() {
    const [year, month] = today().split('-').map(Number);

    return month === 1 ? `${year - 1}-12-01` : `${year}-${String(month - 1).padStart(2, '0')}-01`;
}

async function openForm() {
    const { data } = await api.catalogue();

    return {
        title: t('legal.closing.open.title'),
        action: t('legal.closing.open.action'),
        body: t('legal.closing.open.body'),
        said: t('legal.closing.open.said'),
        fields: [
            ...(books.value.length > 1
                ? [{ key: 'book', type: 'choice', label: t('legal.closing.company'), options: books.value.map(({ key: value, label }) => ({ value, label })), required: true, wide: true }]
                : []),
            { key: 'scope', type: 'choice', label: t('legal.closing.open.scope'), options: data.scopes.map((row) => ({ value: row.scope, label: inLocale(row, 'label', locale.value) })), required: true, start: 'month' },
            { key: 'as_of', type: 'date', label: t('legal.closing.open.day'), hint: t('legal.closing.open.dayHint'), required: true, start: lastMonth() },
        ],
        send: ({ book, ...body }) => api.open({ ...(books.value.find(({ key }) => key === book) ?? books.value[0]).of, ...body }),
    };
}
</script>

<template>
  <LegalPage :title="t('legal.closing.title')" :subtitle="t('legal.closing.subtitle')">
    <template v-if="mayOpen && periods.length > 0" #actions>
      <UiButton variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(openForm)">{{ t('legal.closing.open.title') }}</UiButton>
    </template>

    <ClosingTabs />
    <ResourceState :resource="list" :rows="6">
      <NothingYet v-if="periods.length === 0" :text="t('legal.closing.none')">
        <UiButton v-if="mayOpen" variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(openForm)">{{ t('legal.closing.open.title') }}</UiButton>
      </NothingYet>

      <template v-else>
        <Gripping form="step" :wide="8" :reach="120" :rows="[210, 210]">
          <template #lead="{ grips }">
            <Tile rank="lead" :wide="unfinished.length > 0 ? 8 : 12" :grips="unfinished.length > 0 ? grips : {}" :title="next ? t('legal.closing.nextFiling') : unfinished.length > 0 ? t('legal.closing.unfinishedCount') : t('legal.closing.standing')">
              <template v-if="next">
                <p class="lead big"><bdi>{{ formatDate(next.next_filing.due_on, locale) }}</bdi> <small><DaysAway :on="next.next_filing.due_on" /></small></p>
                <p class="says"><strong><bdi>{{ inLocale(next.next_filing, 'title', locale) }}</bdi></strong> <bdi>{{ inLocale(next, 'company', locale) }}</bdi></p>
                <p class="says">{{ t('legal.closing.drawnFrom') }} {{ behind }}</p>
              </template>
              <p v-else-if="unfinished.length > 0" class="lead big">{{ formatNumber(unfinished.length, { locale }) }}</p>
              <p v-else class="lead lead--words big">{{ t('legal.closing.allApproved') }}</p>
              <YearOfBooks class="push" :periods="periods" :open="open" />
            </Tile>
          </template>
          <template v-if="unfinished.length > 0" #beside="{ grips }">
            <!-- The one to take up first: what is left of it, or whose answer it waits for. -->
            <Tile rank="signal" :grips="grips" :title="t('legal.closing.unfinished')">
              <p class="first"><router-link :to="open(unfinished[0])">{{ name(unfinished[0]) }}</router-link></p>
              <p v-for="line in about(unfinished[0])" :key="line" class="says"><bdi>{{ line }}</bdi></p>
              <p class="says">{{ inLocale(unfinished[0], 'status_label', locale) }}</p>
              <p class="says">{{ leftOf(unfinished[0]) }}</p>
              <p v-if="!unfinished[0].next_filing" class="says">{{ filingOf(unfinished[0]) }}</p>
              <div class="push"><UiButton variant="primary" :to="open(unfinished[0])">{{ t('legal.closing.goOn') }}<UiIcon name="chevron" class="mirror" :size="16" /></UiButton></div>
            </Tile>
          </template>
          <Tile v-if="unfinished.length > 1" :title="t('legal.closing.others')" :period="formatNumber(unfinished.length - 1, { locale })">
            <FirstFew v-slot="{ rows }" :rows="unfinished.slice(1)" :most="3">
              <ul class="others">
                <li v-for="row in rows" :key="row.id">
                  <p><router-link :to="open(row)">{{ name(row) }}</router-link><small v-for="line in about(row)" :key="line"><bdi>{{ line }}</bdi></small></p>
                  <p class="others__left">{{ leftOf(row) }}</p>
                  <p class="others__when">{{ isolateFigures(inOneLine([inLocale(row, 'status_label', locale), filingOf(row)], locale)) }}</p>
                </li>
              </ul>
            </FirstFew>
          </Tile>
          <Tile v-else-if="unfinished.length > 0 && signed.length > 0" hue="sky" :title="t('legal.closing.approved')"><p class="lead big">{{ formatNumber(signed.length, { locale }) }}</p></Tile>
        </Gripping>

        <!-- What is closed, period by period: its day under it, and only on the one that differs what waits or who else approved. -->
        <Tile v-if="signed.length > 0" :title="t('legal.closing.approved')" :period="formatNumber(signed.length, { locale })">
          <p v-if="byAll" class="signed__by">{{ t('legal.closing.approvedBy') }} <bdi>{{ byAll }}</bdi></p>
          <ul class="signed">
            <li v-for="row in shown" :key="row.id">
              <router-link :to="open(row)">
                <UiIcon :name="waits(row) ? 'pending' : 'done'" :size="20" class="signed__mark" :class="{ 'signed__mark--waits': waits(row) }" />
                <span>
                  <b>{{ name(row) }}</b>
                  <small v-for="line in about(row)" :key="line"><bdi>{{ line }}</bdi></small>
                  <small v-if="waits(row)" class="signed__waits">{{ waits(row) }}</small>
                  <small><span class="sr-only">{{ t('legal.closing.approvedOn') }}: </span><bdi>{{ formatDate(row.approved?.at, locale) }}</bdi><template v-if="!byAll">{{ locale === 'ar' ? '، ' : ', ' }}<bdi>{{ approvedBy(row) }}</bdi></template></small>
                </span>
              </router-link>
            </li>
          </ul>
          <div v-if="shown.length < signed.length" class="rest">
            <UiButton variant="ghost" size="sm" @click="every = true">{{ t('legal.closing.showAll', { n: formatNumber(signed.length, { locale }) }) }}</UiButton>
          </div>
        </Tile>
        <p v-if="meta.total > periods.length" class="note">{{ t('legal.closing.older', { n: formatNumber(periods.length, { locale }) }) }}</p>
      </template>

      <p class="note">{{ meta.disclaimer?.[locale] ?? meta.disclaimer?.en }}</p>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.lead { margin: 0; font-size: var(--type-6); line-height: var(--leading-tight); }
.lead small { font-size: var(--type-3); font-weight: var(--weight-word); }
.lead--words { font-size: var(--type-5); }
.says { margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.says strong { font-weight: var(--weight-name); }
.push { margin-block-start: auto; padding-block-start: var(--space-5); }
.first { margin: 0; font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.first a, .others a { color: inherit; text-decoration: none; }
.first a:hover, .others a:hover { text-decoration: underline; text-underline-offset: 4px; }
.others { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.others p { margin: 0; line-height: var(--leading-body); }
.others p:first-child { font-size: var(--type-3); font-weight: var(--weight-name); }
.others small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.others__left { font-size: var(--type-2); }
.others__when { font-size: var(--type-1); color: var(--text-2); }
.signed { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr)); gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; }
.signed a { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-3); min-block-size: 44px; padding-block: var(--space-2); color: inherit; text-decoration: none; }
.signed a:hover b { text-decoration: underline; text-underline-offset: 4px; }
.signed b { display: block; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.signed small { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.signed__by { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.signed__mark { margin-block-start: var(--space-1); color: var(--good); }
.signed__mark--waits, .signed .signed__waits { color: var(--watch); }
.rest { padding-block-start: var(--space-2); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (max-width: 1000px) { .lead:not(.lead--words) { font-size: var(--type-5); } }
</style>
