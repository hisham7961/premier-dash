<script setup>
/*
 * Which accounts are the owners', the lenders', next year's income and the warehouse's.
 *
 * Odoo has no type for any of these, so nothing is discovered and nothing is suggested from a name.
 * An account has a role once somebody gives it one, and the checks that need it wait until then.
 */
import { computed, ref, watch } from 'vue';
import ClosedAccounts from './legal/entity/ClosedAccounts.vue';
import FoldedPart from './legal/FoldedPart.vue';
import LegalDialog from './legal/LegalDialog.vue';
import RefusalNote from './legal/RefusalNote.vue';
import NoteLine from './ui/NoteLine.vue';
import ResourceState from './ResourceState.vue';
import Sheet from './layout/Sheet.vue';
import SheetPart from './layout/SheetPart.vue';
import UiSelect from './UiSelect.vue';
import { classification } from '../api/endpoints.js';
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

/* The part of the chart is said once over its accounts: it also decides which roles they can have. */
const parts = computed(() => [...new Set(data.value.accounts.map((account) => account.group))]
    .map((group) => ({ group, accounts: data.value.accounts.filter((account) => account.group === group) })));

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
    <Sheet
      v-if="data.company_id !== null || !data.books_kept_here?.length"
      :title="data.company_name"
      :notes="[t('accounts.roles.named', { n: number(meta.named), total: number(data.accounts.length) })]"
    >
      <SheetPart v-if="act.refusals.value?.length || !data.accounts.length">
        <RefusalNote :reasons="act.refusals.value" />
        <p v-if="!data.accounts.length" class="said">{{ t('accounts.roles.empty') }}</p>
      </SheetPart>
      <SheetPart v-for="part in parts" :key="part.group" :title="t(`accounts.roles.group.${part.group}`)" beside>
        <ul class="accounts">
          <li v-for="account in part.accounts" :key="account.account_id">
            <p class="accounts__is"><bdi class="accounts__code">{{ account.code }}</bdi> <bdi>{{ account.name }}</bdi></p>
            <UiSelect
              :model-value="account.role ?? ''"
              :options="choices(account)"
              :disabled="!mayChange || saving !== null"
              :aria-label="t('accounts.roles.of', { account: account.name })"
              @update:model-value="(role) => give(account, role)"
            />
          </li>
        </ul>
      </SheetPart>
    </Sheet>

    <!-- An account of books kept here has no role: it is marked by itself. -->
    <Sheet v-for="book in data.books_kept_here ?? []" :key="book.entity_id" :title="book.entity_name" :notes="[t('accounts.roles.booksHere')]">
      <SheetPart><ClosedAccounts :entity-id="book.entity_id" :closed="book.closed_accounts" :accounts="book.accounts" :dialog="dialog" /></SheetPart>
    </Sheet>
    <LegalDialog :dialog="dialog" />

    <FoldedPart :label="t('accounts.roles.meaning')" :says="number(meta.roles.length)">
      <dl class="roles">
        <template v-for="role in meta.roles" :key="role.id">
          <dt>{{ inLanguage(role, 'label') }}</dt>
          <dd>
            {{ inLanguage(role, 'description') }}
            <template v-if="role.opens_with">{{ t('accounts.roles.opensWith', { right: inLanguage(role.opens_with, 'name') }) }}</template>
          </dd>
        </template>
      </dl>
    </FoldedPart>
    <NoteLine :notes="[locale === 'ar' ? meta.note_ar : meta.note]" />
  </ResourceState>
</template>

<style scoped>
.said { margin: 0; color: var(--text-3); }
.accounts { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.accounts li { display: grid; gap: var(--space-1) var(--space-4); align-items: center; }
.accounts__is { min-width: 0; margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.accounts__code { margin-inline-end: var(--space-2); color: var(--text-3); font-variant-numeric: tabular-nums; }
@media (min-width: 700px) { .accounts li { grid-template-columns: minmax(0, 1fr) 16rem; } }
.roles { display: grid; grid-template-columns: minmax(8rem, auto) minmax(0, 1fr); gap: var(--space-2) var(--space-4); margin: 0; line-height: var(--leading-body); }
.roles dt { font-weight: 500; color: var(--text); }
.roles dd { margin: 0; }
@media (max-width: 640px) {
    .roles { grid-template-columns: minmax(0, 1fr); gap: 0; }
    .roles dd { margin-block-end: var(--space-2); }
}
</style>
