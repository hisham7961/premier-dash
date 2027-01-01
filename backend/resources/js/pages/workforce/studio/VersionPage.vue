<script setup>
/*
 * One version of an employee as it is written: what comes next and what is still in the way, then the whole of it as one paper in
 * which each part is changed where it stands. Beside it stands the colleague as they will be, changing with every answer, and what
 * they will do, see and cost. Each part is saved by itself; a draft can be left at any time.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Colleague from '../../../components/workforce/studio/Colleague.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NextStage from '../../../components/workforce/studio/NextStage.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RoleStands from '../../../components/workforce/studio/RoleStands.vue';
import SaysPart from '../../../components/workforce/studio/SaysPart.vue';
import StepsBoard from '../../../components/workforce/studio/StepsBoard.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useStudioActs } from '../../../composables/useStudioActs.js';
import { useStudioWords } from '../../../composables/useStudioWords.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { hasTerms, whoIs, withNamed } from '../../../lib/workforce/studio.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.${key}`, values);
const route = useRoute();
const id = Number(route.params.version);
const router = useRouter();
const api = useWorkforceApi();

const record = useWorkforceResource((ask) => ask(`/versions/${id}/builder`));
const told = computed(() => record.data.value?.data ?? null);
const writes = computed(() => told.value?.version.may.includes('write') ?? false);
const { words, choices, office: here } = useStudioWords({ writes: () => writes.value, ready: () => told.value !== null });
const preview = useWorkforceResource((ask) => ask(`/versions/${id}/preview`), { also: () => told.value?.employee.lock_version ?? null, ready: () => told.value !== null });

const who = computed(() => (told.value ? whoIs(told.value.employee) : null));
/** Its name and its place are its own, and no part of a version of somebody who has terms in force already. */
const goesOn = computed(() => told.value !== null && hasTerms(told.value.employee));
const steps = computed(() => told.value.steps.filter(({ key }) => !goesOn.value || !writes.value || key !== 'who'));
const office = computed(() => {
    const { responsible, reviewer, manager } = told.value.employee;
    const people = [responsible, reviewer, manager].filter((one) => one?.kind === 'person' && !here.value.people.some(({ id: known }) => known === one.id));
    const employees = [reviewer, manager].filter((one) => one?.kind === 'employee' && !here.value.employees.some(({ id: known }) => known === one.id));

    return { ...here.value, skills: withNamed(here.value.skills, told.value.names.skills), people: [...here.value.people, ...people], employees: [...here.value.employees.filter((one) => one.id !== told.value.employee.id), ...employees], termsOnly: writes.value && goesOn.value, keepsInstructions: told.value.kept_from_you };
});

const board = ref(null);
const again = () => record.load();
const { dialog, move, discard, goOnFrom } = useStudioActs(again);

/** A step may be of the employee, of its place and of the version: each goes to its address, one after the other. */
async function send({ words: named, place, terms }) {
    let seen = told.value.employee.lock_version;
    const deployment = `/deployments/${told.value.employee.id}`;
    const put = async (to, body) => { seen = (await api.put(to, { lock_version: seen, ...body })).data.lock_version; };

    try {
        if (named) await put(deployment, named);
        if (place) await put(`${deployment}/place`, place);
        if (terms) await put(`/versions/${id}`, { terms });
    } finally {
        // Also where it was refused: what another one saved meanwhile is what the next try is made upon.
        await record.load();
    }
}
/** What is in the boxes and not saved yet: the colleague beside them is shown with it. */
const saying = ref(null);
const shown = computed(() => {
    const { name_en: name, name_ar: nameAr, title_en: title, title_ar: titleAr, look } = saying.value?.words ?? {};

    return { ...who.value, ...(saying.value?.words ? { name, name_ar: nameAr, title, title_ar: titleAr, look: look ?? who.value.look } : {}) };
});
const terms = computed(() => ({ ...Object.assign({}, ...told.value.steps.map((one) => one.terms)), ...saying.value?.terms }));
const notes = computed(() => [word('build.version', { n: told.value.version.number }), told.value.begun_from?.of ? word('new.from', { what: inLocale(told.value.begun_from.what, 'name', locale.value), name: inLocale(told.value.begun_from.of, 'name', locale.value) }) : null].filter(Boolean));
/** The paper comes a moment after what is missing: a part that is asked for before it stands there waits for it in the address. */
const settle = (key) => (board.value ? board.value.open(key) : router.push({ query: { ...route.query, step: key } }));
const isWriting = computed(() => writes.value && steps.value.some(({ key }) => key === route.query.step));
</script>

<template>
  <WorkforcePage :title="told ? inLocale(told.employee, 'name', locale) : word('pages.version')" :subtitle="told ? inLocale(told.employee, 'title', locale) : null">
    <template v-if="told" #actions>
      <UiButton v-if="writes && told.version.number > 1" @click="discard(told, () => router.push('/workforce/studio'))">{{ word('acts.discard.act') }}</UiButton>
      <OpenableLink class="way" :to="who.to">{{ word('build.employee') }}</OpenableLink>
    </template>
    <RecordState :resource="record" :title="word('build.notThere')" :body="word('build.notThereBody')">
      <template #coming="{ state, closed, again }"><PageComing form="paper" :state="state" :told="closed" @retry="again" /></template>
      <div v-if="told" class="build" :class="{ 'build--writing': isWriting }">
        <NextStage v-if="!isWriting" class="build__next" :told="told" :opening="dialog.opening.value" :writes="writes" @move="(next) => move(next, told)" @step="settle">
          <UiButton v-if="told.version.may.includes('next_version')" variant="primary" :loading="dialog.opening.value === 'next_version'" @click="goOnFrom(told, (answer) => router.push(`/workforce/studio/versions/${answer.data.id}`))">{{ word('acts.next_version.act') }}</UiButton>
          <OpenableLink v-if="told.version.number > 1" class="way" :to="`/workforce/studio/versions/${id}/compare`">{{ word('build.compare') }}</OpenableLink>
        </NextStage>
        <div class="build__steps">
          <p v-if="!writes" class="build__note">{{ word(`build.closed.${told.version.state === 'draft' ? 'draft' : 'other'}`) }}</p>
          <p v-else-if="goesOn && !isWriting" class="build__note">{{ word('build.laterVersion') }}</p>
          <ResourceState :resource="words" :rows="8">
            <StepsBoard v-if="choices" ref="board" :steps="steps" :choices="choices" :office="office" :names="told.names" :writes="writes" :send="send" may-reset @opened="words.load()" @saying="(said) => { saying = said; }" />
          </ResourceState>
        </div>
        <aside class="build__beside">
          <Colleague :who="shown" :terms="terms" :levels="choices?.levels ?? []" :notes="notes">
            <FoldedPart v-if="isWriting" :label="word('new.does')"><ResourceState :resource="preview" :rows="3"><SaysPart v-if="preview.data.value" :says="preview.data.value.data.says" /></ResourceState></FoldedPart>
          </Colleague>
          <template v-if="!isWriting">
            <WorkforceRegion v-if="told.role.needs.length > 0 || told.role.skills.of > 0" :title="word('new.needs')"><RoleStands :role="told.role" /></WorkforceRegion>
            <WorkforceRegion :title="word('new.does')" :resource="preview" :rows="4">
              <SaysPart :says="preview.data.value.data.says" />
              <OpenableLink class="way" :to="`/workforce/studio/versions/${id}/preview`">{{ word('build.wholePreview') }}</OpenableLink>
            </WorkforceRegion>
          </template>
        </aside>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.build { display: grid; grid-template-columns: minmax(0, 1fr) 340px; grid-template-rows: auto 1fr; gap: var(--frame-gap); align-items: start; }
.build__next, .build__steps { grid-column: 1; min-width: 0; }
.build__beside { grid-column: 2; grid-row: 1 / span 2; align-self: stretch; display: grid; align-content: start; gap: var(--frame-gap); min-width: 0; }
/* While something is written the colleague goes down the paper with the question. */
.build--writing .build__beside > * { position: sticky; inset-block-start: calc(var(--frame-bar) + var(--space-6)); }
.build__note { margin: 0 0 var(--space-3); padding-inline: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.way { display: inline-flex; align-items: center; min-height: 40px; color: var(--text); font-weight: var(--weight-name); text-decoration-line: underline; }
@media (max-width: 1100px) { .build { grid-template-columns: minmax(0, 1fr); } .build__beside { grid-column: 1; grid-row: auto; } .build--writing .build__beside > * { position: relative; inset-block-start: 0; }
    /* Whose paper it is stands before the paper, and what follows from it after it. While a step is written the question leads. */
    .build:not(.build--writing) .build__beside { display: contents; } .build:not(.build--writing) .build__beside > :first-child { order: 1; } .build:not(.build--writing) .build__steps { order: 2; } .build:not(.build--writing) .build__beside > :not(:first-child) { order: 3; } }
</style>
