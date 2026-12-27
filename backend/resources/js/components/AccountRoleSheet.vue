<script setup>
/*
 * Which accounts are the owners', the lenders', next year's income and the warehouse's.
 *
 * Odoo has no type for any of these, so nothing is discovered and nothing is suggested from a name.
 * An account has a role once somebody gives it one, and the checks that need it wait until then.
 */
import { computed, ref, watch } from 'vue';
import ClosedAccounts from './legal/entity/ClosedAccounts.vue';
import DataTable from './DataTable.vue';
import ExplainNotes from './ExplainNotes.vue';
import PageSection from './PageSection.vue';
import LegalDialog from './legal/LegalDialog.vue';
import RefusalNote from './legal/RefusalNote.vue';
import ResourceState from './ResourceState.vue';
import UiSelect from './UiSelect.vue';
import { classification } from '../api/endpoints.js';
import { isolateFigures } from './figureText.js';
import { useAct } from '../composables/useAct.js';
import { useDialog } from '../composables/useDialog.js';
import { useResource } from '../composables/useResource.js';
import { useI18n } from '../i18n/index.js';
import { formatNumber } from '../lib/format.js';
import { useUiStore } from '../stores/ui.js';

const props = defineProps({
    /** The company whose accounts these are. Null is the first of those chosen at the top. */
    companyId: { type: Number, default: null },
    mayChange: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const ui = useUiStore();
const act = useAct();

const sheet = useResource((signal) => classification.roles(props.companyId === null ? {} : { company_id: props.companyId }, signal), { immediate: true });
const dialog = useDialog(() => sheet.load());
watch(() => props.companyId, () => sheet.load());

const data = computed(() => sheet.data.value?.data ?? null);
const meta = computed(() => sheet.data.value?.meta ?? null);
const inLanguage = (row, key) => (locale.value === 'ar' ? row[`${key}_ar`] : row[key]) ?? row[key];
const number = (value) => formatNumber(value, { locale: locale.value });

const columns = computed(() => [
    { key: 'code', label: t('accounts.roles.code'), mono: true, nowrap: true },
    { key: 'name', label: t('accounts.roles.account'), primary: true },
    { key: 'group', label: t('accounts.roles.where') },
    { key: 'role', label: t('accounts.roles.role') },
]);

/** Only what can sit in this part of the chart. The server refuses the others. */
const choices = (account) => [
    { value: '', label: t('accounts.roles.none') },
    ...meta.value.roles.filter((role) => role.groups.includes(account.group)).map((role) => ({ value: role.id, label: inLanguage(role, 'label') })),
];

const saving = ref(null);

async function give(account, role) {
    if ((account.role ?? '') === role) return;

    saving.value = account.account_id;
    if (await act.run(() => classification.giveRole(account.account_id, { role: role === '' ? null : role }))) {
        ui.toast(t(role === '' ? 'accounts.roles.takenBack' : 'accounts.roles.saved'), 'success');
    }
    await sheet.load();
    saving.value = null;
}
</script>

<template>
  <ResourceState :resource="sheet" :rows="6">
    <PageSection
      v-if="data.company_id !== null || !data.books_kept_here?.length"
      :title="data.company_name"
      :subtitle="isolateFigures(t('accounts.roles.named', { n: number(meta.named), total: number(data.accounts.length) }))"
      framed
    >
      <RefusalNote :reasons="act.refusals.value" />
      <DataTable :columns="columns" :rows="data.accounts" row-key="account_id" :empty-text="t('accounts.roles.empty')">
        <template #cell-group="{ row }">{{ t(`accounts.roles.group.${row.group}`) }}</template>
        <template #cell-role="{ row }">
          <UiSelect
            :model-value="row.role ?? ''"
            :options="choices(row)"
            :disabled="!mayChange || saving !== null"
            :aria-label="t('accounts.roles.of', { account: row.name })"
            @update:model-value="(role) => give(row, role)"
          />
        </template>
      </DataTable>
    </PageSection>

    <!-- An account of books kept here has no role: it is marked by itself. -->
    <PageSection v-for="book in data.books_kept_here ?? []" :key="book.entity_id" :title="book.entity_name" :subtitle="t('accounts.roles.booksHere')">
      <ClosedAccounts :entity-id="book.entity_id" :closed="book.closed_accounts" :accounts="book.accounts" :dialog="dialog" />
    </PageSection>
    <LegalDialog :dialog="dialog" />

    <ExplainNotes :title="t('accounts.roles.meaning')" :notes="[locale === 'ar' ? meta.note_ar : meta.note]">
      <dl class="roles">
        <template v-for="role in meta.roles" :key="role.id">
          <dt>{{ inLanguage(role, 'label') }}</dt>
          <dd>
            {{ inLanguage(role, 'description') }}
            <template v-if="role.opens_with">{{ t('accounts.roles.opensWith', { right: inLanguage(role.opens_with, 'name') }) }}</template>
          </dd>
        </template>
      </dl>
    </ExplainNotes>
  </ResourceState>
</template>

<style scoped>
.roles { display: grid; grid-template-columns: minmax(8rem, auto) minmax(0, 1fr); gap: var(--space-2) var(--space-4); margin: 0; line-height: var(--leading-body); }
.roles dt { font-weight: 500; color: var(--text); }
.roles dd { margin: 0; }
@media (max-width: 640px) {
    .roles { grid-template-columns: minmax(0, 1fr); gap: 0; }
    .roles dd { margin-block-end: var(--space-2); }
}
</style>
