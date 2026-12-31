<script setup>
/*
 * How this business runs the center: which decisions take two people, how often each subject is
 * looked at, whether a look may cost money, which parts are on, and what is needed from outside.
 *
 * Turning a part on or off is saved by itself. Of the rest nothing is saved until somebody says so,
 * and then all of it at once: one recent sign-in covers it and the trail has one line for what was
 * decided together.
 */
import { computed, ref, watch } from 'vue';
import HowOften from '../../components/legal/settings/HowOften.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import AnswerLead from '../../components/legal/AnswerLead.vue';
import DotCount from '../../components/layout/DotCount.vue';
import Desk from '../../components/legal/Desk.vue';
import CountList from '../../components/legal/CountList.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NeededFromOutside from '../../components/legal/settings/NeededFromOutside.vue';
import Paper from '../../components/legal/Paper.vue';
import PartsOfTheCenter from '../../components/legal/settings/PartsOfTheCenter.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import TwoPeople from '../../components/legal/settings/TwoPeople.vue';
import UiButton from '../../components/UiButton.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import { legalSettings as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten } from '../../lib/bilingual.js';
import { counted } from '../../lib/legalRisk.js';
import { formatNumber } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { useLegalPartStore } from '../../stores/legalParts.js';
import { useAct } from '../../composables/useAct.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const settings = useCompanyResource((signal) => api.read(signal));
const now = computed(() => settings.data.value?.data ?? null);

/** What the page shows, which is what is in force until somebody changes it here. */
const chosen = ref(null);
const inForce = () => ({
    two: now.value.decisions.filter((one) => one.needs_two && !one.always_needs_two).map(({ code }) => code),
    often: Object.fromEntries(now.value.subjects.map(({ subject, cadence }) => [subject.code, cadence.code])),
    research: now.value.paid_research.on,
});
const undo = () => { chosen.value = now.value === null ? null : inForce(); };
watch(now, undo, { immediate: true });

const changed = computed(() => {
    if (chosen.value === null || now.value === null) return { count: 0, body: {} };
    const was = inForce();
    const { two, often, research } = chosen.value;
    const flipped = [...two.filter((code) => !was.two.includes(code)), ...was.two.filter((code) => !two.includes(code))];
    const moved = Object.entries(often).filter(([subject, cadence]) => was.often[subject] !== cadence);

    return {
        count: flipped.length + moved.length + (research === was.research ? 0 : 1),
        body: {
            ...(flipped.length > 0 ? { two_people_for: two } : {}),
            ...(moved.length > 0 ? { cadences: Object.fromEntries(moved) } : {}),
            ...(research === was.research ? {} : { paid_research: research }),
        },
    };
});

/** Those that take two by what they are, whatever is chosen. */
const fixed = computed(() => now.value.decisions.filter(({ always_needs_two: always }) => always).length);
const parts = useLegalPartStore();
parts.ensure();
const partsOn = computed(() => parts.parts.filter(({ on }) => on).length);
/** Those that always take two, and those that do because it is chosen here, each among its own. */
const byWhat = computed(() => [
    { key: 'always', label: t('legal.folder.twoAlways'), count: fixed.value, of: fixed.value },
    { key: 'chosen', label: t('legal.folder.twoChosen'), count: chosen.value.two.length, of: now.value.decisions.length - fixed.value },
].filter(({ of }) => of > 0));
/** How many subjects are looked at at each rhythm, as chosen here, and none for a rhythm nothing has. */
const rhythm = computed(() => now.value.cadences.map((one) => ({ key: one.code, label: said(one, locale.value), metric: counted(Object.values(chosen.value.often).filter((code) => code === one.code).length) })).filter(({ metric }) => Number(metric.value) > 0));

const { busy, refusals, run, forget } = useAct();

async function save() {
    if (!await run(() => api.change(changed.value.body))) return;
    useUiStore().toast(t('app.saved'), 'success');
    settings.load();
}

function leaveIt() {
    forget();
    undo();
}
</script>

<template>
  <LegalPage :title="t('legal.centre.title')" :subtitle="t('legal.centre.subtitle')">
    <ResourceState :resource="settings" :rows="8">
      <template v-if="chosen">
        <Gripping form="step" :rows="[110, 130]">
          <template #lead="{ grips }">
            <AnswerLead :label="t('legal.folder.twoOf')" :metric="counted(chosen.two.length + fixed)" :why="t('legal.folder.ofParts', { n: formatNumber(now.decisions.length, { locale }) })" :grips="grips">
              <dl class="by">
                <div v-for="one in byWhat" :key="one.key"><dt>{{ one.label }} <span>{{ isolateFigures(`${formatNumber(one.count, { locale })}/${formatNumber(one.of, { locale })}`) }}</span></dt><dd><DotCount :count="one.count" :of="one.of" :lines="4" hue="orchid" /></dd></div>
              </dl>
            </AnswerLead>
          </template>
          <template #beside="{ grips }">
            <Tile hue="teal" :title="t('legal.folder.partsOn')" to="#parts" :loading="parts.parts.length === 0" :wide="12" :grips="grips">
              <p class="many">{{ formatNumber(partsOn, { locale }) }}</p>
              <DotCount :count="partsOn" :of="parts.parts.length" :lines="4" />
            </Tile>
          </template>
          <Tile hue="sky" :title="t('legal.folder.rhythm')" :wide="12"><CountList :items="rhythm" drawn /></Tile>
        </Gripping>

        <Desk even>
          <TwoPeople :decisions="now.decisions" :chosen="chosen.two" @choose="chosen.two = $event" />
          <template #side>
            <HowOften :subjects="now.subjects" :cadences="now.cadences" :chosen="chosen.often" @choose="chosen.often = $event" />
            <Paper :title="t('legal.centre.research')" :subtitle="t('legal.centre.researchIntro')">
              <div class="research">
                <UiSwitch v-model="chosen.research" :disabled="!now.paid_research.on && !now.paid_research.could_be_turned_on" :label="t('legal.centre.researchOn')" />
                <p v-if="now.paid_research.answered_for_by">{{ isolateFigures(t('legal.centre.answersFor', { name: asWritten(now.paid_research.answered_for_by.name) })) }}</p>
                <p v-else-if="!now.paid_research.could_be_turned_on">{{ t('legal.centre.needs') }}</p>
              </div>
            </Paper>
          </template>
        </Desk>

        <div v-if="changed.count > 0" class="save" role="region" :aria-label="t('legal.centre.saving')">
          <RefusalNote :reasons="refusals" />
          <div class="save__row">
            <p>{{ isolateFigures(tn('legal.centre.unsaved', changed.count)) }}</p>
            <UiButton variant="ghost" :disabled="busy" @click="leaveIt">{{ t('legal.centre.forget') }}</UiButton>
            <UiButton variant="primary" :loading="busy" @click="save">{{ t('app.save') }}</UiButton>
          </div>
        </div>
      </template>
    </ResourceState>
    <Desk even>
      <PartsOfTheCenter />
      <template #side><NeededFromOutside /></template>
    </Desk>
  </LegalPage>
</template>

<style scoped>
.many { margin: 0 0 var(--space-3); font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.by { display: grid; gap: var(--space-5); margin: 0; }
.by dt { display: flex; justify-content: space-between; margin-block-end: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.by dd { margin: 0; }
.research { display: grid; gap: var(--space-1); }
.research p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.save { position: sticky; inset-block-end: 12px; z-index: 5; display: grid; gap: var(--space-2); padding: var(--space-3) var(--space-4); background: var(--signal); color: var(--on-signal); border-radius: var(--corner-tile); }
.save__row { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.save__row p { flex: 1 1 10rem; margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); }
</style>
