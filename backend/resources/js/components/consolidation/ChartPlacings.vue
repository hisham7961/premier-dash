<script setup>
/*
 * Where the accounts of one company stand among those of the group.
 *
 * On a draft the places chosen are saved together, so that a hundred accounts are one request and one
 * entry in the audit log. They are kept while another company is looked at.
 */
import { computed, ref, useId, watch } from 'vue';
import DataTable from '../DataTable.vue';
import FilterBar from '../legal/FilterBar.vue';
import PageSection from '../PageSection.vue';
import RefusalNote from '../legal/RefusalNote.vue';
import ResourceState from '../ResourceState.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiSelect from '../UiSelect.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { said, standsWith } from '../../lib/consolidation.js';
import { formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { useAct } from '../../composables/useAct.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useGroup } from '../../composables/useGroup.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const props = defineProps({
    paper: { type: Object, required: true },
    editable: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const { id: group } = useGroup();
const field = useId();
const { filters, set } = useAddressFilters(['company_id', 'only']);
const { busy, refusals, run } = useAct();

const word = (key, params) => t(`consolidation.placings.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

/** The company asked for, or the first that had something left to place when the page was opened. */
const first = (props.paper.companies.find((one) => one.not_placed > 0) ?? props.paper.companies[0])?.company.id;
const company = computed(() => {
    const of = (id) => props.paper.companies.find((one) => String(one.company.id) === String(id))?.company ?? null;

    return of(filters.value.company_id) ?? of(first);
});
const companies = computed(() => props.paper.companies.map((one) => ({
    value: one.company.id,
    label: word('ofCompany', { company: asWritten(one.company.name), placed: number(one.placed), n: number(one.accounts) }),
})));
const shows = computed(() => ['', 'not_placed'].map((value) => ({ value, label: word(value ? 'onlyNotPlaced' : 'everyAccount') })));

const listed = useResource((signal) => api.accounts(group.value, props.paper.id, { company_id: company.value.id, only: filters.value.only || undefined }, signal));
/** What was chosen and is not saved yet, by company and account: `{ company_id, account_odoo_id, account_code }`. */
const chosen = ref({});
const words = ref('');
const most = ref(100);

watch([() => company.value?.id, () => filters.value.only], ([of]) => {
    most.value = 100;
    listed.clear();
    if (of) listed.load();
}, { immediate: true });

// What was saved here, or an account of the group that was changed or removed above.
watch(() => props.paper, () => listed.load());

const found = computed(() => {
    const looked = words.value.trim().toLocaleLowerCase();
    const rows = (listed.data.value?.data ?? []).map((row) => ({ ...row, id: row.account_odoo_id }));

    return looked === '' ? rows : rows.filter(({ code, name }) => `${code ?? ''} ${name ?? ''}`.toLocaleLowerCase().includes(looked));
});
const rows = computed(() => found.value.slice(0, most.value));
const changes = computed(() => Object.keys(chosen.value).length);

const mayStandOn = (row) => props.paper.accounts.filter((account) => standsWith(row.class?.code, account.class.code)).map((account) => ({ value: account.code, label: `${account.code} ${inLocale(account, 'name', locale.value)}` }));
const isPlaceable = (row) => Boolean(row.class) && !row.is_beside;
const keyOf = (row) => `${company.value.id}:${row.account_odoo_id}`;
const placeOf = (row) => {
    const change = chosen.value[keyOf(row)];

    return (change ? change.account_code : row.placed_on?.code) ?? '';
};

function choose(row, code) {
    const { [keyOf(row)]: _, ...others } = chosen.value;
    const isAsItWas = code === (row.placed_on?.code ?? '');

    chosen.value = isAsItWas ? others : { ...others, [keyOf(row)]: { company_id: company.value.id, account_odoo_id: row.account_odoo_id, account_code: code || null } };
}

async function save() {
    let answer = null;
    const isDone = await run(async () => {
        answer = await api.place(group.value, props.paper.id, Object.values(chosen.value));
    });
    if (!isDone) return;

    chosen.value = {};
    useUiStore().toast(word('saved'), 'success');
    emit('changed', answer);
}

const columns = computed(() => [
    { key: 'code', label: word('code'), mono: true, nowrap: true },
    { key: 'name', label: word('account'), primary: true },
    { key: 'type', label: word('type') },
    { key: 'placed_on', label: word('place') },
]);
</script>

<template>
  <PageSection v-if="company" :title="word('title')" :subtitle="word('body')">
    <div class="placings">
      <FilterBar>
        <UiField :label="word('company')" :for-id="`${field}-company`"><UiSelect :id="`${field}-company`" :model-value="company.id" :options="companies" @update:model-value="set({ company_id: $event })" /></UiField>
        <UiField :label="word('show')" :for-id="`${field}-only`"><UiSelect :id="`${field}-only`" :model-value="filters.only" :options="shows" @update:model-value="set({ only: $event })" /></UiField>
        <UiField :label="word('search')" :for-id="`${field}-words`"><UiInput :id="`${field}-words`" v-model="words" dir="auto" /></UiField>
      </FilterBar>

      <ResourceState :resource="listed" :rows="6">
        <div class="framed">
          <DataTable :columns="columns" :rows="rows" :empty-text="word(words.trim() ? 'noneFound' : filters.only ? 'allPlaced' : 'none')">
            <template #cell-type="{ value }">{{ said(value, locale) ?? word('noType') }}</template>
            <template #cell-placed_on="{ row }">
              <span v-if="row.is_beside" class="aside">{{ word('beside') }}</span>
              <span v-else-if="!row.class" class="aside">{{ word('cannot') }}</span>
              <UiSelect
                v-else-if="editable && isPlaceable(row)"
                :model-value="placeOf(row)"
                :options="mayStandOn(row)"
                :placeholder="word('nowhere')"
                :aria-label="word('placeOf', { account: row.name })"
                :class="{ changed: keyOf(row) in chosen }"
                @update:model-value="choose(row, $event)"
              />
              <bdi v-else-if="row.placed_on">{{ row.placed_on.code }} {{ inLocale(row.placed_on, 'name', locale) }}</bdi>
              <span v-else class="open">{{ word('nowhere') }}</span>
            </template>
          </DataTable>
        </div>
        <p v-if="found.length > rows.length" class="more">
          <span>{{ isolateFigures(word('shown', { n: number(rows.length), all: number(found.length) })) }}</span>
          <UiButton size="sm" @click="most += 100">{{ word('more') }}</UiButton>
        </p>
      </ResourceState>

      <RefusalNote :reasons="refusals" />
      <div v-if="changes > 0" class="unsaved" role="status">
        <p>{{ isolateFigures(tn('consolidation.placings.unsaved', changes, { n: number(changes) })) }}</p>
        <UiButton size="sm" variant="ghost" :disabled="busy" @click="chosen = {}">{{ word('undo') }}</UiButton>
        <UiButton size="sm" variant="primary" :loading="busy" @click="save">{{ word('save') }}</UiButton>
      </div>
    </div>
  </PageSection>
</template>

<style scoped>
.placings { display: grid; gap: var(--space-3); }
.aside { font-size: var(--type-1); color: var(--text-muted); }
.open { font-weight: 500; color: var(--warning-text); }
.changed { border-color: var(--brand-500); }
.more { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
/* What is not saved stays in sight while the list is worked through. */
.unsaved {
    position: sticky;
    inset-block-end: 12px;
    z-index: 1;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
    padding: var(--space-3) var(--space-4);
    background: var(--surface);
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-md);
}
.unsaved p { flex: 1 1 12rem; margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
