<script setup>
/*
 * Documents between two companies of the group that stand beside nothing: a sale nobody recorded as
 * bought, or a bill for a sale nobody recorded. Two that belong together are put together by hand,
 * and are still checked like any other pair. Only two that are with each other's company belong
 * together, and where the contact may be one of several companies the list says which.
 */
import { computed, ref, watch } from 'vue';
import OpenableName from '../OpenableName.vue';
import AmountCell from './AmountCell.vue';
import DataTable from '../DataTable.vue';
import RefusalNote from '../legal/RefusalNote.vue';
import ResourceState from '../ResourceState.vue';
import UiButton from '../UiButton.vue';
import { isolateFigures } from '../figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { areWithEachOther, said } from '../../lib/consolidation.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatChoice, formatDate, formatNumber } from '../../lib/format.js';
import { refusalsOf } from '../../lib/refusals.js';
import { useAct } from '../../composables/useAct.js';
import { useGroup } from '../../composables/useGroup.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const props = defineProps({
    /** `{ from, to }`: the days looked at, which this list always needs. */
    span: { type: Object, required: true },
    /** Only what one company sold or bought, by its id as text; empty for every one. */
    company: { type: String, default: '' },
});
const emit = defineEmits(['paired']);

const { t, locale } = useI18n();
const { id, group, may } = useGroup();
const { busy, refusals, run, forget } = useAct();
const word = (key, params) => t(`consolidation.alone.${key}`, params);

const listed = useResource((signal) => api.alone(id.value, props.span, signal));
const ticked = ref([]);
watch(() => [props.span.from, props.span.to], () => {
    ticked.value = [];
    forget();
    listed.load();
}, { immediate: true });

/** A span the server does not take, in its own words. */
const isRefused = computed(() => listed.error.value?.status === 422);

const pairs = computed(() => may.value.prepare && !group.value.archived_at);
const rows = computed(() => (listed.data.value?.data ?? []).filter((one) => props.company === '' || [one.company, one.with, ...one.may_be].some((company) => String(company?.id) === props.company)));
const isSale = ({ kind }) => kind.code.startsWith('out_');
const chosen = computed(() => rows.value.filter((one) => ticked.value.includes(one.id)));
const sold = computed(() => chosen.value.filter(isSale));
const bought = computed(() => chosen.value.filter((one) => !isSale(one)));
const isOneOfEach = computed(() => sold.value.length === 1 && bought.value.length === 1);
const isPair = computed(() => isOneOfEach.value && areWithEachOther(sold.value[0], bought.value[0]));

const tick = (one, on) => { ticked.value = on ? [...ticked.value, one.id] : ticked.value.filter((id) => id !== one.id); };

async function put() {
    const isDone = await run(() => api.pair(id.value, { sold_id: sold.value[0].id, bought_id: bought.value[0].id }));
    if (!isDone) return;

    useUiStore().toast(word('done'), 'success');
    emit('paired');
}

const columns = computed(() => [
    ...(pairs.value ? [{ key: 'tick', label: word('choose'), width: '64px' }] : []),
    { key: 'name', label: word('document'), primary: true },
    { key: 'company', label: word('company') },
    { key: 'with', label: word('with') },
    { key: 'on', label: word('on'), nowrap: true },
    { key: 'untaxed', label: word('amount'), numeric: true },
]);
</script>

<template>
  <RefusalNote v-if="isRefused" :reasons="refusalsOf(listed.error.value, t, locale)" />
  <ResourceState v-else :resource="listed" :rows="6">
    <div class="alone">
      <div class="framed">
        <DataTable :columns="columns" :rows="rows" :empty-text="word('none')">
          <template #cell-tick="{ row }"><input type="checkbox" class="tick" :checked="ticked.includes(row.id)" :aria-label="word('chooseOne', { name: row.name ?? '' })" @change="tick(row, $event.target.checked)" /></template>
          <template #cell-name="{ row }">
            <OpenableName :to="{ name: 'invoice', params: { id: row.id } }" class="open"><bdi>{{ row.name ?? t('consolidation.matches.noNumber') }}</bdi></OpenableName>
            <span class="aside">{{ said(row.kind, locale) }}</span>
            <span v-if="row.reference" class="aside">{{ t('consolidation.matches.reference') }} <bdi>{{ row.reference }}</bdi></span>
          </template>
          <template #cell-company="{ value }"><bdi>{{ value?.name }}</bdi></template>
          <template #cell-with="{ row }">
            <bdi v-if="row.with">{{ row.with.name }}</bdi>
            <template v-else-if="row.may_be.length > 0">
              <span class="unsettled">{{ word('mayBe', { companies: formatChoice(row.may_be.map(({ name }) => asWritten(name)), locale) }) }}</span>
              <span v-if="row.partner" class="aside">{{ t('consolidation.matches.contact') }} <bdi>{{ row.partner }}</bdi></span>
            </template>
          </template>
          <template #cell-on="{ value }"><span class="figures">{{ formatDate(value, locale) }}</span></template>
          <template #cell-untaxed="{ value }"><AmountCell :metric="value" /></template>
        </DataTable>
      </div>
      <p v-if="listed.data.value.meta.more" class="note">{{ isolateFigures(word('more', { n: formatNumber(listed.data.value.meta.most, { locale }) })) }}</p>
      <RefusalNote :reasons="refusals" />
      <div v-if="ticked.length > 0" class="hand" role="status">
        <p>{{ word(isPair ? 'ready' : isOneOfEach ? 'notWithEachOther' : 'needsTwo') }}</p>
        <UiButton size="sm" variant="ghost" :disabled="busy" @click="ticked = []">{{ word('undo') }}</UiButton>
        <UiButton size="sm" variant="primary" :disabled="!isPair" :loading="busy" @click="put">{{ word('put') }}</UiButton>
      </div>
    </div>
  </ResourceState>
</template>

<style scoped>
.alone { display: grid; gap: var(--space-3); }
.tick { width: 18px; height: 18px; accent-color: var(--brand-500); }
.open { font-weight: 500; color: var(--brand-ink); text-decoration: none; }
.open:hover { text-decoration: underline; }
.aside { display: block; font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
.unsettled { color: var(--warning-text); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.hand {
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
.hand p { flex: 1 1 12rem; margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
