<script setup>
/*
 * What rests in an office and since when, what can be put to rest, and the switches of research, providers
 * and models. What was asked for and what has come to rest are two states and are never told as one. Stopping
 * everything is for whoever reaches every office, and is asked for and lifted for all of them together.
 */
import { computed, ref } from 'vue';
import FigureText from '../../../components/ui/FigureText.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import HoldRow from '../../../components/workforce/gov/HoldRow.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PutToRest from '../../../components/workforce/gov/PutToRest.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RestDialog from '../../../components/workforce/shared/RestDialog.vue';
import SwitchList from '../../../components/workforce/gov/SwitchList.vue';
import Tile from '../../../components/layout/Tile.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { heldAs, nameOf } from '../../../lib/workforce/gov.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceApi, useWorkforceResource, useWorkforceView } from '../../../composables/useWorkforceView.js';
import { useWorkforceStore } from '../../../stores/workforce.js';

const { t, locale } = useI18n();
const { office } = useWorkforceView();
const store = useWorkforceStore();
const word = (key, values) => t(`workforce.gov.emergency.${key}`, values);
const api = { office: useWorkforceApi(), center: useWorkforceApi('center') };

const read = useWorkforceResource((ask) => ask('/emergency'));
const now = computed(() => read.data.value?.data ?? null);
/** What stands over every office is told in each. Whoever could press it lifts it there where it was pressed. */
const all = useWorkforceResource((ask) => ask('/emergency'), { of: 'center', ready: () => now.value?.everywhere === true });
const overAll = computed(() => all.data.value?.data ?? null);
const standing = computed(() => now.value.standing.map((one) => (one.office_id === null ? overAll.value?.standing.find(({ id }) => id === one.id) ?? one : one)));
/** Whoever may put nothing to rest reads what rests alone. */
const mayStop = computed(() => now.value.may.length > 0 || mayAll.value);
const besideOf = computed(() => (mayStop.value ? 'beside' : 'default'));
/** Whoever may lift none of them reads once, under all of them, that somebody else does. */
const liftedByOthers = computed(() => standing.value.length > 1 && standing.value.every((one) => one.may.length === 0 && one.office_id !== null && !one.lifting_takes_a_reason));
const isUnderWay = () => now.value?.standing.some(({ state }) => state === 'stopping') ?? false;
useWhileUnderWay(isUnderWay, () => read.again());

/** The frame says that an office is paused or stopped, so it reads the offices again. */
const again = () => Promise.all([read.load(), now.value?.everywhere ? all.load() : null, store.reload()]);
const dialog = useDialog(again);
const resting = ref(null);

const officeName = computed(() => inLocale(office.value, 'name', locale.value) ?? '');
const mayAll = computed(() => overAll.value !== null && overAll.value.may.length > 0 && overAll.value.standing.length === 0);
function put(scope, kind, choices = null) {
    resting.value = { scope, kind, choices, name: ['office', 'budget', 'everything'].includes(scope) ? word(`names.${scope}`, { office: officeName.value }) : word(`names.${scope}`) };
}
function done(hold) {
    resting.value = null;
    useUiStore().toast(word(hold?.state === 'rests' ? 'atRest' : 'askedFor'), hold?.state === 'rests' ? 'success' : 'info');
    again();
}

const lift = (hold) => dialog.ask({
    title: word('liftTitle', { name: asWritten(heldAs(hold, locale.value)) }), body: word('liftBody'), action: word('lift'), said: word('lifted'),
    fields: [{ key: 'why', type: 'long', label: word('liftWhy'), required: hold.lifting_takes_a_reason, wide: true }],
    send: ({ why = null }) => api[hold.office_id === null ? 'center' : 'office'].post(`/emergency/${hold.id}/lift`, { why }),
});

function turn(one) {
    const on = !one.on;
    const warnings = on ? [] : one.warnings;
    dialog.ask({
        title: word(on ? 'turnOnTitle' : 'turnOffTitle', { name: [nameOf(one.what, locale.value), inLocale(one, 'name', locale.value)].filter(Boolean).join(': ') }), body: word(on ? 'turnOnBody' : 'turnOffBody'), action: word(on ? 'turnOn' : 'turnOff'), said: word('turned'), danger: !on,
        fields: [
            ...(warnings.length > 0 ? [{ key: 'confirmed', type: 'several', label: t('workforce.parts.rest.warnings'), options: warnings.map((its) => ({ value: its.key, label: nameOf(its, locale.value) })), required: true, wide: true }] : []),
            { key: 'why', type: 'long', label: word('why'), required: true, wide: true },
        ],
        send: ({ why, confirmed = [] }) => api.office.put('/emergency/switches', { what: one.what.key, id: one.id, on, why, confirmed }),
    });
}
</script>

<template>
  <WorkforcePage :title="t('workforce.gov.pages.emergency')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="6">
      <template #coming="{ state, closed, again: retry }"><PageComing :state="state" :told="closed" form="step" :rows="[300, 260]" @retry="retry" /></template>
      <div v-if="now" class="parts">
        <component :is="mayStop ? PutToRest : 'div'" v-bind="mayStop ? { may: now.may, standing: now.standing, all: mayAll } : {}" @put="put">
          <template #[besideOf]="{ grips = {} } = {}">
            <Tile v-if="standing.length > 0" hue="amber" :title="word('standing')" :grips="grips">
              <p class="rests__n"><FigureText :metric="{ state: 'ok', value: String(standing.length) }" kind="count" /></p>
              <ul class="rows" :class="{ 'rows--beside': !mayStop }"><HoldRow v-for="one in standing" :key="one.id" :hold="one" short :lifter-said="liftedByOthers" @lift="lift(one)" /></ul>
              <p v-if="liftedByOthers" class="rests__others">{{ t('workforce.gov.hold.liftedByOthers') }}</p>
            </Tile>
            <Tile v-else hue="teal" :title="word('standing')" :grips="grips"><p class="rests__none">{{ word('nothingRests') }}</p></Tile>
          </template>
        </component>
        <SwitchList v-if="now.switches.length > 0" :switches="now.switches" @turn="turn" />
        <FoldedPart v-if="now.before.length > 0" :label="word('before')"><ul class="rows"><HoldRow v-for="one in now.before" :key="one.id" :hold="one" /></ul></FoldedPart>
      </div>
    </ResourceState>
    <RestDialog v-if="resting" v-bind="resting" @close="resting = null" @done="done" />
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: flex; flex-direction: column; gap: var(--space-4); }
.parts > * { min-width: 0; }
.rows { margin: 0; padding: 0; list-style: none; }
/* Without the stair beside it the piece is as wide as the page, and what rests stands beside each other. */
.rows--beside { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: 0 var(--space-6); margin-block-start: var(--space-3); }
.rows--beside > :deep(*) { border-block-start: 1px solid currentColor; }
.rests__others { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.rests__n { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.rests__none { margin: auto 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); }
</style>
