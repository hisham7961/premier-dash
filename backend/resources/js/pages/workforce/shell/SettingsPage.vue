<script setup>
/*
 * Where the center works: the switch for all of it, an office for each company or for a group, and which of
 * them are turned on. It is read while the center is off, because here is where it is turned on.
 */
import { computed } from 'vue';
import DoorMark from '../../../components/marks/DoorMark.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OfficeDoors from '../../../components/workforce/gov/OfficeDoors.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { workforce } from '../../../api/workforce.js';
import { asWritten, calledBy, inLocale } from '../../../lib/bilingual.js';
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
const mayOpenGroup = computed(() => mayGroup.value && isOn.value && companies.value.length > 1);
const openGroup = () => dialog.ask({
    title: word('openGroup'), body: word('openGroupBody'), action: word('open'), said: word('opened'),
    fields: [
        { key: 'name', type: 'both', label: word('groupName'), required: true },
        { key: 'companies', type: 'several', label: word('groupCompanies'), hint: word('groupHint'), options: companies.value, required: true },
    ],
    send: ({ name, name_ar: nameAr, companies: chosen }) => workforce.openOffice({ name_en: name, name_ar: nameAr, legal_entities: chosen }),
});

const rows = computed(() => (answer.value?.offices ?? []).map((one) => ({ ...one, key: keyOf(one), called: nameOf(one), may: one.may ?? [] })));
/** The offices that were opened are the corridor; a company without one is a plan under it, and is the corridor itself until the first is opened. */
const opened = computed(() => rows.value.filter(({ state }) => state !== 'none'));
const planned = computed(() => rows.value.filter(({ state }) => state === 'none'));

/** Something stands under the corridor; else it has the window. */
const hasMore = computed(() => opened.value.length > 0 && (planned.value.length > 0 || mayOpenGroup.value));

const LINKS = { users: '/admin/users', companies: '/admin/companies', ai: '/admin/ai' };
const links = computed(() => Object.entries(LINKS).filter(([, to]) => opens(to) !== null));
/** Nothing to turn and nowhere to go: the pair is as low as its doors. */
const isRead = computed(() => !mayTurn.value && links.value.length === 0 && opened.value.length > 0);
</script>

<template>
  <WorkforcePage :title="word('title')" :subtitle="word('subtitle')">
    <WorkforceRegion v-if="!answer" quiet plain :title="word('title')" :resource="offices" :rows="4">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :wide="8" :rows="[260, 150]" @retry="again" /></template>
    </WorkforceRegion>
    <template v-else>
      <!-- Until the center is on there is one thing to do, and it is read before the doors that wait for it. -->
      <Gripping :wide="8" :reach="64" :rows="isRead ? [176, 40] : [260, 150]" :beside-first="!isOn" :fills="!hasMore">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('offices')" :grips="grips">
            <!-- Until the first is opened nothing stands under the corridor, and a group gets its office from here. -->
            <template v-if="mayOpenGroup && !hasMore" #acts><UiButton size="sm" @click="openGroup">{{ word('openGroup') }}</UiButton></template>
            <p v-if="!isOn && rows.length > 0" class="waits">{{ word('waits') }}</p>
            <!-- No company yet that could have one: the corridor as a plan, and what is missing under it. -->
            <div v-if="rows.length === 0" class="none">
              <div class="none__doors" aria-hidden="true"><DoorMark v-for="n in 4" :key="n" state="none" /></div>
              <p class="none__says">{{ word('none') }}</p>
              <p v-if="!isOn" class="none__waits">{{ word('waits') }}</p>
            </div>
            <OfficeDoors v-else :offices="opened.length > 0 ? opened : planned" :label="word('offices')">
              <template #act="{ office }">
                <UiButton v-if="isOn && office.may.includes('open')" size="sm" variant="primary" :aria-label="calledBy(word('open'), office.called)" @click="openFor(office)">{{ word('open') }}</UiButton>
                <OpenableLink v-else-if="['paused', 'stopped'].includes(office.state)" :to="`/workforce/emergency?office=${office.id}`">{{ word('toEmergency') }}</OpenableLink>
                <UiButton
                  v-else-if="office.may.includes('turn') && (isOn || office.state === 'on')" size="sm" :variant="office.state === 'off' ? 'primary' : 'secondary'"
                  :aria-label="calledBy(word(office.state === 'off' ? 'turnOn' : 'turnOff'), office.called)" @click="turn(office)"
                >{{ word(office.state === 'off' ? 'turnOn' : 'turnOff') }}</UiButton>
              </template>
            </OfficeDoors>
            <template v-if="isOn && rows.length > 0" #foot><p class="held">{{ word('officesNote') }}</p></template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile :rank="isOn ? null : 'signal'" :hue="isOn ? 'teal' : null" :title="word('center')" :grips="grips">
            <div class="whole">
              <strong class="whole__state">{{ word(isOn ? 'on' : 'off') }}</strong>
              <p>{{ word('centerNote') }}</p>
              <UiButton v-if="mayTurn" :variant="isOn ? 'secondary' : 'primary'" @click="turnCenter">{{ word(isOn ? 'turnOff' : 'turnOn') }}</UiButton>
            </div>
          </Tile>
        </template>
        <Tile v-if="links.length > 0" :title="word('elsewhere')">
          <ul class="links"><li v-for="[key, to] in links" :key="key"><OpenableLink :to="to">{{ word(`links.${key}`) }}</OpenableLink></li></ul>
        </Tile>
      </Gripping>

      <Tile v-if="hasMore" class="planned" :wide="12" :title="word('without')">
        <template v-if="mayOpenGroup" #acts><UiButton size="sm" @click="openGroup">{{ word('openGroup') }}</UiButton></template>
        <OfficeDoors v-if="planned.length > 0" :offices="planned" planned :label="word('without')">
          <template #act="{ office }"><UiButton v-if="isOn && office.may.includes('open')" size="sm" :aria-label="calledBy(word('open'), office.called)" @click="openFor(office)">{{ word('open') }}</UiButton></template>
        </OfficeDoors>
        <p v-else class="waits">{{ word('eachHas') }}</p>
      </Tile>
    </template>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.whole { display: flex; flex: 1; flex-direction: column; align-items: start; gap: var(--space-3); }
.whole p, .waits { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.waits { margin-block-end: var(--space-4); color: var(--text-2); }
.none { display: grid; gap: var(--space-2); }
.none__doors { display: grid; grid-template-columns: repeat(4, minmax(0, 156px)); gap: var(--space-5); margin-block-end: var(--space-5); }
.none p { margin: 0; }
.none__says { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); text-wrap: balance; }
.held { margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.none__waits { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.whole__state { font-size: var(--type-6); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.whole > :last-child:not(p) { margin-block-start: auto; }
.links { display: grid; margin: 0; padding: 0; list-style: none; }
.links a { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; text-decoration-line: underline; }
.planned { margin-block-start: var(--space-2); }
</style>
