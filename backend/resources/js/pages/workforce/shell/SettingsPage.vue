<script setup>
/*
 * Where the center works: the switch for all of it, an office for each company or for a group, and which of
 * them are turned on. It is read while the center is off, because here is where it is turned on.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { workforce } from '../../../api/workforce.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { keyOf, useWorkforceStore } from '../../../stores/workforce.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const store = useWorkforceStore();
const opens = useOpenable();

const word = (key, values) => t(`workforce.shell.settings.${key}`, values);
const nameOf = (one) => inLocale(one, 'name', locale.value);

const offices = useWorkforceResource((ask) => ask('/offices'));
const answer = computed(() => offices.data.value?.data ?? offices.data.value);
const isOn = computed(() => answer.value?.on === true);
const mayTurn = computed(() => (answer.value?.may ?? []).includes('turn'));
const mayGroup = computed(() => mayTurn.value && auth.can('workforce.view_group') && auth.can('reports.view_combined'));

/** Which pages somebody has follows from it, here, in the frame and in the menu. */
const dialog = useDialog(() => Promise.all([offices.load(), store.reload(), auth.reread().catch(() => {})]));
const why = { key: 'reason', type: 'long', label: word('reason'), hint: word('reasonHint') };

function turnCenter() {
    const way = isOn.value ? 'turnOff' : 'turnOn';
    dialog.ask({
        title: word(`${way}Title`), body: word(`${way}Body`), action: word(way), danger: isOn.value, fields: [why], said: word(isOn.value ? 'turnedOff' : 'turnedOn'),
        send: ({ reason = null }) => workforce.turnCenter({ on: !isOn.value, reason }),
    });
}

function turn(office) {
    const state = office.state === 'off' ? 'on' : 'off';
    const way = state === 'on' ? 'turnOn' : 'turnOff';
    dialog.ask({
        title: word(`${way}For`, { office: asWritten(nameOf(office)) }), body: word(`${way}ForBody`), action: word(way), danger: state === 'off', fields: [why], said: word(state === 'on' ? 'turnedOn' : 'turnedOff'),
        send: ({ reason = null }) => workforce.turnOffice(office.id, { state, reason }),
    });
}

const openFor = (office) => dialog.ask({
    title: word('openFor', { company: asWritten(nameOf(office)) }), body: word('openForBody'), action: word('open'), said: word('opened'), fields: [],
    send: () => workforce.openOffice({ legal_entities: [office.companies[0].id] }),
});

/** Every company somebody holds completely stands in the list, with an office or without. */
const companies = computed(() => (answer.value?.offices ?? []).filter((one) => one.kind === 'company' && (one.why ?? null) === null).map((one) => ({ value: one.companies[0].id, label: nameOf(one) })));
const openGroup = () => dialog.ask({
    title: word('openGroup'), body: word('openGroupBody'), action: word('open'), said: word('opened'),
    fields: [
        { key: 'name', type: 'both', label: word('groupName'), required: true },
        { key: 'companies', type: 'several', label: word('groupCompanies'), hint: word('groupHint'), options: companies.value, required: true },
    ],
    send: ({ name, name_ar: nameAr, companies: chosen }) => workforce.openOffice({ name_en: name, name_ar: nameAr, legal_entities: chosen }),
});

const columns = computed(() => [...['office', 'kind', 'companies', 'state'].map((key) => ({ key, label: word(key), nowrap: ['kind', 'state'].includes(key), nothing: (row) => key === 'companies' && row.kind !== 'group' })), ...(rows.value.some(({ may }) => may.some((act) => act !== 'enter')) ? [{ key: 'act', label: word('act'), nowrap: true }] : [])]);
const rows = computed(() => (answer.value?.offices ?? []).map((one) => ({ ...one, key: keyOf(one), called: nameOf(one), may: one.may ?? [] })));

const LINKS = { users: '/admin/users', companies: '/admin/companies', ai: '/admin/ai' };
const links = computed(() => Object.entries(LINKS).filter(([, to]) => opens(to) !== null));
</script>

<template>
  <WorkforcePage :title="word('title')" :subtitle="word('subtitle')">
    <WorkforceRegion :title="word('center')" :subtitle="word('centerNote')" :resource="offices" :rows="1">
      <div class="whole">
        <StateMark of="office" :state="isOn ? 'on' : 'off'" />
        <UiButton v-if="mayTurn" :variant="isOn ? 'secondary' : 'primary'" @click="turnCenter">{{ word(isOn ? 'turnOff' : 'turnOn') }}</UiButton>
      </div>
    </WorkforceRegion>

    <WorkforceRegion v-if="answer" framed :title="word('offices')" :subtitle="word(isOn ? 'officesNote' : 'waits')" :is-empty="() => rows.length === 0" :empty="word('none')">
      <template v-if="mayGroup && isOn && companies.length > 1" #actions><UiButton size="sm" @click="openGroup">{{ word('openGroup') }}</UiButton></template>
      <DataTable :columns="columns" :rows="rows" row-key="key">
        <template #cell-office="{ row }"><bdi>{{ row.called }}</bdi></template>
        <template #cell-kind="{ row }">{{ word(`kinds.${row.kind === 'group' ? 'group' : 'company'}`) }}</template>
        <template #cell-companies="{ row }">{{ row.kind === 'group' ? formatList(row.companies.map((one) => asWritten(nameOf(one))), locale) : '' }}</template>
        <template #cell-state="{ row }"><StateMark of="office" :state="row.state" /></template>
        <template #cell-act="{ row }">
          <UiButton v-if="isOn && row.may.includes('open')" size="sm" :aria-label="`${word('open')}: ${row.called}`" @click="openFor(row)">{{ word('open') }}</UiButton>
          <OpenableLink v-else-if="['paused', 'stopped'].includes(row.state)" :to="`/workforce/emergency?office=${row.id}`">{{ word('toEmergency') }}</OpenableLink>
          <UiButton v-else-if="row.may.includes('turn') && (isOn || row.state === 'on')" size="sm" :aria-label="`${word(row.state === 'off' ? 'turnOn' : 'turnOff')}: ${row.called}`" @click="turn(row)">
            {{ word(row.state === 'off' ? 'turnOn' : 'turnOff') }}
          </UiButton>
        </template>
      </DataTable>
    </WorkforceRegion>

    <PageSection v-if="links.length > 0" :title="word('elsewhere')">
      <ul class="links"><li v-for="[key, to] in links" :key="key"><OpenableLink :to="to">{{ word(`links.${key}`) }}</OpenableLink></li></ul>
    </PageSection>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.whole { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.links { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); }
.links a { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
</style>
