<script setup>
/*
 * Entering a company part by part. Each part is saved as it is written, so it can be left at any
 * moment and taken up by somebody else at the first part nobody went through.
 *
 * Going through a part says that somebody did, and not that the record is whole: what it lacks is
 * named beside it either way.
 */
import { computed, onBeforeUnmount, watch, watchEffect } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CompaniesSection from '../../components/legal/entity/CompaniesSection.vue';
import CompanyHere from '../../components/legal/entity/CompanyHere.vue';
import FactSection from '../../components/legal/entity/FactSection.vue';
import LackList from '../../components/legal/entity/LackList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import Tile from '../../components/layout/Tile.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ParticularsSection from '../../components/legal/entity/ParticularsSection.vue';
import PlaceSection from '../../components/legal/entity/PlaceSection.vue';
import RegistrationSection from '../../components/legal/entity/RegistrationSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiIcon from '../../components/UiIcon.vue';
import UiSelect from '../../components/UiSelect.vue';
import { entityRecord as api } from '../../api/endpoints.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { nameIn } from '../../lib/legalRisk.js';
import { nameOf } from '../../lib/entityWords.js';
import { partPath } from '../../lib/entityParts.js';
import { provideEntityRecord, useAbout } from '../../composables/useEntityRecord.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { tabShown } from '../../composables/useWindowName.js';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const filters = useFilterStore();
const named = useRecordId('entity');
const entityId = computed(() => Number(named.value));
const record = provideEntityRecord(entityId);
const { catalogue, company, dialog, held } = record;

watch(entityId, (id) => filters.setEntity(id), { immediate: true });

const onboarding = useAbout((entity, signal) => api.onboarding(entity, signal), () => null, record);
const data = computed(() => onboarding.data.value?.data ?? null);
const steps = computed(() => data.value?.steps ?? []);
const at = computed(() => steps.value.findIndex(({ key }) => key === route.params.step));
const step = computed(() => steps.value[at.value] ?? null);

/** Taken up where it was left: the first part nobody went through, or else the last of them. */
watch([data, () => route.params.step], () => {
    if (data.value === null || step.value !== null || route.name !== 'legal.onboarding.steps') return;
    router.replace({ params: { entity: entityId.value, step: data.value.next?.key ?? steps.value.at(-1).key } });
}, { immediate: true });

const title = computed(() => (data.value ? nameOf(data.value.entity, locale.value) : t('legal.onboarding.title')));

/* Every part stands under the name of the company, so the window says which of them is open. */
watchEffect(() => { tabShown.value = step.value ? nameOf(step.value, locale.value) : null; });
onBeforeUnmount(() => { tabShown.value = null; });

const allGone = computed(() => steps.value.length > 0 && steps.value.every(({ state }) => state !== 'open'));
const after = computed(() => steps.value[at.value + 1] ?? null);
const choices = computed(() => steps.value.map((one, index) => ({
    value: one.key, label: `${formatNumber(index + 1, { locale: locale.value })}. ${nameOf(one, locale.value)} (${t(`legal.onboarding.state.${one.state}`)})`,
})));
const go = (key) => router.push({ name: 'legal.onboarding.steps', params: { entity: entityId.value, step: key } });

/** The kinds of fact this part of the record holds, in the order the server names them. */
const kinds = computed(() => Object.values(catalogue.factKinds).filter(({ section }) => section === step.value?.key).map(({ key }) => key));

const say = (state) => ({ note = null } = {}) => api.sayOfPart(entityId.value, { step: step.value.key, state, note });
function said(answer) {
    onboarding.load();
    const next = answer.data.next;
    if (next && next.key !== step.value.key) go(next.key);
}
const done = () => dialog.ask({
    title: t('legal.onboarding.done'), action: t('legal.onboarding.done'), said: '',
    // What it still lacks is said once more to whoever says it is finished.
    body: t(step.value.lacks.length > 0 ? 'legal.onboarding.doneLacking' : 'legal.onboarding.doneWhole'), send: say('done'), after: said,
});
const later = () => dialog.ask({
    title: t('legal.onboarding.later'), body: t('legal.onboarding.laterBody'), action: t('legal.onboarding.later'), said: '',
    fields: [{ key: 'note', type: 'text', label: t('legal.onboarding.laterWhy'), required: true, wide: true }], held: { note: step.value.note ?? '' },
    send: say('later'), after: said,
});
const finish = () => dialog.ask({
    title: t('legal.onboarding.finish'), body: t('legal.onboarding.finishBody'), action: t('legal.onboarding.finish'), said: t('legal.onboarding.finished'),
    send: () => api.finishOnboarding(entityId.value), after: () => router.push(partPath(entityId.value, 'standing')),
});

const ICONS = { done: 'check', later: 'pending' };
const missing = computed(() => onboarding.error.value?.status === 404);
</script>

<template>
  <LegalPage :title="title">
    <StateBlock v-if="missing" state="empty" :title="t('legal.onboarding.notHere')" :body="t('legal.onboarding.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="onboarding" :rows="8">
      <div v-if="step" class="entering">
        <!-- Nine parts do not fit across a phone, so there they are a menu. -->
        <UiField class="entering__pick" :label="t('legal.onboarding.parts')" for-id="onboarding-part">
          <UiSelect id="onboarding-part" :model-value="step.key" :options="choices" @update:model-value="go" />
        </UiField>
        <nav class="rail" :aria-label="t('legal.onboarding.parts')">
          <ol>
            <li v-for="(one, index) in steps" :key="one.key">
              <router-link
                class="rail__one"
                :class="{ 'rail__one--on': one.key === step.key }"
                :aria-current="one.key === step.key ? 'step' : undefined"
                :to="{ name: 'legal.onboarding.steps', params: { entity: entityId, step: one.key } }"
              >
                <span class="rail__mark" :class="`rail__mark--${one.state}`" aria-hidden="true"><UiIcon v-if="ICONS[one.state]" :name="ICONS[one.state]" :size="14" /><template v-else>{{ formatNumber(index + 1, { locale }) }}</template></span>
                <span class="rail__name">{{ nameOf(one, locale) }}<span class="rail__state">{{ t(`legal.onboarding.state.${one.state}`) }}</span></span>
              </router-link>
            </li>
          </ol>
        </nav>

        <div class="entering__part">
          <Tile rank="lead" :title="t('legal.onboarding.thisPart')" :wide="12">
            <h2 class="entering__title">{{ nameOf(step, locale) }}</h2>
            <p class="entering__of">{{ isolateFigures(t('legal.onboarding.partOf', { n: formatNumber(at + 1, { locale }), all: formatNumber(steps.length, { locale }) })) }}</p>
            <!-- Who is writing here has to know that nothing waits for a button. -->
            <p v-if="data.finished_at === null" class="entering__of">{{ t('legal.onboarding.stepsBody') }}</p>
            <p v-if="step.state === 'later'" class="entering__later">{{ step.note_masked ? t('legal.record.noteWithheld') : isolateFigures(t('legal.onboarding.putOff', { on: formatDate(step.at, locale), why: nameIn(step.note) })) }}</p>
            <ol class="gone" :aria-label="t('legal.folder.partsDone')"><li v-for="one in steps" :key="one.key" :class="[`is-${one.state}`, { 'is-here': one.key === step.key }]"><span class="sr-only">{{ nameOf(one, locale) }}: {{ t(`legal.onboarding.state.${one.state}`) }}</span></li></ol>
          </Tile>

          <CompanyHere :rows="4"><ResourceState :resource="held" :rows="4">
            <ParticularsSection v-if="step.key === 'identity'" :rank="null" />
            <CompaniesSection v-if="step.key === 'identity' && company.company_links.length > 0" />
            <PlaceSection v-if="step.key === 'presence'" />
            <RegistrationSection v-if="step.key === 'registrations'" />
            <FactSection v-for="kind in kinds" :key="kind" :kind="kind" />
          </ResourceState></CompanyHere>

          <Tile rank="signal" :title="t('legal.folder.nextStep')" :wide="12">
            <!-- What a part still lacks is read before it is said to be done, so it stands over that button. -->
            <section v-if="step.lacks.length > 0" class="entering__lacks"><h3>{{ t('legal.onboarding.lacks') }}</h3><LackList :findings="step.lacks" /></section>
            <div class="entering__foot">
              <UiButton v-if="step.state !== 'done'" variant="primary" @click="done">{{ t('legal.onboarding.done') }}</UiButton>
              <UiButton v-if="allGone && data.finished_at === null" :variant="step.state === 'done' ? 'primary' : 'secondary'" @click="finish">{{ t('legal.onboarding.finish') }}</UiButton>
              <UiButton v-if="step.state === 'open'" @click="later">{{ t('legal.onboarding.later') }}</UiButton>
              <UiButton v-if="after && step.state !== 'open'" variant="secondary" @click="go(after.key)">{{ t('legal.onboarding.nextPart') }}</UiButton>
            </div>
          </Tile>
        </div>
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.entering { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-items: start; }
.entering__part { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); min-width: 0; }
.entering__part > :deep(*), .entering__part :deep(.tile) { grid-column: 1; }
.entering__title { margin: 0; font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.gone { display: flex; gap: var(--space-1); margin: var(--space-5) 0 0; padding: 0; list-style: none; }
.gone li { flex: 1; block-size: 14px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.gone .is-done { background: var(--teal-hue); box-shadow: none; }
.gone .is-later { background: var(--rest-lit); box-shadow: none; }
.gone .is-here { background: var(--signal); box-shadow: none; }
.entering__of { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.entering__later { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.entering__lacks { margin-block-end: var(--space-4); }
.entering__lacks h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); }
.entering__foot { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.rail { display: none; padding: var(--space-3); border-radius: var(--corner-tile); background: var(--tile); }
.rail ol { display: flex; flex-direction: column; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.rail__one { display: flex; align-items: center; gap: var(--space-2); min-height: 44px; padding: var(--space-2) var(--space-3); color: var(--text-muted); text-decoration: none; border-radius: var(--radius-md); }
.rail__one:hover { color: var(--text); background: var(--up); }
.rail__one--on { color: var(--text); background: var(--up); }
.rail__mark {
    display: inline-grid;
    flex: none;
    place-items: center;
    width: 26px;
    height: 26px;
    font-size: var(--type-1);
    font-weight: var(--weight-word);
    border: 1.5px solid var(--border-control);
    border-radius: var(--corner-pill);
}
.rail__mark--done { color: var(--teal-on); background: var(--teal-hue); border-color: var(--teal-hue); }
.rail__mark--later { border-style: dashed; }
.rail__one--on .rail__mark { border-color: var(--brand-ink); }
.rail__name { font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); }
.rail__state { display: block; font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
@media (min-width: 900px) {
    .entering { grid-template-columns: 17rem minmax(0, 1fr); gap: var(--space-6); }
    .rail { display: block; position: sticky; inset-block-start: 148px; }
    .entering__pick { display: none; }
}
</style>
