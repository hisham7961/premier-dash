<script setup>
/*
 * The switch of a center: for all of it, and for each company by itself, with who turned it, when and why.
 *
 * It is read while the center is off, because here is where it is turned on.
 *
 * Where nearly every company stands the same way, that reading is said once over the table rather than printed, in
 * colour, against each of them: a chip beside a company then means that this company is not like the rest.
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
import { isUsual, sameForAll } from '../../lib/sameForAll.js';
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

const rows = computed(() => props.now.companies.map((one) => ({
    ...one,
    company: inLocale(one, 'name', locale.value),
    since: one.since ? formatDate(one.since, locale.value) : null,
    because: one.reason,
    state: one.is_on ? (one.is_paused ? 'paused' : 'on') : 'off',
})));

/* The same reckoning the registers make over a column, made here over how each company stands. */
const ALL = computed(() => ['company', 'state', 'since', 'by', 'because'].map((key) => ({ key, label: say(key) })).concat([{ key: 'act', label: '' }]));
const grid = computed(() => sameForAll(ALL.value, rows.value, {
    of: (row, key) => (key === 'state' ? say(row.state) : null),
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const everySame = computed(() => !grid.value.columns.some(({ key }) => key === 'state'));
const isQuiet = (row) => everySame.value || isUsual(say(row.state), grid.value.usual.state);
const columns = computed(() => ALL.value.map((one) => ({ ...one, nothing: (row) => (one.key === 'state' ? isQuiet(row) : !row[one.key]) })));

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
      <div class="whole__stands">
      <StatusChip :tone="now.is_on ? 'positive' : 'neutral'" :label="say(now.is_on ? 'on' : 'off')" />
      <p class="whole__since">{{ standing }}</p>
      <p v-if="now.reason" class="whole__why"><bdi>{{ now.reason }}</bdi></p>
      </div>
      <UiButton v-if="mayTurn(now)" :variant="now.is_on ? 'secondary' : 'primary'" @click="ask(!now.is_on)">{{ say(now.is_on ? 'turnOff' : 'turnOn') }}</UiButton>
    </div>
  </PageSection>

  <PageSection framed :title="say('companies')" :subtitle="say(now.is_on ? 'companiesNote' : 'waitsForCenter')">
    <!-- How nearly every company stands, said once over them. -->
    <p v-for="line in grid.forAll" :key="line" class="said">{{ line }}</p>
    <DataTable :columns="columns" :rows="rows" :state="rows.length === 0 ? 'empty' : 'ready'" :empty-text="say('noCompany')">
      <template #cell-company="{ row }"><bdi>{{ row.company }}</bdi></template>
      <!-- Where a company stands as the line above says, it is read out and not printed. -->
      <template #cell-state="{ row }">
        <span v-if="isQuiet(row)" class="asUsual">{{ say(row.state) }}</span>
        <StatusChip v-else :tone="row.state === 'on' ? 'positive' : row.state === 'paused' ? 'warning' : 'neutral'" :label="say(row.state)" />
      </template>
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
.said { margin: 0; padding: var(--space-4) var(--table-inset, 0) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3, var(--text-muted)); }
/* Said once over the table, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
.whole { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-5); padding: var(--space-5); background: var(--tile); border-radius: var(--corner-tile); }
.whole__stands { flex: 1 1 18rem; display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-1); min-width: 0; }
.whole__stands > :first-child { font-size: var(--type-4); }
.whole__since { margin: 0; color: var(--text-2); font-size: var(--type-1); overflow-wrap: anywhere; }
/* What somebody wrote stands on a line of its own, in the direction it was written in. */
.whole__why { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
</style>
