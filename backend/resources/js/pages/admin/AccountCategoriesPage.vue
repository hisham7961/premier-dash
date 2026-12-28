<script setup>
/*
 * Which account means what, and which of them nobody has said it of yet.
 *
 * The accounts nobody has classified stand first and lead, because every figure by category is short by whatever they hold.
 * The others stand under the category they were given, so that "what is payroll here" is read in one place: a category says
 * once what it means and, where it decides who may see the account, that it does. A category without an account is folded.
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
import AskOnce from '../../components/legal/AskOnce.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Tile from '../../components/layout/Tile.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import { classification } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';

const { t, locale } = useI18n();
const { asked, ask, answer } = useAsk();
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

const byCode = (one, other) => String(one.code).localeCompare(String(other.code));
const open = computed(() => accounts.value.filter(({ source }) => source === 'unclassified').sort(byCode));
/** The rest under the category each was given, in the order the server names the categories. */
const groups = computed(() => {
    const given = accounts.value.filter(({ source }) => source !== 'unclassified').sort(byCode);
    const named = [...new Set([...categories.value.map(({ id }) => id), ...given.map(({ category }) => category)])];

    return named.map((id) => ({ id, accounts: given.filter(({ category }) => category === id) })).filter((group) => group.accounts.length > 0);
});
const unused = computed(() => categories.value.filter(({ id }) => !groups.value.some((group) => group.id === id)));

const n = (value) => formatNumber(value, { locale: locale.value });
const footnote = computed(() => (locale.value === 'ar' ? (meta.value?.note_ar ?? meta.value?.note) : meta.value?.note) ?? null);

async function classify(account, category) {
    if (category === account.category) return;

    // Moving an account into or out of payroll changes who may see it. Said before it happens,
    // in a sentence that names the account, rather than reported afterwards.
    if (isDisclosure(category) || isDisclosure(account.category)) {
        const yes = await ask({
            title: `${account.code} ${account.name}`,
            body: t('accounts.disclosureConfirm', { account: `${account.code} ${account.name}` }),
            action: t('accounts.move'),
            danger: true,
        });
        if (!yes) {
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
        <PageHeader :title="t('accounts.title')" />

        <div class="bar">
            <SegmentedTabs v-model="side" :options="sideOptions" :aria-label="t('accounts.sideLabel')" />
            <UiButton v-if="canManage && side !== 'roles'" :loading="discovering" @click="discover">{{ t('accounts.discover') }}</UiButton>
        </div>

        <AccountRoleSheet v-if="side === 'roles'" :company-id="askedAbout" :may-change="canManage" />

        <StateBlock v-else-if="sheet.state.value !== 'ready'" :state="sheet.state.value" :rows="5" @retry="sheet.load()" />

        <template v-else-if="data">
            <div class="first">
                <Tile v-if="unclassified > 0" rank="signal" :title="t('accounts.source.unclassified')" :wide="5">
                    <p class="lead"><bdi>{{ n(unclassified) }}</bdi></p>
                    <p>{{ t(`accounts.unclassifiedBody.${side}`) }}</p>
                </Tile>
                <!-- Whose chart of accounts this is. Two companies number their accounts differently, so the name is not decoration. -->
                <Tile :title="data.company_name" :wide="unclassified > 0 ? 7 : 12">
                    <p class="lead"><bdi>{{ n(accounts.length) }}</bdi><span class="lead__of">{{ t(`accounts.side.${side}`) }}</span></p>
                    <p v-if="footnote" class="quiet">{{ footnote }}</p>
                </Tile>
            </div>

            <StateBlock v-if="!accounts.length" state="empty" :title="t(`accounts.empty.${side}`)" :body="t('accounts.emptyBody')" />

            <Sheet v-else :title="t(`accounts.side.${side}`)">
                <SheetPart v-if="open.length" :title="t('accounts.source.unclassified')">
                    <ul class="rows">
                        <li v-for="account in open" :key="account.account_id">
                            <p class="rows__is"><bdi class="rows__code">{{ account.code }}</bdi> <bdi>{{ account.name }}</bdi></p>
                            <UiSelect
                                class="rows__set"
                                :aria-label="`${t('accounts.category')}: ${account.code} ${account.name}`"
                                :model-value="account.category"
                                :options="options"
                                :disabled="!canManage || saving === account.account_id"
                                @update:model-value="(value) => classify(account, value)"
                            />
                        </li>
                    </ul>
                </SheetPart>
                <SheetPart
                    v-for="group in groups"
                    :key="group.id"
                    :title="categoryName(group.id)"
                    :note="[categoryBody(group.id), isDisclosure(group.id) ? t('accounts.disclosureNote') : null].filter(Boolean).join(' ')"
                >
                    <ul class="rows">
                        <li v-for="account in group.accounts" :key="account.account_id">
                            <div class="rows__is">
                                <p><bdi class="rows__code">{{ account.code }}</bdi> <bdi>{{ account.name }}</bdi></p>
                                <p v-if="account.source === 'discovered'" class="quiet">{{ t('accounts.source.discovered') }}</p>
                            </div>
                            <UiSelect
                                class="rows__set"
                                :aria-label="`${t('accounts.category')}: ${account.code} ${account.name}`"
                                :model-value="account.category"
                                :options="options"
                                :disabled="!canManage || saving === account.account_id"
                                @update:model-value="(value) => classify(account, value)"
                            />
                        </li>
                    </ul>
                </SheetPart>
            </Sheet>

            <!-- What the others mean, so that one can be chosen without opening every list. -->
            <FoldedPart v-if="unused.length" :label="t('accounts.unused')" :says="n(unused.length)">
                <dl class="catalogue">
                    <template v-for="row in unused" :key="row.id">
                        <dt>{{ categoryName(row.id) }}</dt>
<<<<<<< HEAD
                        <dd>{{ categoryBody(row.id) }}{{ row.permission ? ` ${t('accounts.disclosureNote')}` : '' }}</dd>
=======
                        <dd>{{ categoryBody(row.id) }}<template v-if="row.permission">{{ ` ${t('accounts.disclosureNote')}` }}</template></dd>
>>>>>>> wt/da1
                    </template>
                </dl>
            </FoldedPart>
        </template>
        <AskOnce :asked="asked" @answer="answer" />
    </PageBody>
</template>

<style scoped>
.bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); }
.first { display: grid; gap: var(--space-4); }
@media (min-width: 1100px) { .first { grid-template-columns: repeat(12, minmax(0, 1fr)); } }
.first p { margin: 0; line-height: var(--leading-body); }
.first .lead { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); font-size: var(--type-6); font-weight: 500; line-height: var(--leading-tight); }
.lead__of { font-size: var(--type-3); font-weight: 400; color: var(--text-3); }
.quiet { font-size: var(--type-1); color: var(--text-3); }
.rows { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.rows li { display: grid; gap: var(--space-1) var(--space-4); align-items: center; }
.rows p { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.rows__is { min-width: 0; }
.rows__code { color: var(--text-3); font-variant-numeric: tabular-nums; margin-inline-end: var(--space-2); }
@media (min-width: 700px) { .rows li { grid-template-columns: minmax(0, 1fr) 16rem; } }
.catalogue { display: grid; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.catalogue dt { font-weight: 500; }
.catalogue dd { margin: 0 0 var(--space-2); color: var(--text-3); }
@media (min-width: 700px) { .catalogue { grid-template-columns: 14rem minmax(0, 1fr); } }
</style>
