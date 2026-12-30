<script setup>
/*
 * Two versions of one colleague beside each other: whose they are, what of it has to be tested and approved anew, and then only what is
 * different, line by line across both. What stayed the same is one line. What happened to the employee so far stands at the end.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import HistoryPart from '../../../components/workforce/people/HistoryPart.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Piece from '../../../components/layout/Piece.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import TwoVersions from '../../../components/workforce/studio/TwoVersions.vue';
import WhoFace from '../../../components/workforce/shared/WhoFace.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoIs } from '../../../lib/workforce/studio.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.compare.${key}`, values);
const id = Number(useRoute().params.version);
/** The number of the other version. Nothing chosen is the one in force, or the one before. */
const beside = ref('');
const resource = useWorkforceResource((ask) => ask(`/versions/${id}/compare`, beside.value === '' ? {} : { with: Number(beside.value) }), { also: () => beside.value });
const told = computed(() => resource.data.value?.data ?? null);
const deployment = computed(() => told.value?.employee?.id ?? null);
const versions = useWorkforceResource((ask) => ask(`/deployments/${deployment.value}/versions`), { ready: () => deployment.value !== null });
const others = computed(() => (versions.data.value?.data ?? []).filter((one) => one.id !== id).map((one) => ({ value: String(one.number), label: word('one', { n: one.number, state: t(`workforce.parts.states.version.${one.state}`) }) })));
const sides = computed(() => [told.value.with, told.value.version].filter(Boolean));
const by = (one) => [one.made_by ? word('madeBy', { name: inLocale(one.made_by, 'name', locale.value), when: formatDate(one.made_at, locale.value) }) : null, one.approved_by ? word('approvedBy', { name: inLocale(one.approved_by, 'name', locale.value), when: formatDate(one.approved_at, locale.value) }) : null].filter(Boolean);
/** The parts of an employee a version holds, in their order: those without a difference are named in one line. */
const PARTS = ['duties', 'skills', 'level', 'costs', 'rhythm', 'results', 'voice', 'training'];
const stays = computed(() => (told.value.with === null ? [] : PARTS.filter((step) => !told.value.changes.some((one) => one.step === step)).map((step) => t(`workforce.parts.changes.steps.${step}`))));
</script>

<template>
  <WorkforcePage :title="told?.employee ? word('of', { name: inLocale(told.employee, 'name', locale) }) : t('workforce.studio.pages.compare')">
    <template #actions><OpenableLink class="way" :to="`/workforce/studio/versions/${id}`">{{ word('back') }}</OpenableLink></template>
    <RecordState :resource="resource" :title="t('workforce.studio.build.notThere')" :body="t('workforce.studio.build.notThereBody')">
      <div v-if="told" class="parts">
        <div class="sides" :class="{ 'sides--one': sides.length === 1 }" role="group" :aria-label="word('sides')">
          <Piece v-for="(one, n) in sides" :key="one.id" class="side" :hue="n === sides.length - 1 ? 'ink' : null" :class="{ ink: n === sides.length - 1 }">
            <p class="side__n"><span>{{ word('version', { n: '' }) }}</span> <span class="big"><FigureText :value="one.number" kind="count" /></span></p>
            <div><StateMark of="version" :state="one.state" /><p v-for="line in by(one)" :key="line" class="side__by">{{ isolateFigures(line) }}</p></div>
          </Piece>
          <span class="sides__who"><WhoFace v-if="told.employee" :who="whoIs(told.employee)" :size="84" /></span>
        </div>
        <Piece class="says" :hue="told.with && told.material ? 'amber' : null">
          <p>{{ told.with ? word(told.changes.length === 0 ? 'same' : told.material ? 'material' : 'light') : word('firstNote') }}</p>
          <UiField v-if="others.length > 0" :label="word('beside')" for-id="beside"><UiSelect id="beside" v-model="beside" :options="others" :placeholder="word('usual')" /></UiField>
        </Piece>
        <Piece v-if="told.changes.length > 0" as="section" class="differs" :aria-label="told.with ? word('changes', { n: told.version.number, with: told.with.number }) : word('first')">
          <!-- Which two they are stands over it in large; it is told once more only to whoever hears the page. -->
          <h2 :class="{ 'sr-only': told.with }">{{ told.with ? word('changes', { n: told.version.number, with: told.with.number }) : word('first') }}</h2>
          <TwoVersions :changes="told.changes" :is-first="told.with === null" />
          <p v-if="stays.length > 0" class="stays">{{ word('stays', { parts: formatList(stays, locale) }) }}</p>
        </Piece>
        <HistoryPart v-if="told.employee" :one="told.employee" />
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); }
.parts :is(p, h2) { margin: 0; line-height: var(--leading-body); }
/* One colleague, two papers: the face stands where they meet. */
.sides { position: relative; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--frame-gap); }
.sides--one { grid-template-columns: minmax(0, 1fr); }
.side { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-5); padding-block: var(--space-5); padding-inline: var(--space-6) var(--space-8); min-height: 148px; }
.side + .side { padding-inline: var(--space-8) var(--space-6); }
.sides--one .side { padding-inline-end: var(--space-8); }
.side__n { display: flex; align-items: baseline; gap: var(--space-3); font-size: var(--type-2); }
.side__n .big { font-size: var(--figure-great); line-height: var(--leading-tight); }
.side__by { font-size: var(--type-1); color: var(--text-2); }
.sides__who { position: absolute; z-index: 1; inset-block-start: 50%; inset-inline-start: 50%; translate: -50% -50%; padding: var(--space-2); border-radius: 32%; background: var(--page); }
html[dir='rtl'] .sides__who { translate: 50% -50%; }
.sides--one .sides__who { inset-inline: auto var(--space-5); translate: 0 -50% !important; background: none; }
.says { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-6); padding: var(--space-4) var(--space-6); }
.says > p { font-size: var(--type-3); font-weight: var(--weight-name); }
.differs { display: grid; gap: var(--space-5); padding: var(--space-6); }
.differs h2 { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.stays { padding-block-start: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.way { display: inline-flex; align-items: center; min-height: 40px; color: var(--text); font-weight: var(--weight-name); text-decoration-line: underline; }
@media (max-width: 700px) {
    .side, .side + .side { display: grid; justify-content: start; align-content: start; padding: var(--space-4) var(--space-4) var(--space-8); }
    .side__n { display: grid; }
    .sides:not(.sides--one) .sides__who { inset-block-start: auto; inset-block-end: -28px; translate: -50% 0; }
    .says { padding-block-start: var(--space-6); }
    html[dir='rtl'] .sides:not(.sides--one) .sides__who { translate: 50% 0; }
}
</style>
