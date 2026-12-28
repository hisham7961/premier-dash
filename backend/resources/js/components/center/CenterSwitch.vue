<script setup>
/*
 * The switch of a center: for all of it, and for each company by itself, with who turned it, when and why.
 *
 * It is read while the center is off, because here is where it is turned on.
 */
import { computed, ref, useId } from 'vue';
import ActDialog from '../legal/ActDialog.vue';
import DataTable from '../DataTable.vue';
import PageSection from '../PageSection.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiTextArea from '../UiTextArea.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `{ is_on, since, by, reason, may, companies: [{ id, name, name_ar, is_on, is_paused, since, by, reason, may }] }`. Without a `may` whoever reads it may turn it. */
    now: { type: Object, required: true },
    /** `(company, body)`, with null for the whole center. */
    turn: { type: Function, required: true },
    /** Asks again for what is shown here, once it was turned. */
    reread: { type: Function, required: true },
    /** Keys of this center for what it says otherwise than every other, by the key that is replaced. */
    own: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const ui = useUiStore();
const reasonId = useId();
const mayTurn = ({ may }) => may?.includes('turn') ?? true;
const say = (key, called) => t(props.own[key] ?? `strategy.web.settings.${key}`, called);

const standing = computed(() => {
    const { is_on: isOn, since, by } = props.now;
    const said = { date: formatDate(since, locale.value), name: asWritten(by) };
    if (!since) return say('centerOff');
    if (isOn) return say(by ? 'centerOnBy' : 'centerOn', said);

    return say(by ? 'centerOffBy' : 'centerOffSince', said);
});

const columns = computed(() => ['company', 'state', 'since', 'by', 'because'].map((key) => ({ key, label: say(key), nothing: (row) => !row[key] })).concat([{ key: 'act', label: '' }]));
const rows = computed(() => props.now.companies.map((one) => ({
    ...one,
    company: inLocale(one, 'name', locale.value),
    since: one.since ? formatDate(one.since, locale.value) : null,
    because: one.reason,
    state: one.is_on ? (one.is_paused ? 'paused' : 'on') : 'off',
})));

/** What is about to be turned: `{ on, company }`, with no company for the whole center. */
const turning = ref(null);
const reason = ref('');
const { busy, refusals, run, forget } = useAct();

function ask(on, company = null) {
    forget();
    reason.value = '';
    turning.value = { on, company };
}

const asked = computed(() => {
    if (turning.value === null) return null;
    const { on, company } = turning.value;
    const way = on ? 'turnOn' : 'turnOff';

    return {
        title: company === null ? say(`${way}Title`) : say(`${way}For`, { company: asWritten(company.company) }),
        body: say(`${way}${company === null ? '' : 'For'}Body`),
        action: say(way),
    };
});

async function go() {
    const { on, company } = turning.value;
    const body = { on, reason: reason.value.trim() || null };
    if (!await run(() => props.turn(company, body))) return;
    turning.value = null;
    ui.toast(say(on ? 'turnedOn' : 'turnedOff'));
    // Which pages somebody has follows from it, here and in the menu.
    await Promise.all([props.reread(), auth.reread().catch(() => {})]);
}
</script>

<template>
  <PageSection :title="say('center')" :subtitle="say('centerNote')">
    <div class="whole">
      <StatusChip :tone="now.is_on ? 'positive' : 'neutral'" :label="say(now.is_on ? 'on' : 'off')" />
      <p class="whole__since">{{ standing }}</p>
      <UiButton v-if="mayTurn(now)" :variant="now.is_on ? 'secondary' : 'primary'" @click="ask(!now.is_on)">{{ say(now.is_on ? 'turnOff' : 'turnOn') }}</UiButton>
      <p v-if="now.reason" class="whole__why"><bdi>{{ now.reason }}</bdi></p>
    </div>
  </PageSection>

  <PageSection framed :title="say('companies')" :subtitle="say(now.is_on ? 'companiesNote' : 'waitsForCenter')">
    <DataTable :columns="columns" :rows="rows" :state="rows.length === 0 ? 'empty' : 'ready'" :empty-text="say('noCompany')">
      <template #cell-company="{ row }"><bdi>{{ row.company }}</bdi></template>
      <template #cell-state="{ row }"><StatusChip :tone="row.state === 'on' ? 'positive' : row.state === 'paused' ? 'warning' : 'neutral'" :label="say(row.state)" /></template>
      <template #cell-act="{ row }">
        <UiButton v-if="mayTurn(row) && (now.is_on || row.is_on)" class="turn" size="sm" @click="ask(!row.is_on, row)">{{ say(row.is_on ? 'turnOff' : 'turnOn') }}</UiButton>
      </template>
    </DataTable>
  </PageSection>

  <ActDialog
    v-if="asked" open :title="asked.title" :body="asked.body" :action="asked.action" :danger="!turning.on" :busy="busy" :refusals="refusals"
    @close="turning = null" @done="go"
  >
    <UiField :label="say('reason')" :hint="say('reasonHint')" :for-id="reasonId"><UiTextArea :id="reasonId" v-model="reason" /></UiField>
  </ActDialog>
</template>

<style scoped>
.turn { white-space: nowrap; }
.whole { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.whole__since { flex: 1 1 240px; margin: 0; color: var(--text-muted); font-size: var(--type-1); overflow-wrap: anywhere; }
/* What somebody wrote stands on a line of its own, in the direction it was written in. */
.whole__why { flex: 1 1 100%; margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
</style>
