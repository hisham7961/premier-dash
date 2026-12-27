<script setup>
/*
 * Taking somebody in: whom to begin with, who it is, and where. Three questions, each with an answer already in it, and
 * beside them in words what this employee would do, see and cost. Nobody is made before the last one is answered, and
 * then there is a draft that everything else can be changed in.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AdviceReasons from '../../../components/workforce/quality/AdviceReasons.vue';
import BeginWith from '../../../components/workforce/studio/BeginWith.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RoleStands from '../../../components/workforce/studio/RoleStands.vue';
import SaysPart from '../../../components/workforce/studio/SaysPart.vue';
import StepForm from '../../../components/workforce/studio/StepForm.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoFace from '../../../components/workforce/shared/WhoFace.vue';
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
const isShared = computed(() => 'shared_employee_id' in (from.value ?? {}));
const QUESTIONS = ['who', 'where'];
const at = ref('who');
const made = ref(false);

watch(() => JSON.stringify(asked.value), () => { said.value = {}; at.value = isShared.value ? 'where' : 'who'; }, { immediate: true });
useUnsaved(() => !made.value && Object.keys(said.value).length > 0);

const stepAt = (key) => told.value.steps.find((one) => one.key === key);
/** The step with what was answered in it before, so that going back finds it as it was left. */
const step = computed(() => {
    const own = stepAt(at.value);
    const answered = at.value === 'who' ? said.value.words : said.value.place;
    const missing = at.value === 'who' ? told.value.name.map(({ code, en, ar }) => ({ key: code, said: en, said_ar: ar })) : own.missing;

    return { ...own, words: { ...own.words, ...answered }, terms: { ...own.terms, ...(at.value === 'where' ? said.value.terms : {}) }, missing: answered ? [] : missing };
});
const who = computed(() => {
    const now = { ...stepAt('who').words, ...said.value.words };

    return { being: 'ai', look: now.look, name: now.name_en, name_ar: now.name_ar, title: now.title_en, title_ar: now.title_ar };
});
const lacks = computed(() => told.value.steps.filter(({ key, missing }) => !QUESTIONS.includes(key) && missing.length > 0).flatMap(({ missing }) => missing.map((one) => inLocale(one, 'said', locale.value))));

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
const goOn = () => { if (at.value === 'who') at.value = 'where'; };
const choose = (query) => router.push({ query: { ...route.query, from: undefined, for: undefined, proposal: undefined, kind: undefined, advice: undefined, ...query } });
</script>

<template>
  <WorkforcePage :title="word('pages.new')" :subtitle="from === null ? word('new.subtitle') : null">
    <BeginWith v-if="from === null" @choose="choose" />
    <div v-else class="new">
      <section class="new__ask">
        <AdviceReasons v-if="advised.advice.value" :reasons="advised.reasons()" />
        <ResourceState :resource="beginning" :rows="6">
          <ResourceState v-if="told" :resource="words" :rows="6">
            <p class="new__count">{{ word('new.of', { n: at === 'who' ? 2 : 3 }) }}</p>
            <h2>{{ word(`asks.${at}.ask`) }}</h2>
            <StepForm v-if="choices" :key="`${at} ${JSON.stringify(asked)}`" :step="step" :choices="choices" :office="here" :send="answer" :action="word(at === 'who' ? 'new.goOn' : 'new.make')" @done="goOn">
              <template #aside><UiButton @click="at === 'who' || isShared ? choose({}) : (at = 'who')">{{ word('new.back') }}</UiButton></template>
            </StepForm>
          </ResourceState>
        </ResourceState>
      </section>
      <aside v-if="told" class="new__who" :aria-label="word('new.preview')">
        <div class="new__face">
          <WhoFace :who="who" :size="84" />
          <p><strong><bdi>{{ inLocale(who, 'name', locale) ?? word('new.noName') }}</bdi></strong><span>{{ inLocale(who, 'title', locale) ?? word('new.noTitle') }}</span><small v-if="told.begun_from?.of">{{ word('new.from', { what: inLocale(told.begun_from.what, 'name', locale), name: inLocale(told.begun_from.of, 'name', locale) }) }}</small></p>
        </div>
        <h3>{{ word('new.does') }}</h3>
        <SaysPart :says="told.says" />
        <template v-if="told.role.needs.length > 0 || told.role.skills.of > 0"><h3>{{ word('new.needs') }}</h3><RoleStands :role="told.role" /></template>
        <template v-if="lacks.length > 0"><h3>{{ word('new.later') }}</h3><ul class="new__lacks"><li v-for="line in lacks" :key="line">{{ line }}</li></ul></template>
        <p v-if="told.approved_by" class="new__quiet">{{ word(told.approved_by.named.length > 0 ? 'new.approvedBy' : 'new.approvedByGoverning', { field: inLocale(told.approved_by.field, 'name', locale), who: formatList(told.approved_by.named.map(({ name }) => name), locale) }) }}</p>
        <p class="new__quiet">{{ word('new.notYet') }}</p>
      </aside>
    </div>
  </WorkforcePage>
</template>

<style scoped>
.new { display: grid; grid-template-columns: minmax(0, 7fr) minmax(280px, 4fr); gap: var(--space-6); align-items: start; }
.new__ask { min-width: 0; max-width: 680px; }
.new__count { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.new__ask h2 { font-weight: 500; margin: var(--space-1) 0 var(--space-2); font-size: var(--type-4); line-height: var(--leading-head); }
.new__who { min-width: 0; padding: var(--space-5); border-radius: var(--radius-lg); background: var(--surface); }
.new__who h3 { font-weight: 500; margin: var(--space-4) 0 var(--space-2); font-size: var(--type-1); }
.new__face { display: flex; align-items: center; gap: var(--space-4); }
.new__face p { display: grid; gap: var(--space-1); margin: 0; line-height: var(--leading-body); }
.new__face strong { font-size: var(--type-3); }
.new__face small, .new__quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.new__quiet { margin: var(--space-3) 0 0; }
.new__lacks { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-1); line-height: var(--leading-body); }
@media (max-width: 1000px) { .new { grid-template-columns: minmax(0, 1fr); gap: var(--space-5); } }
</style>
