<script setup>
/*
 * The expense accounts Odoo gives no kind for: how much of what each company spent stands on them, and what two people say they are for.
 *
 * What is of no kind known leads, as the hatched end of everything that was spent. Under it the accounts are gone through one by one: down
 * one side the accounts, the one that waits for an answer first, and beside them the one that is read with what was said of it and the act
 * that is due.
 *
 * Nothing here is worked out on the page. The share, the amounts and the days that may not be chosen are
 * the server's, and a kind counts from the approval on.
 */
import { computed, onMounted, watch } from 'vue';
import CompanyChip from '../components/CompanyChip.vue';
import FigureText from '../components/ui/FigureText.vue';
import KindLead from '../components/accounts/KindLead.vue';
import ListAndReading from '../components/layout/ListAndReading.vue';
import LegalDialog from '../components/legal/LegalDialog.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import ResourceState from '../components/ResourceState.vue';
import RowList from '../components/legal/RowList.vue';
import RowLine from '../components/layout/RowLine.vue';
import Share from '../components/records/Share.vue';
import StateBlock from '../components/StateBlock.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import UiButton from '../components/UiButton.vue';
import WaitingRequest from '../components/planning/WaitingRequest.vue';
import PageComing from '../components/layout/PageComing.vue';
import { asWritten, inLocale, saidIn } from '../lib/bilingual.js';
import { accountKinds as api } from '../api/endpoints.js';
import { formatDate } from '../lib/format.js';
import { inView } from '../lib/share.js';
import { useDialog } from '../composables/useDialog.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { useInAddress } from '../composables/useInAddress.js';
import { useResource } from '../composables/useResource.js';

const { t, tn, locale } = useI18n();
const filters = useFilterStore();
const sheet = useResource((signal) => api.list(signal));
const dialog = useDialog(() => sheet.load());

onMounted(() => sheet.load());
watch(() => filters.companies, () => sheet.load());

const data = computed(() => sheet.data.value?.data ?? {});
const companies = computed(() => data.value.companies ?? []);
/** Whose account it is, where more than one company is in view. */
const isOfSeveral = computed(() => companies.value.length > 1);
const byId = computed(() => new Map(companies.value.map((one) => [one.id, one])));
const day = (on) => formatDate(on, locale.value);

/** Company by company and currency by currency. Two companies are never added together here. */
const parts = computed(() => companies.value.flatMap((company) => company.expenses
    .filter((one) => one.postings > 0 || Number(one.classified_here.amount) !== 0)
    .map((one) => ({ key: `${company.id}:${one.currency}`, company, ...one }))));

const TONES = { proposed: 'info', approved: 'positive', refused: 'danger', replaced: 'neutral', withdrawn: 'neutral' };

const daysOf = ({ valid_from: from, valid_to: to }) => (to
    ? t('accountKinds.days', { from: day(from), to: day(to) })
    : t('accountKinds.since', { from: day(from) }));

const saidRow = (said) => ({
    key: said.id,
    said,
    name: saidIn(said.kind, locale.value),
    about: [
        daysOf(said),
        said.decided_by && t(`accountKinds.by.${said.state.code}`, { who: asWritten(said.decided_by), asked: asWritten(said.proposed_by), when: day(said.decided_at) }, ''),
        saidIn(said.replaced_because, locale.value),
        said.state.code === 'approved' && !said.is_applied && t('accountKinds.beingApplied'),
        said.evidence && t('accountKinds.restsOn', { what: asWritten(said.evidence) }),
    ],
    quote: said.reason,
    state: saidIn(said.state, locale.value),
    tone: TONES[said.state.code],
});

const accounts = computed(() => (data.value.accounts ?? []).map((account) => {
    const rows = account.said.map(saidRow);
    const waits = account.said.find((one) => one.waiting);

    return {
        ...account,
        key: `${account.company_id}:${account.account_id}:${account.currency}`,
        now: rows.filter(({ said }) => ['proposed', 'approved'].includes(said.state.code)),
        before: rows.filter(({ said }) => !['proposed', 'approved'].includes(said.state.code)),
        mayPropose: byId.value.get(account.company_id)?.may_propose === true && !waits && account.source_says === null,
    };
}));
const isWaiting = (one) => one.said.some(({ waiting }) => waiting);
/** What waits for somebody's answer comes first, and then what nobody has said anything of. */
const open = computed(() => accounts.value.filter((one) => one.unknown > 0 || isWaiting(one)).sort((a, b) => isWaiting(b) - isWaiting(a)));
const settled = computed(() => accounts.value.filter((one) => !open.value.includes(one)));

/** Every account on one list, what is open before what is done, and the one that is read. */
const all = computed(() => [...open.value, ...settled.value]);
const chosen = useInAddress('open');
const nameOf = (account) => `${account.code} ${account.name}`.trim();
const amountOf = (account) => (account.unknown > 0 ? account.unknown_amount : account.amount) ?? null;
const size = computed(() => inView(all.value, (account) => amountOf(account)?.amount, ({ currency }) => currency));
/** What is not usual about an account: that it waits for an answer, or has its kind. That nobody has said anything is what the list is of. */
function standing(account) {
    const now = account.now[0];
    if (!now) return [];

    return [{ word: isWaiting(account) ? now.state : now.name, hue: isWaiting(account) ? 'amber' : 'teal', rests: !isWaiting(account) }];
}

/* An account without a kind that this reader may not give one: the piece that asks for it does not stand, so it is said here. */
const isLeftOpen = (account) => account.unknown > 0 && account.now.length === 0 && !account.mayPropose;
const sendTo = (account, said) => (how, body) => api[{ approved: 'approve', refused: 'refuse', withdrawn: 'withdraw' }[how]](account.company_id, said.id, body);

function propose(account) {
    const closed = byId.value.get(account.company_id)?.closed?.[0];
    // "Not known" takes an approved kind back, so it is offered where one stands.
    const kinds = (data.value.kinds ?? []).filter((kind) => !kind.takes_back || account.has_a_kind);

    dialog.ask({
        title: t('accountKinds.propose'),
        action: t('accountKinds.send'),
        body: `${account.code} ${account.name}`.trim(),
        fields: [
            {
                key: 'kind', type: 'choice', label: t('accountKinds.kind'), required: true, wide: true,
                options: kinds.map((kind) => ({ value: kind.code, label: saidIn(kind, locale.value) })),
                hint: kinds.map((kind) => `${saidIn(kind, locale.value)}: ${locale.value === 'ar' ? kind.means_ar : kind.means_en}`).join('\n'),
            },
            { key: 'valid_from', type: 'date', label: t('accountKinds.from'), required: true, start: account.open_from ?? '', hint: closed ? t('accountKinds.closedUntil', { on: day(closed.to) }) : t('accountKinds.firstPosted', { on: day(account.first_on) }) },
            { key: 'valid_to', type: 'date', label: t('accountKinds.to'), hint: t('accountKinds.toHint') },
            { key: 'reason', type: 'long', label: t('accountKinds.reason'), required: true },
            { key: 'evidence', type: 'long', label: t('accountKinds.evidence'), hint: t('accountKinds.evidenceHint') },
        ],
        send: (body) => api.propose(account.company_id, { account_id: account.account_id, ...body }),
    });
}
</script>

<template>
  <PageBody>
    <PageHeader :title="t('accountKinds.title')" :purpose="[t('accountKinds.subtitle'), inLocale(sheet.data.value?.meta?.note, 'text', locale)].filter(Boolean)" />

    <ResourceState :resource="sheet">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" @retry="again" /></template>
      <StateBlock v-if="accounts.length === 0 && parts.length === 0" state="empty" :title="t('accountKinds.none')" :body="t('accountKinds.noneBody')" />

      <template v-else>
        <TileGrid v-if="parts.length > 0">
          <KindLead v-for="(part, n) in parts" :key="part.key" :part="part" :rank="n === 0 ? 'lead' : null" :wide="parts.length === 1 || (n === 0 && parts.length % 2 === 1) ? 12 : 6" :named="isOfSeveral" />
        </TileGrid>

        <ListAndReading v-if="all.length > 0" v-model:chosen="chosen" :items="all" :label="t('accountKinds.title')" :key-of="(account) => account.key" :name-of="nameOf">
          <template #item="{ item }">
            <RowLine :name="item.name" :mark="item.code" :also="item.postings > 0 ? tn('accountKinds.postings', item.postings) : null" :standing="standing(item)" :figure-label="item.unknown > 0 ? t('accountKinds.unknownIs') : null">
              <Share v-if="amountOf(item)" :of="size(item)" hue="coral" :is-open="item.unknown > 0"><FigureText :value="amountOf(item).amount" :currency="item.currency" :decimals="amountOf(item).decimals" /></Share>
              <template v-if="isOfSeveral" #under><CompanyChip :company-id="item.company_id" size="sm" /></template>
            </RowLine>
          </template>
          <template #reading="{ item }">
            <TileGrid>
              <!-- Money that went out, on its colour: the black piece is the sum of all of them, above. -->
              <Tile hue="coral" :wide="12" :title="item.name" :period="item.code">
                <template v-if="isOfSeveral" #acts><CompanyChip :company-id="item.company_id" size="sm" /></template>
                <p v-if="item.amount" class="read big"><FigureText :value="item.amount.amount" :currency="item.currency" :decimals="item.amount.decimals" /></p>
                <p v-if="item.amount && item.unknown > 0 && item.unknown < item.postings" class="of">{{ t('accountKinds.ofWhichUnknown') }} <FigureText :value="item.unknown_amount.amount" :currency="item.currency" :decimals="item.unknown_amount.decimals" /></p>
                <template v-if="item.postings > 0 || item.source_says !== null || isLeftOpen(item)" #foot>
                  <p v-if="item.postings > 0" class="of">{{ t('accountKinds.posted', { postings: tn('accountKinds.postings', item.postings), from: day(item.first_on), to: day(item.last_on) }) }}</p>
                  <p v-if="isLeftOpen(item)" class="of">{{ t('accountKinds.open') }}</p>
                  <p v-if="item.source_says !== null" class="of">{{ t('accountKinds.odooSays') }}</p>
                </template>
              </Tile>

              <Tile v-for="row in item.now" :key="row.key" :rank="row.said.waiting ? 'signal' : null" :wide="12" :title="row.state">
                <p class="kind big">{{ row.name }}</p>
                <p v-for="line in row.about.filter(Boolean)" :key="line" class="of">{{ line }}</p>
                <blockquote v-if="row.quote" class="why"><bdi>{{ row.quote }}</bdi></blockquote>
                <template v-if="row.said.waiting" #foot><WaitingRequest :waiting="row.said.waiting" :send="sendTo(item, row.said)" :dialog="dialog" :about="[nameOf(item), row.name]" @changed="sheet.load()" /></template>
              </Tile>

              <Tile v-if="item.mayPropose" :rank="item.now.length === 0 ? 'signal' : null" :wide="12" :title="t(item.now.length === 0 ? 'accountKinds.open' : 'accountKinds.another')">
                <p class="of">{{ t('accountKinds.whatFollows') }}</p>
                <template #foot><UiButton :variant="item.now.length === 0 ? 'primary' : 'secondary'" :aria-label="t('accountKinds.proposeFor', { account: nameOf(item) })" @click="propose(item)">{{ t('accountKinds.propose') }}</UiButton></template>
              </Tile>

              <Tile v-if="item.before.length > 0" :wide="12" :title="t('accountKinds.before', { n: item.before.length })">
                <RowList bare :rows="item.before" />
              </Tile>
            </TileGrid>
          </template>
        </ListAndReading>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </PageBody>
</template>

<style scoped>
.of { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.read { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.kind { margin: 0 0 var(--space-2); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.why { margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.on-signal .of { color: inherit; }
@media (max-width: 640px) { .read { font-size: var(--type-5); } }
</style>
