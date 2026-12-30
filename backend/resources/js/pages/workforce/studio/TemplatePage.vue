<script setup>
/*
 * One template of the office as one paper, each part changed where it stands; beside it what somebody begun from it would have, who was
 * begun from it, how it stands here and its versions.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import Colleague from '../../../components/workforce/studio/Colleague.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RoleStands from '../../../components/workforce/studio/RoleStands.vue';
import StepsBoard from '../../../components/workforce/studio/StepsBoard.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { TERMS_OF, whoIs, withNamed } from '../../../lib/workforce/studio.js';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useStudioWords } from '../../../composables/useStudioWords.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWhatWasRead } from '../../../composables/useWhatWasRead.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.templates.${key}`, values);
const id = Number(useRoute().params.template);
const api = useWorkforceApi();
const record = useWorkforceResource((ask) => ask(`/studio/templates/${id}`));
const told = computed(() => record.data.value?.data ?? null);
const may = (act) => told.value?.may.includes(act) ?? false;
const own = (row, what = 'name') => inLocale(row, what, locale.value);
const openable = useOpenable();
/** Where somebody is begun with it, for whoever may and can go there. */
const begins = computed(() => (may('begin') ? openable({ path: '/workforce/studio/new', query: { from: `template:${id}` } }) : null));
const { words, choices, office: here } = useStudioWords({ writes: () => may('change'), ready: () => told.value !== null });

/** The same steps as an employee has, without its name and place, its money and the people in it. What it does leads; whom it is made for, often left open, closes it. */
const steps = computed(() => choices.value.steps.filter(({ key }) => key in TERMS_OF).sort((a, b) => (a.key === 'where') - (b.key === 'where')).map((one) => ({ ...one, ...(one.key === 'where' ? { name: word('madeFor'), name_ar: word('madeFor') } : {}), terms: Object.fromEntries(TERMS_OF[one.key].map((key) => [key, told.value.terms[key]])), missing: [], thoughts: [] })));
const office = computed(() => ({ ...here.value, skills: withNamed(here.value.skills, told.value.names.skills), people: [], termsOnly: true, withoutMoney: true, keepsInstructions: told.value.has_instructions && told.value.terms.instructions === null }));

/** What is in the boxes and not saved yet. */
const saying = ref(null);
const terms = computed(() => { const { budget, ...now } = { ...told.value.terms, ...saying.value?.terms }; return now; });

async function send({ terms }) {
    try {
        await api.put(`/studio/templates/${id}`, { lock_version: told.value.lock_version, terms });
    } finally {
        await record.load();
    }
}
const dialog = useDialog(() => record.load());
const read = useWhatWasRead(() => told.value?.lock_version, () => record.load());
const rename = () => dialog.ask(read.asked({
    title: word('rename'), body: word('renameBody'), action: t('app.save'), said: word('isSaved'),
    fields: [{ key: 'title', type: 'both', label: word('title'), required: 'either' }, { key: 'about', type: 'bothLong', label: word('about') }],
    held: { title: told.value.title, title_ar: told.value.title_ar, about: told.value.about, about_ar: told.value.about_ar },
    send: ({ title, title_ar, about, about_ar }) => read.send((seen) => api.put(`/studio/templates/${id}`, { lock_version: seen, title_en: title ?? null, title_ar: title_ar ?? null, about_en: about ?? null, about_ar: about_ar ?? null })),
}));
const turn = (act) => dialog.ask(read.asked({ title: word(`${act}.title`, { name: own(told.value, 'title') }), body: word(`${act}.body`), action: word(`${act}.act`), said: word(`${act}.done`), danger: act === 'close', send: () => read.send((seen) => api.post(`/studio/templates/${id}/${act}`, { lock_version: seen })) }));
</script>

<template>
  <WorkforcePage :title="told ? own(told, 'title') : t('workforce.studio.pages.template')" :subtitle="told ? own(told, 'about') : null">
    <template v-if="told" #actions>
      <UiButton v-if="may('close')" variant="ghost" @click="turn('close')">{{ word('close.act') }}</UiButton>
      <UiButton v-if="may('reopen')" @click="turn('reopen')">{{ word('reopen.act') }}</UiButton>
      <UiButton v-if="may('change')" @click="rename">{{ word('rename') }}</UiButton>
      <UiButton v-if="begins" variant="primary" :to="begins">{{ word('begin') }}</UiButton>
    </template>
    <RecordState :resource="record" :title="word('notThere')" :body="word('notThereBody')">
      <template #coming="{ state, closed, again }"><PageComing form="paper" :state="state" :told="closed" @retry="again" /></template>
      <div v-if="told" class="template">
        <p v-if="told.closed_at" class="quiet" role="status">{{ word('isClosed', { when: formatDate(told.closed_at, locale) }) }}</p>
        <p v-else-if="may('change')" class="quiet">{{ word('changeNote') }}</p>
        <div class="template__steps">
          <ResourceState :resource="words" :rows="8"><StepsBoard v-if="choices" :steps="steps" :choices="choices" :office="office" :names="told.names" :writes="may('change')" :send="send" @saying="(said) => { saying = said; }" /></ResourceState>
        </div>
        <aside class="template__beside">
          <Colleague :terms="terms" :levels="choices?.levels ?? []" :label="own(told, 'title')"><div class="begun"><h2>{{ word('employees') }}</h2><ul v-if="told.employees.length > 0"><li v-for="one in told.employees" :key="one.id"><WhoLine :who="whoIs(one)" /></li></ul><p v-else>{{ word('noEmployees') }}</p></div></Colleague>
          <WorkforceRegion :title="t('workforce.studio.new.needs')"><RoleStands :role="told.here" /></WorkforceRegion>
          <WorkforceRegion :title="word('versions')"><ul><li v-for="one in told.versions" :key="one.number">{{ isolateFigures(word('versionBy', { n: one.number, name: own(one.made_by) ?? '', when: formatDate(one.at, locale) })) }}</li></ul></WorkforceRegion>
        </aside>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.template { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: var(--frame-gap); align-items: start; }
.template__steps { min-width: 0; }
.template__beside { display: grid; gap: var(--frame-gap); min-width: 0; }
.template__beside ul { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-3); line-height: var(--leading-body); }
.begun { display: grid; gap: var(--space-3); }
.begun :is(h2, p) { margin: 0; line-height: var(--leading-body); }
.begun h2 { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.begun p { font-size: var(--type-1); color: var(--text-2); }
.quiet { grid-column: 1 / -1; margin: 0; padding-inline: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 1100px) { .template { grid-template-columns: minmax(0, 1fr); }
    /* What somebody would get out of it stands before the paper, how it stands here and its versions after it. */
    .template__beside { display: contents; } .template__steps { order: 2; } .template__beside > :first-child { order: 1; } .template__beside > :not(:first-child) { order: 3; }
}
</style>
