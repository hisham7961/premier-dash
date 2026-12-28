<script setup>
/*
 * The expense accounts Odoo gives no kind for: how much of what each company spent stands on them, and
 * what two people say they are for.
 *
 * Nothing here is worked out on the page. The share, the amounts and the days that may not be chosen are
 * the server's, and a kind counts from the approval on.
 */
import { computed, onMounted, watch } from 'vue';
import CompanyChip from '../components/CompanyChip.vue';
import LegalDialog from '../components/legal/LegalDialog.vue';
import MoneyText from '../components/MoneyText.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import PageSection from '../components/PageSection.vue';
import ResourceState from '../components/ResourceState.vue';
import RowList from '../components/legal/RowList.vue';
import StateBlock from '../components/StateBlock.vue';
import UiButton from '../components/UiButton.vue';
import UiCard from '../components/UiCard.vue';
import WaitingRequest from '../components/planning/WaitingRequest.vue';
import { asWritten, inLocale, saidIn } from '../lib/bilingual.js';
import { accountKinds as api } from '../api/endpoints.js';
import { formatDate } from '../lib/format.js';
import { useDialog } from '../composables/useDialog.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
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
    <PageHeader :title="t('accountKinds.title')" :subtitle="inLocale(sheet.data.value?.meta?.note, 'text', locale) ?? t('accountKinds.subtitle')" />

    <ResourceState :resource="sheet" :rows="4">
      <StateBlock v-if="accounts.length === 0 && parts.length === 0" state="empty" :title="t('accountKinds.none')" :body="t('accountKinds.noneBody')" />

      <template v-else>
        <UiCard padded>
          <ul class="cover">
            <li v-for="part in parts" :key="part.key">
              <CompanyChip :company-id="part.company.id" size="sm" />
              <MoneyText class="cover__amount" :value="part.unknown.amount" :currency="part.currency" :decimals="part.unknown.decimals" />
              <p>{{ part.postings === 0 ? t('accountKinds.allKnown') : part.share_percent === null ? tn('accountKinds.postings', part.postings) : t('accountKinds.share', { share: part.share_percent, postings: tn('accountKinds.postings', part.postings) }) }}</p>
              <p v-if="part.without_an_account > 0">{{ tn('accountKinds.withoutAccount', part.without_an_account) }}</p>
            </li>
          </ul>
        </UiCard>

        <PageSection v-for="group in [{ key: 'open', rows: open }, { key: 'settled', rows: settled }].filter(({ rows }) => rows.length > 0)" :key="group.key" :title="t(`accountKinds.${group.key}`)">
          <UiCard :padded="false">
            <article v-for="account in group.rows" :key="account.key" class="account">
              <header>
                <div>
                  <h3><bdi>{{ account.code }}</bdi> <bdi>{{ account.name }}</bdi></h3>
                  <CompanyChip v-if="isOfSeveral" :company-id="account.company_id" size="sm" />
                  <p v-if="account.postings > 0">{{ t('accountKinds.posted', { postings: tn('accountKinds.postings', account.postings), from: day(account.first_on), to: day(account.last_on) }) }}</p>
                  <p v-if="account.source_says !== null">{{ t('accountKinds.odooSays') }}</p>
                </div>
                <div v-if="account.amount" class="account__amount">
                  <MoneyText :value="account.amount.amount" :currency="account.currency" :decimals="account.amount.decimals" />
                  <p v-if="account.unknown > 0 && account.unknown < account.postings">
                    {{ t('accountKinds.ofWhichUnknown') }} <MoneyText :value="account.unknown_amount.amount" :currency="account.currency" :decimals="account.unknown_amount.decimals" />
                  </p>
                </div>
              </header>

              <RowList v-if="account.now.length > 0" bare :rows="account.now">
                <template #within="{ row }">
                  <WaitingRequest v-if="row.said.waiting" :waiting="row.said.waiting" :send="sendTo(account, row.said)" :dialog="dialog" @changed="sheet.load()" />
                </template>
              </RowList>

              <UiButton v-if="account.mayPropose" size="sm" :aria-label="t('accountKinds.proposeFor', { account: `${account.code} ${account.name}` })" @click="propose(account)">{{ t('accountKinds.propose') }}</UiButton>

              <details v-if="account.before.length > 0">
                <summary>{{ t('accountKinds.before', { n: account.before.length }) }}</summary>
                <RowList bare :rows="account.before" />
              </details>
            </article>
          </UiCard>
        </PageSection>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </PageBody>
</template>

<style scoped>
.cover { display: grid; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.cover li { display: grid; gap: var(--space-1); justify-items: start; }
.cover p, .account p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.cover__amount { font-size: var(--type-4); font-weight: 500; color: var(--text); }
.account { padding: var(--space-4) var(--space-4); }
.account + .account { border-block-start: 1px solid var(--border); }
.account > :deep(.rows) { margin-block-start: var(--space-2); }
.account header { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.account h3 { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.account__amount { font-size: var(--type-2); font-weight: 500; color: var(--text); text-align: end; }
.account__amount p { font-weight: 400; }
.account > :deep(button) { margin-block-start: var(--space-2); }
summary { width: fit-content; padding-block: var(--space-2); font-size: var(--type-1); color: var(--text-muted); cursor: pointer; }
</style>
