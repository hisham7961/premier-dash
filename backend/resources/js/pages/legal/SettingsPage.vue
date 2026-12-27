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
import LegalPage from '../../components/legal/LegalPage.vue';
import NeededFromOutside from '../../components/legal/settings/NeededFromOutside.vue';
import PageSection from '../../components/PageSection.vue';
import PartsOfTheCenter from '../../components/legal/settings/PartsOfTheCenter.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import TwoPeople from '../../components/legal/settings/TwoPeople.vue';
import UiButton from '../../components/UiButton.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import { legalSettings as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten } from '../../lib/bilingual.js';
import { useAct } from '../../composables/useAct.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn } = useI18n();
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
        <TwoPeople :decisions="now.decisions" :chosen="chosen.two" @choose="chosen.two = $event" />
        <HowOften :subjects="now.subjects" :cadences="now.cadences" :chosen="chosen.often" @choose="chosen.often = $event" />
        <PageSection :title="t('legal.centre.research')" :subtitle="t('legal.centre.researchIntro')">
          <div class="research">
            <UiSwitch v-model="chosen.research" :disabled="!now.paid_research.on && !now.paid_research.could_be_turned_on" :label="t('legal.centre.researchOn')" />
            <p v-if="now.paid_research.answered_for_by">{{ isolateFigures(t('legal.centre.answersFor', { name: asWritten(now.paid_research.answered_for_by.name) })) }}</p>
            <p v-else-if="!now.paid_research.could_be_turned_on">{{ t('legal.centre.needs') }}</p>
          </div>
        </PageSection>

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
    <PartsOfTheCenter />
    <NeededFromOutside />
  </LegalPage>
</template>

<style scoped>
.research { display: grid; gap: var(--space-1); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.research p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.save { position: sticky; inset-block-end: 12px; z-index: 5; display: grid; gap: var(--space-2); padding: var(--space-3) var(--space-4); background: var(--surface); border: 1px solid var(--border-control); border-radius: var(--radius-lg); }
.save__row { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.save__row p { flex: 1 1 10rem; margin: 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); }
</style>
