<script setup>
/*
 * Taking somebody in: whom to begin with, who it is, and where. Three questions, each with an answer already in it. Beside them
 * stands the colleague as they will be, changing with every answer, and what they would do, see and cost. What still stands between
 * them and their first work is said over the button. Nobody is made before the last question is answered, and then there is a draft
 * that everything else can be changed in.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AdviceReasons from '../../../components/workforce/quality/AdviceReasons.vue';
import BeginWith from '../../../components/workforce/studio/BeginWith.vue';
import Colleague from '../../../components/workforce/studio/Colleague.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Piece from '../../../components/layout/Piece.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RoleStands from '../../../components/workforce/studio/RoleStands.vue';
import SaysPart from '../../../components/workforce/studio/SaysPart.vue';
import StepForm from '../../../components/workforce/studio/StepForm.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useAdvice } from '../../../composables/useAdvice.js';
import { useStudioWords } from '../../../composables/useStudioWords.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

/** What `?from=role:cfo` begins with, by the name the server has for it. */
const SENT_AS = { role: 'role', template: 'template_id', copy: 'copy_of_deployment_id', shared: 'shared_employee_id' };

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.${key}`, values);
const route = useRoute();
const router = useRouter();
const office = useWorkforceApi();

const from = computed(() => {
    const [what, which] = String(route.query.from ?? '').split(/:(.*)/s);
    if (what === 'own') return {};

    return SENT_AS[what] && which ? { [SENT_AS[what]]: what === 'role' ? which : Number(which) } : null;
});
const asked = computed(() => ({ ...from.value, ...(route.query.for ? { for_user_id: Number(route.query.for) } : {}), ...(route.query.kind === 'shared' ? { kind: 'shared' } : {}) }));
/** Where an advice led here, what speaks for it stands beside the questions. */
const advised = useAdvice();
advised.begin(() => {});
const beginning = useWorkforceResource((ask) => ask('/studio/beginning', asked.value), { also: () => asked.value, ready: () => from.value !== null });
const { words, choices, office: here } = useStudioWords({ ready: () => from.value !== null });

const told = computed(() => (from.value === null ? null : beginning.data.value?.data ?? null));
/** What was answered so far. It is sent at once with the last answer. */
const said = ref({});
/** What stands in the boxes before it is answered. */
const saying = ref(null);
const isShared = computed(() => 'shared_employee_id' in (from.value ?? {}));
const QUESTIONS = ['who', 'where'];
const at = ref('who');
const made = ref(false);

watch(() => JSON.stringify(asked.value), () => { said.value = {}; saying.value = null; at.value = isShared.value ? 'where' : 'who'; }, { immediate: true });
useUnsaved(() => !made.value && Object.keys(said.value).length > 0);

const stepAt = (key) => told.value.steps.find((one) => one.key === key);
/** The step with what was answered in it before, so that going back finds it as it was left. A usual name somebody here has already is not filled in, and is called so. */
const step = computed(() => {
    const own = stepAt(at.value);
    const answered = at.value === 'who' ? said.value.words : said.value.place;
    const missing = at.value === 'who' ? told.value.name.map(({ code, en, ar }) => (code === 'name_is_taken' && !own.words?.name_en && !own.words?.name_ar ? { key: code, said: word('new.usualTaken'), said_ar: word('new.usualTaken') } : { key: code, said: en, said_ar: ar })) : own.missing;

    return { ...own, words: { ...own.words, ...answered }, terms: { ...own.terms, ...(at.value === 'where' ? said.value.terms : {}) }, missing: answered ? [] : missing };
});
const who = computed(() => {
    const now = { ...stepAt('who').words, ...said.value.words, ...saying.value?.words };

    return { being: 'ai', look: now.look, name: now.name_en, name_ar: now.name_ar, title: now.title_en, title_ar: now.title_ar };
});
const lacks = computed(() => told.value.steps.filter(({ key, missing }) => !QUESTIONS.includes(key) && missing.length > 0).flatMap(({ missing }) => missing.map((one) => inLocale(one, 'said', locale.value))));

const terms = computed(() => ({ ...Object.assign({}, ...told.value.steps.map((one) => one.terms)), ...said.value.terms, ...saying.value?.terms }));
const notes = computed(() => (told.value.begun_from?.of ? [word('new.from', { what: inLocale(told.value.begun_from.what, 'name', locale.value), name: inLocale(told.value.begun_from.of, 'name', locale.value) })] : []));

async function answer(one) {
    said.value = { ...said.value, ...one, terms: { ...said.value.terms, ...one.terms } };
    if (at.value === 'who') return;

    const { data } = await office.post('/employees', {
        ...asked.value, ...(route.query.proposal ? { proposal: String(route.query.proposal) } : {}),
        ...said.value.words, place: said.value.place, terms: said.value.terms,
    });
    made.value = true;
    await advised.done();
    router.push(`/workforce/studio/versions/${data.open_version.id}`);
}
const goOn = () => { saying.value = null; if (at.value === 'who') at.value = 'where'; };
const choose = (query) => router.push({ query: { ...route.query, from: undefined, for: undefined, proposal: undefined, kind: undefined, advice: undefined, ...query } });
</script>

<template>
  <WorkforcePage :title="word('pages.new')" :subtitle="from === null ? word('new.subtitle') : null">
    <BeginWith v-if="from === null" @choose="choose" />
    <ResourceState v-else :resource="beginning">
      <template #coming="{ state, closed, again }"><PageComing class="new__coming" form="paper" :state="state" :told="closed" @retry="again" /></template>
      <div v-if="told" class="new">
        <Piece as="section" class="new__ask">
          <AdviceReasons v-if="advised.advice.value" :reasons="advised.reasons()" />
          <ResourceState :resource="words" :rows="10">
            <p class="new__count">{{ word('new.of', { n: at === 'who' ? 2 : 3 }) }}</p>
            <h2>{{ word(`asks.${at}.ask`) }}</h2>
            <StepForm v-if="choices" :key="`${at} ${JSON.stringify(asked)}`" :step="step" :choices="choices" :office="here" :send="answer" :action="word(at === 'who' ? 'new.goOn' : 'new.make')" @done="goOn" @saying="(now) => { saying = now; }">
              <template #before>
                <div class="new__until">
                  <p>{{ word('new.notYet') }}</p>
                  <p v-if="told.approved_by">{{ word(told.approved_by.named.length > 0 ? 'new.approvedBy' : 'new.approvedByGoverning', { field: inLocale(told.approved_by.field, 'name', locale), who: formatList(told.approved_by.named.map(({ name }) => name), locale) }) }}</p>
                </div>
              </template>
              <template #aside><UiButton @click="at === 'who' || isShared ? choose({}) : (at = 'who')">{{ word('new.back') }}</UiButton></template>
            </StepForm>
          </ResourceState>
        </Piece>
        <aside class="new__beside">
          <Colleague :who="who" :terms="terms" :levels="choices?.levels ?? []" :notes="notes" />
          <WorkforceRegion v-if="lacks.length > 0" :title="word('new.later')"><ul class="new__lacks"><li v-for="line in lacks" :key="line">{{ line }}</li></ul></WorkforceRegion>
          <WorkforceRegion v-if="told.role.needs.length > 0 || told.role.skills.of > 0" :title="word('new.needs')"><RoleStands :role="told.role" /></WorkforceRegion>
          <WorkforceRegion :title="word('new.does')"><SaysPart :says="told.says" /></WorkforceRegion>
        </aside>
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.new__coming { --coming-side: 372px; }
.new { display: grid; grid-template-columns: minmax(0, 1fr) 372px; gap: var(--frame-gap); align-items: start; }
.new__ask { padding: var(--space-6); }
.new__ask p { margin: 0; line-height: var(--leading-body); }
.new__count { font-size: var(--type-1); color: var(--text-2); }
.new__ask h2 { margin: var(--space-1) 0 var(--space-3); font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.new__until { display: grid; gap: var(--space-1); padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--up); font-size: var(--type-1); }
.new__beside { display: grid; gap: var(--frame-gap); min-width: 0; }
.new__lacks { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-1); line-height: var(--leading-body); }
@media (max-width: 1100px) { .new { grid-template-columns: minmax(0, 1fr); } }
</style>
