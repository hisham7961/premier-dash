<script setup>
/* Whether the benchmark knows a better model for a kind of work. It proposes, and a person puts it first or does not. */
import { computed, ref } from 'vue';
import ActDialog from '../../legal/ActDialog.vue';
import DataTable from '../../DataTable.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { api } from '../../../api/client.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const ui = useUiStore();
const { busy, refusals, run, forget } = useAct();
const advice = useResource((signal) => api.get('/ai/profiles/advice', { signal }), { immediate: true });

const say = (key, words) => t(`strategy.spend.advice.${key}`, words);
const columns = computed(() => ['work', 'now', 'proposed', 'why'].map((key) => ({ key, label: say(key) })).concat([{ key: 'act', label: '' }]));
const right = (side) => (side?.quality?.share ? say('right', { share: formatNumber(side.quality.share, { locale: locale.value, decimals: 1 }), answers: formatNumber(side.answers, { locale: locale.value }) }) : null);
const told = (side) => (side ? [inLocale(side, 'name', locale.value), right(side), side.measured_on && say('measuredOn', { date: formatDate(side.measured_on, locale.value) })] : null);
const rows = computed(() => (advice.data.value?.data ?? []).map((one) => ({
    id: one.profile.id, work: inLocale(one.profile, 'name', locale.value),
    now: told(one.now), proposed: told(one.proposed),
    why: one.better_in.length > 0 ? formatList(one.better_in.map((key) => say(`better_in.${key}`)), locale.value) : inLocale(one, 'said', locale.value),
    model: one.proposed?.id ?? null,
})));

const accepting = ref(null);
function ask(row) {
    forget();
    accepting.value = row;
}
async function accept() {
    const { id, model } = accepting.value;
    if (!await run(() => api.post(`/ai/profiles/${id}/advice`, { model_id: model }))) return;
    accepting.value = null;
    ui.toast(say('accepted'));
    await advice.load();
}
</script>

<template>
  <PageSection framed :title="say('title')" :subtitle="say('note')">
    <ResourceState :resource="advice">
      <DataTable :columns="columns" :rows="rows" :state="rows.length === 0 ? 'empty' : 'ready'">
        <template v-for="side in ['now', 'proposed']" :key="side" #[`cell-${side}`]="{ row }">
          <template v-if="row[side]"><bdi>{{ row[side][0] }}</bdi><small v-for="line in row[side].slice(1).filter(Boolean)" :key="line" class="right">{{ line }}</small></template>
        </template>
        <template #cell-act="{ row }"><UiButton v-if="row.model" size="sm" @click="ask(row)">{{ say('accept') }}</UiButton></template>
      </DataTable>
    </ResourceState>
    <ActDialog
      v-if="accepting" open :title="say('acceptTitle', { model: asWritten(accepting.proposed[0]) })" :body="say('acceptBody')" :action="say('accept')" :busy="busy" :refusals="refusals"
      @close="accepting = null" @done="accept"
    />
  </PageSection>
</template>

<style scoped>
.right { display: block; color: var(--text-muted); font-size: var(--type-0); }
</style>
