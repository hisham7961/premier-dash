<script setup>
/* What a version changes beside another one, which of it has to be tested and approved anew, and what happened to the employee so far. */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import EventLine from '../../../components/workforce/shared/EventLine.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import VersionChanges from '../../../components/workforce/shared/VersionChanges.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.compare.${key}`, values);
const id = Number(useRoute().params.version);
/** The number of the other version. Nothing chosen is the one in force, or the one before. */
const beside = ref('');
const resource = useWorkforceResource((ask) => ask(`/versions/${id}/compare`, beside.value === '' ? {} : { with: Number(beside.value) }), { also: () => beside.value });
const told = computed(() => resource.data.value?.data ?? null);
const deployment = computed(() => told.value?.employee?.id ?? null);
const versions = useWorkforceResource((ask) => ask(`/deployments/${deployment.value}/versions`), { ready: () => deployment.value !== null });
const history = useWorkforceResource((ask) => ask(`/deployments/${deployment.value}/history`), { ready: () => deployment.value !== null });
const others = computed(() => (versions.data.value?.data ?? []).filter((one) => one.id !== id).map((one) => ({ value: String(one.number), label: word('one', { n: one.number, state: t(`workforce.parts.states.version.${one.state}`) }) })));
const events = computed(() => (history.data.value?.data ?? []).map(({ by, facts, ...one }) => ({ ...one, who: by, about: null, facts: { ...facts, state: facts.state ?? facts.to } })));
const sides = computed(() => [told.value.with, told.value.version].filter(Boolean));
</script>

<template>
  <WorkforcePage :title="told?.employee ? word('of', { name: inLocale(told.employee, 'name', locale) }) : t('workforce.studio.pages.compare')">
    <template #actions><OpenableLink class="way" :to="`/workforce/studio/versions/${id}`">{{ word('back') }}</OpenableLink></template>
    <RecordState page :resource="resource" :title="t('workforce.studio.build.notThere')" :body="t('workforce.studio.build.notThereBody')">
      <div v-if="told" class="parts">
        <section class="sides" :aria-label="word('sides')">
          <div v-for="one in sides" :key="one.id"><strong>{{ word('version', { n: one.number }) }}</strong> <StateMark of="version" :state="one.state" /><p>{{ isolateFigures([one.made_by ? word('madeBy', { name: inLocale(one.made_by, 'name', locale), when: formatDate(one.made_at, locale) }) : null, one.approved_by ? word('approvedBy', { name: inLocale(one.approved_by, 'name', locale), when: formatDate(one.approved_at, locale) }) : null].filter(Boolean).join(locale === 'ar' ? '، ' : '. ')) }}</p></div>
          <UiField v-if="others.length > 0" :label="word('beside')" for-id="beside"><UiSelect id="beside" v-model="beside" :options="others" :placeholder="word('usual')" /></UiField>
        </section>
        <WorkforceRegion :title="told.with ? word('changes', { n: told.version.number, with: told.with.number }) : word('first')" :subtitle="told.with ? word(told.changes.length === 0 ? 'same' : told.material ? 'material' : 'light') : word('firstNote')" :is-empty="() => told.changes.length === 0" :empty="word('same')"><VersionChanges :changes="told.changes" :is-first="told.with === null" /></WorkforceRegion>
        <WorkforceRegion :title="word('history')" :resource="history" :rows="4"><EventLine :events="events" /></WorkforceRegion>
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: 32px; }
.sides { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: 16px 28px; align-items: start; padding-block-end: 18px; border-block-end: 1px solid var(--border); }
.sides p { margin: 4px 0 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 600; }
</style>
