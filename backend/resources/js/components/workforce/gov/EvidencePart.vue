<script setup>
/*
 * What a request rests on. For a version its test, for work what it read and what it made so far, for
 * permissions what they are for. Where nothing was tested or nothing is there yet, that is what is said.
 * A lesson is told in full under it, so here stands what is known of the request itself, with the way to the lesson.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { limitSays } from '../../../lib/workforce/cost.js';
import { isolateFigures } from '../../figureText.js';
import { namesOf, sentenceOf } from '../../../lib/workforce/gov.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    request: { type: Object, required: true },
    /** What is known of the request, where the piece says that in place of evidence told elsewhere on the page. */
    told: { type: Array, default: null },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.evidence.${key}`, values);
const about = computed(() => props.request.about);
const listed = (many) => formatList(namesOf(many, locale.value), locale.value) || null;

const UNITS = ['seconds', 'pages', 'tokens'];
const limits = computed(() => UNITS.filter((unit) => Number(about.value.limits?.[unit]) > 0).map((unit) => limitSays(unit, 'run', about.value.limits[unit], t, tn, locale.value)));
/** The parts of a plan or of a result, each with whoever it is given to or came from. */
const parts = computed(() => (about.value?.parts ?? []).map((one, at) => ({
    key: String(at), label: inLocale(one, 'title', locale.value), value: inLocale(one.employee, 'name', locale.value) ?? word('nobody'), sentence: true,
})));
const ofAProject = computed(() => ['plan', 'project_result'].includes(about.value?.kind));
const facts = computed(() => {
    const one = about.value;
    if (one?.kind === 'version') {
        const { test } = one;

        return [
            { key: 'test', label: word('test'), value: word(test.passed === null ? 'untested' : test.passed ? 'passed' : 'failed'), sentence: true, note: sentenceOf(test.why, locale.value) },
            { key: 'at', label: word('testedAt'), value: test.at && formatDateTime(test.at, locale.value) },
            { key: 'covers', label: word('covers'), value: listed(test.covers), sentence: true },
        ];
    }
    if (one?.kind === 'work') {
        return [
            { key: 'risk', label: word('risk'), value: t(`workforce.parts.risk.${one.risk}`), sentence: true },
            { key: 'sources', label: word('sources'), value: listed(one.sources), sentence: true },
            { key: 'limits', label: word('limits'), value: formatList(limits.value, locale.value) || null, sentence: true },
        ];
    }

    return [];
});
const missing = computed(() => (about.value?.kind === 'version' ? about.value.missing.map((one) => sentenceOf(one, locale.value)) : []));
const way = computed(() => (about.value?.kind === 'work' ? { to: `/workforce/work/${about.value.id}`, says: word('toWork') }
    : about.value?.kind === 'version' ? { to: `/workforce/employees/${about.value.employee?.id}`, says: word('toEmployee') }
        : about.value?.kind === 'lesson' ? { to: `/workforce/lessons/${about.value.id}`, says: word('toLesson') }
        : ofAProject.value ? { to: about.value.to, says: word('toProject') }
        : about.value?.order_id ? { to: `/workforce/work/${about.value.order_id}`, says: word('toWork') } : null));
</script>

<template>
  <WorkforceRegion v-if="about" :title="told ? t('workforce.gov.approval.facts') : word('title')">
    <div class="rests">
      <FactList v-if="told" :facts="told" />
      <FactList v-if="facts.length > 0" :facts="facts" />
      <p v-if="about.kind === 'work' && Number(about.limits?.money) > 0" class="rests__money"><span>{{ word('atMost') }}</span> <MoneyText :value="about.limits.money" :currency="about.limits.currency" /></p>
      <div v-if="missing.length > 0" class="rests__missing"><p>{{ word('missing') }}</p><ul><li v-for="one in missing" :key="one">{{ isolateFigures(one) }}</li></ul></div>
      <div v-if="parts.length > 0" class="rests__parts"><p>{{ word(about.kind === 'plan' ? 'givenTo' : 'cameFrom') }}</p><FactList :facts="parts" /></div>
      <p v-if="(['work', 'lesson'].includes(about.kind) || ofAProject) && request.status === 'pending' && !about.is_the_same" class="rests__missing">{{ word(about.kind === 'lesson' ? 'movedLesson' : 'moved') }}</p>
      <p v-if="about.kind === 'grant'" class="rests__quiet">{{ word(about.asked_by_itself ? 'grantItself' : 'grant') }}</p>
      <slot />
      <OpenableLink v-if="way" class="rests__way" :to="way.to">{{ way.says }}</OpenableLink>
    </div>
  </WorkforceRegion>
</template>

<style scoped>
.rests { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.rests p, .rests ul { margin: 0; }
.rests__quiet, .rests__money span { color: var(--text-muted); }
.rests__missing { padding: var(--space-3) var(--space-3); color: var(--warning-text); background: var(--warning-tint); border-radius: var(--radius-sm); }
.rests__missing ul { padding-inline-start: var(--space-4); }
.rests__way { display: inline-flex; align-items: center; min-height: 40px; width: fit-content; font-weight: 500; color: var(--brand-ink); }
</style>
