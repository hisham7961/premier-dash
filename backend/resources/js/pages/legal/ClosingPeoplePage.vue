<script setup>
/*
 * Who may prepare, review and approve the closing of each company, and what an owner let somebody do
 * for a time.
 *
 * Nothing is worked out here: the server says who holds which part and how, and to whom this reader
 * may give one.
 */
import { computed, ref } from 'vue';
import ClosingTabs from '../../components/legal/closing/ClosingTabs.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import PartsOfPeople from '../../components/legal/closing/PartsOfPeople.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { admin, closing as api } from '../../api/endpoints.js';
import { inLocale } from '../../lib/bilingual.js';
import { personOption } from '../../lib/closing.js';
import { formatNumber } from '../../lib/format.js';
import { OWN_BOOKS } from '../../lib/legalEntities.js';
import { today } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { isOver, useCompanyGrants } from '../../composables/useCompanyGrants.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useI18n } from '../../i18n/index.js';

const PARTS = ['prepare', 'review', 'approve'];

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const word = (key, slots) => t(`legal.closing.people.${key}`, slots);

const list = useCompanyResource((signal) => api.people(signal));
const answer = computed(() => list.data.value?.data ?? { companies: [], delegations: [], may_give: [] });
const meta = computed(() => list.data.value?.meta ?? { parts: [], approvers_of_a_sensitive_decision: 2 });
const dialog = useDialog(() => list.load());

/* ── Whether there are enough ──────────────────────────────────────────────────────────── */

const companies = computed(() => answer.value.companies);
/** With those of a company that is not on Odoo, which the permission given for one company does not reach. */
const own = computed(() => (answer.value.own_books ?? []).map((row) => ({ ...row, id: `${OWN_BOOKS} ${row.id}`, name: inLocale(row, 'name', locale.value) })));
const books = computed(() => [...companies.value, ...own.value]);
const isShort = ({ approvers }) => approvers < meta.value.approvers_of_a_sensitive_decision;
const short = computed(() => books.value.filter(isShort));
const enough = computed(() => {
    if (books.value.length === 1) return tn('legal.closing.people.count', books.value[0].approvers);

    return short.value.length > 0 ? tn('legal.closing.people.short', short.value.length) : word('enough');
});

/** The company that is drawn: one that is short of approvers before the others. */
const picked = ref(null);
const one = computed(() => books.value.find(({ id }) => id === picked.value) ?? short.value[0] ?? books.value[0]);
const tooFew = (row) => (row.approvers === 0 ? word('none') : tn('legal.closing.people.tooFew', row.approvers));

/* ── What was given for a time ─────────────────────────────────────────────────────────── */

const { rowOf, takeBack } = useCompanyGrants();
const given = computed(() => answer.value.delegations.filter((grant) => !isOver(grant)).map((grant) => rowOf(grant, grant.person.name)));
const over = computed(() => answer.value.delegations.filter(isOver).map((grant) => rowOf(grant, grant.person.name)));

/* ── Giving ────────────────────────────────────────────────────────────────────────────── */

const offers = computed(() => answer.value.may_give);
const theirs = (person) => offers.value.find(({ id }) => String(id) === String(person))?.for ?? {};
const nameOf = (id) => companies.value.find((company) => company.id === id)?.name;
/** The companies this person can be given that part for. */
const companiesFor = ({ person, permission }) => (theirs(person)[permission] ?? []).map((id) => ({ value: id, label: nameOf(id) }));

const give = () => ({
    title: word('give'),
    action: word('giveAct'),
    body: word('giveBody'),
    said: word('said'),
    fields: [
        { key: 'person', type: 'choice', label: word('person'), options: offers.value.map(personOption), required: true, wide: true },
        {
            key: 'permission', type: 'choice', label: word('part'), required: true, wide: true,
            options: ({ person }) => meta.value.parts
                .filter(({ key }) => person === '' || theirs(person)[key])
                .map((part) => ({ value: part.key, label: inLocale(part, 'label', locale.value) })),
        },
        // One company is no choice.
        { key: 'company_ids', type: 'several', label: word('companies'), options: companiesFor, required: true, when: (values) => companiesFor(values).length > 1 },
        { key: 'from', type: 'date', label: word('from'), start: today(), required: true },
        { key: 'until', type: 'date', label: word('until'), required: true },
        { key: 'purpose', type: 'long', label: word('purpose'), hint: word('purposeHint'), required: true },
    ],
    send: ({ person, ...body }) => admin.giveForCompanies(person, { company_ids: companiesFor({ person, permission: body.permission }).map(({ value }) => value), ...body }),
});

const mayTakeBack = computed(() => auth.can('admin.manage_users'));
</script>

<template>
  <LegalPage :title="word('title')" :subtitle="word('subtitle')">
    <ClosingTabs />
    <ResourceState :resource="list" :rows="6">
      <NothingYet v-if="books.length === 0" :text="word('noCompany')" />
      <template v-else>
        <TileGrid>
          <Tile rank="lead" :wide="8" :tall="2" :title="word('lead')">
            <p class="enough big">{{ enough }}</p>
            <p class="says">{{ word('needs') }}</p>
            <!-- Every company by its name, the short of approvers marked: the one pressed is drawn. -->
            <div v-if="books.length > 1" class="books" role="group" :aria-label="word('byCompany')">
              <button v-for="row in books" :key="row.id" type="button" :aria-pressed="row.id === one.id" :class="{ 'is-short': isShort(row) }" @click="picked = row.id"><bdi>{{ row.name }}</bdi><template v-if="isShort(row)"><span class="sr-only">{{ ' ' }}{{ word('approve') }} {{ formatNumber(row.approvers, { locale }) }}</span><i aria-hidden="true" /></template></button>
            </div>
            <p v-if="isShort(one)" class="short">{{ tooFew(one) }}</p>
            <PartsOfPeople class="push" :holders="one.holders" :parts="PARTS" :is-short="isShort(one)" />
          </Tile>
          <Tile v-if="offers.length > 0" rank="signal" :wide="4" :title="word('give')">
            <p class="says">{{ word('giveBody') }}</p>
            <div class="push"><UiButton variant="primary" @click="dialog.ask(give())">{{ word('giveAct') }}</UiButton></div>
          </Tile>
          <Tile :wide="4" :title="word('given')">
            <NothingYet v-if="given.length === 0" :text="word('nothingGiven')" />
            <RowList v-else bare :rows="given">
              <template #acts="{ row: { grant } }">
                <UiButton v-if="mayTakeBack" variant="secondary" size="sm" @click="dialog.ask(takeBack(grant, grant.person))">{{ word('takeBack') }}</UiButton>
              </template>
            </RowList>
            <details v-if="over.length > 0" class="over">
              <summary>{{ tn('legal.closing.people.over', over.length) }}</summary>
              <RowList bare :rows="over" />
            </details>
            <NoteLine class="foot" :notes="[word('givenNote'), ...(own.length > 0 ? [word('notToOwn')] : [])]" />
          </Tile>
        </TileGrid>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.enough { margin: 0; font-size: var(--type-6); line-height: var(--leading-head); }
.says { max-inline-size: 70ch; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.books { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
.books button { display: flex; align-items: center; gap: var(--space-2); min-block-size: 44px; padding-inline: var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--control); color: var(--text); font: inherit; font-size: var(--type-1); cursor: pointer; }
.books button[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); font-weight: var(--weight-name); }
.books i { inline-size: 9px; block-size: 9px; border-radius: var(--corner-pill); background: var(--coral-hue); }
.short { margin: var(--space-3) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--critical); }
.push { margin-block-start: auto; padding-block-start: var(--space-4); }
.foot { margin-block-start: var(--space-3); }
.over { margin-block-start: var(--space-3); }
.over summary { inline-size: fit-content; margin-block-end: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); cursor: pointer; }
@media (max-width: 1000px) { .enough { font-size: var(--type-5); } }
</style>
