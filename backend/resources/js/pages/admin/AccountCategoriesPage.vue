<script setup>
/*
 * Which account means what — V3 §26 and §37.
 *
 * Odoo files every trading expense under one group called `expense` and every trading revenue
 * under one called `income`. Payroll, rent, marketing, product sales, commission: none of that
 * is in the mirror to be read, because the chart of accounts is where it lives and every company
 * numbers its own. So this screen is where a company says which of ITS accounts mean what, and
 * §26 is explicit that account numbers must not be hard-coded across companies.
 *
 * Two things make the screen more than a settings table, and both are on it:
 *
 * - A classification moves every expense and revenue figure in the product. The count of
 *   unclassified accounts is therefore the headline, not a footnote.
 * - One category — payroll — decides who may see the account at all. Changing an account to or
 *   from payroll moves a disclosure boundary, so the screen says so beside that option rather
 *   than leaving it as a surprise in the audit log.
 *
 * Nothing here is written to Odoo. The classification is Premier's own, which is the first
 * sentence of the note the API returns and the last line on the page.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AccountRoleSheet from '../../components/AccountRoleSheet.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import UiCard from '../../components/UiCard.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { classification } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const ui = useUiStore();

/*
 * The sides of the same mapping. `expenses` first: it is the one with a disclosure in it. `roles` is
 * the rest of the chart, which has its own sheet: those accounts have no category to fall back on.
 * The audit and the budget for legal costs send their reader here about the company they were reading.
 */
const SIDES = ['expenses', 'revenues', 'roles'];
const { query } = useRoute();
const side = ref(SIDES.includes(query.side) ? query.side : 'expenses');
const sideOptions = computed(() => SIDES.map((value) => ({ value, label: t(`accounts.side.${value}`) })));
const askedAbout = /^\d+$/.test(query.company ?? '') ? Number(query.company) : null;

const sheet = useResource(
    (signal) => (side.value === 'expenses' ? classification.expenses : classification.revenues)({ company_id: askedAbout }, signal),
    { immediate: side.value !== 'roles' },
);
watch(side, () => { if (side.value !== 'roles') sheet.load(); });

const data = computed(() => sheet.data.value?.data ?? null);
const meta = computed(() => sheet.data.value?.meta ?? null);
const accounts = computed(() => data.value?.accounts ?? []);
const categories = computed(() => meta.value?.categories ?? []);
const unclassified = computed(() => Number(meta.value?.unclassified ?? 0));

const canManage = computed(() => auth.can('admin.manage_settings'));
const saving = ref(null);
const discovering = ref(false);

const categoryName = (id) => {
    const found = categories.value.find((c) => c.id === id);
    if (!found) return String(id ?? '').replace(/_/g, ' ');

    return (locale.value === 'ar' ? found.label_ar : found.label) || found.label || id;
};
const categoryBody = (id) => {
    const found = categories.value.find((c) => c.id === id);
    if (!found) return null;

    return (locale.value === 'ar' ? found.description_ar : found.description) || found.description || null;
};

/*
 * A category that is a disclosure boundary is marked wherever it appears. The API says which:
 * `permission` is non-null on exactly those, so this is read from the server's own answer and
 * not from a list of names kept here.
 */
const isDisclosure = (id) => Boolean(categories.value.find((c) => c.id === id)?.permission);

const options = computed(() =>
    categories.value.map((row) => ({
        value: row.id,
        label: (locale.value === 'ar' ? row.label_ar : row.label) || row.label || row.id,
    })),
);

/* Accounts nobody has classified first: they are the work this page exists for. */
const ordered = computed(() =>
    [...accounts.value].sort((a, b) => {
        const left = a.source === 'unclassified' ? 0 : 1;
        const right = b.source === 'unclassified' ? 0 : 1;

        return left - right || String(a.code).localeCompare(String(b.code));
    }),
);

/* The three the server sends: `unclassified`, `discovered` from Odoo's own account type,
   and `manual` where somebody said so here. */
const SOURCE_TONE = { unclassified: 'warning', discovered: 'info', manual: 'positive' };

async function classify(account, category) {
    if (category === account.category) return;

    // Moving an account into or out of payroll changes who may see it. Said before it happens,
    // in a sentence that names the account, rather than reported afterwards.
    if (isDisclosure(category) || isDisclosure(account.category)) {
        const question = t('accounts.disclosureConfirm', { account: `${account.code} ${account.name}` });
        if (!window.confirm(question)) {
            // Put the select back where it was: the row is the server's answer, not the input.
            await sheet.load();

            return;
        }
    }

    saving.value = account.account_id;
    try {
        const call = side.value === 'expenses' ? classification.classifyExpense : classification.classifyRevenue;
        await call(account.account_id, { category });
        ui.toast(t('accounts.saved'), 'success');
        await sheet.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
        await sheet.load();
    } finally {
        saving.value = null;
    }
}

async function discover() {
    discovering.value = true;
    try {
        const call = side.value === 'expenses' ? classification.discoverExpenses : classification.discoverRevenues;
        const result = await call(askedAbout === null ? {} : { company_id: askedAbout });
        const added = Number(result?.data?.added ?? 0);
        const corrected = Number(result?.data?.corrected ?? 0);

        ui.toast(
            added || corrected ? t('accounts.discovered', { added, corrected }) : t('accounts.discoveredNothing'),
            added || corrected ? 'success' : 'info',
        );
        await sheet.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        discovering.value = false;
    }
}
</script>

<template>
    <PageBody>
        <PageHeader :title="t('accounts.title')" :subtitle="t('accounts.subtitle')">
            <template #actions>
                <UiButton v-if="canManage && side !== 'roles'" variant="ghost" :loading="discovering" @click="discover">
                    {{ t('accounts.discover') }}
                </UiButton>
            </template>
        </PageHeader>

        <SegmentedTabs v-model="side" :options="sideOptions" :aria-label="t('accounts.sideLabel')" />

        <AccountRoleSheet v-if="side === 'roles'" :company-id="askedAbout" :may-change="canManage" />

        <StateBlock v-else-if="sheet.state.value !== 'ready'" :state="sheet.state.value" :rows="5" @retry="sheet.load()" />

        <template v-else-if="data">
            <!-- Which company's chart of accounts this is. Two companies number their accounts
                 differently, so the name is not decoration. -->
            <p class="ledger">
                <span>{{ data.company_name }}</span>
                <span>{{ t('accounts.ofAccounts', { n: accounts.length }) }}</span>
            </p>

            <AlertBanner
                v-if="unclassified > 0"
                tone="warning"
                :title="t('accounts.unclassifiedTitle', { n: unclassified })"
                :body="t(`accounts.unclassifiedBody.${side}`)"
            />

            <ol class="rows">
                <li v-for="account in ordered" :key="account.account_id">
                    <UiCard padded>
                        <div class="row">
                            <div class="row__who">
                                <p class="row__code" dir="ltr">{{ account.code }}</p>
                                <p class="row__name" dir="auto">{{ account.name }}</p>
                                <StatusChip
                                    :tone="SOURCE_TONE[account.source] ?? 'neutral'"
                                    :label="t(`accounts.source.${account.source}`, {}, account.source)"
                                />
                            </div>

                            <div class="row__set">
                                <UiField :label="t('accounts.category')" :for-id="`cat-${account.account_id}`">
                                    <UiSelect
                                        :id="`cat-${account.account_id}`"
                                        :model-value="account.category"
                                        :options="options"
                                        :disabled="!canManage || saving === account.account_id"
                                        @update:model-value="(value) => classify(account, value)"
                                    />
                                </UiField>
                                <p v-if="categoryBody(account.category)" class="row__explain">
                                    {{ categoryBody(account.category) }}
                                </p>
                                <p v-if="isDisclosure(account.category)" class="row__disclosure">
                                    {{ t('accounts.disclosureNote') }}
                                </p>
                            </div>
                        </div>
                    </UiCard>
                </li>
            </ol>

            <StateBlock
                v-if="!accounts.length"
                state="empty"
                :title="t(`accounts.empty.${side}`)"
                :body="t('accounts.emptyBody')"
            />

            <!-- The category catalogue, so a reader choosing one can see what the others mean
                 without opening every select. -->
            <UiCard padded class="catalogue">
                <h2 class="t-label">{{ t('accounts.catalogue') }}</h2>
                <dl class="catalogue__rows">
                    <template v-for="row in categories" :key="row.id">
                        <dt>
                            {{ categoryName(row.id) }}
                            <StatusChip v-if="row.permission" tone="info" :label="t('accounts.restricted')" />
                        </dt>
                        <dd dir="auto">{{ categoryBody(row.id) }}</dd>
                    </template>
                </dl>
            </UiCard>

            <UiCard v-if="meta?.note" padded class="footnotes">
                <p dir="auto">{{ locale === 'ar' ? (meta.note_ar ?? meta.note) : meta.note }}</p>
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
.ledger {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-4);
    margin-block: var(--space-4) var(--space-3);
    color: var(--text-muted);
    font-size: var(--type-1);
}

.rows { list-style: none; margin: var(--space-3) 0 0; padding: 0; display: grid; gap: var(--space-2); }

.row {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-3) var(--space-5);
}
.row__who { min-width: 14rem; flex: 1 1 14rem; display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); }
.row__code {
    margin: 0;
    font-family: var(--font-mono);
    font-variant-numeric: tabular-nums;
    color: var(--text-muted);
    font-size: var(--type-1);
}
.row__name { margin: 0; font-weight: 500; flex: 1 1 8rem; }
.row__set { flex: 0 1 20rem; min-width: 14rem; }
.row__explain { margin-block: var(--space-2) 0; color: var(--text-subtle); font-size: var(--type-0); line-height: var(--leading-body); }
.row__disclosure {
    margin-block: var(--space-2) 0;
    color: var(--warning-text);
    font-size: var(--type-0);
    line-height: var(--leading-body);
}

.catalogue { margin-block-start: var(--space-4); }
.catalogue__rows {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: var(--space-2) var(--space-4);
    margin-block: var(--space-3) 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.catalogue__rows dt { font-weight: 500; display: flex; align-items: baseline; gap: var(--space-2); }
.catalogue__rows dd { margin: 0; color: var(--text-muted); }

.footnotes { margin-block-start: var(--space-4); }
.footnotes p { margin: 0; color: var(--text-muted); font-size: var(--type-1); }

@media (max-width: 640px) {
    .row__set { flex: 1 1 100%; }
}
</style>
