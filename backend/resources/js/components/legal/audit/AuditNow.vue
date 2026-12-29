<script setup>
/* What stands open in one company's books after the last run of the checks. */
import { computed, ref } from 'vue';
import AuditBar from './AuditBar.vue';
import AuditFile from './AuditFile.vue';
import AuditOutcomes from './AuditOutcomes.vue';
import ChecksSkyline from './ChecksSkyline.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import Gripping from '../../layout/Gripping.vue';
import RefusalNote from '../RefusalNote.vue';
import RunProgress from './RunProgress.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import WorstChecks from './WorstChecks.vue';
import { audit as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useBooksOf } from '../../../composables/useBooks.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLanguage, madeCount } from '../../../lib/legalAudit.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({ answer: { type: Object, required: true } });
const emit = defineEmits(['choose', 'again']);

const { t, tn, locale } = useI18n();
const { entityId, address } = useBooksOf();
const ui = useUiStore();
const act = useAct();

const books = computed(() => props.answer.data);
const meta = computed(() => props.answer.meta);
const company = computed(() => books.value.company);
const last = computed(() => books.value.last_run);
const recentIsRunning = computed(() => books.value.running.some((run) => run.span === 'recent'));

const number = (value) => formatNumber(value, { locale: locale.value });
const many = (key, count) => tn(`legal.audit.${key}`, count, { n: number(count) });

const openOf = (check) => check.open;
const urgent = computed(() => books.value.checks.filter((check) => check.severity === 'urgent' && check.open > 0));

const scope = computed(() => (last.value === null ? [] : [
    t('legal.audit.made', { done: number(madeCount(books.value.checks)), total: number(books.value.checks.length) }),
    books.value.explained > 0 && many('explained', books.value.explained),
    t('legal.audit.lookedAt', { when: formatDateTime(last.value.finished_at, locale.value) }),
].filter(Boolean).map(isolateFigures)));

const mayRun = computed(() => meta.value.may.run && !recentIsRunning.value);

const checkPage = (check) => ({ name: 'legal.audit.check', params: { check: check.check }, query: { ...address.value, company: company.value.id } });

async function runNow() {
    if (await act.run(() => api.startRun(entityId.value, { company_id: company.value.id, span: 'recent' }))) emit('again');
}

async function stop(run) {
    if (await act.run(() => api.stopRun(entityId.value, run.id))) {
        ui.toast(t('legal.audit.stopped'), 'success');
        emit('again');
    }
}

const about = computed(() => [
    t('legal.audit.aboutOpen'),
    t('legal.audit.aboutNew'),
    inLanguage(locale.value, meta.value.not_an_audit_opinion, meta.value.not_an_audit_opinion_ar),
    inLanguage(locale.value, meta.value.source_is_read_only, meta.value.source_is_read_only_ar),
]);

const saving = ref(false);
</script>

<template>
  <AuditBar v-if="books.companies.length > 1 || books.companies_not_open > 0" :companies="books.companies" :company-id="company.id" :not-open="books.companies_not_open" @choose="emit('choose', $event)" />

  <RefusalNote :reasons="act.refusals.value" />
  <RunProgress v-for="run in books.running" :key="run.id" :run="run" :may-stop="meta.may.run" :stopping="act.busy.value" @stop="stop(run)" />

  <Tile v-if="last === null" rank="lead" :title="t('legal.audit.open')">
    <p class="lead lead--words big">{{ t('legal.audit.never') }}</p>
    <p class="said">{{ t('legal.audit.neverBody') }}</p>
    <div v-if="mayRun" class="push"><UiButton variant="signal" :loading="act.busy.value" @click="runNow">{{ t('legal.audit.runNow') }}</UiButton></div>
  </Tile>

  <Gripping v-else form="step" :wide="8" :reach="120" :rows="[220, 200]">
    <template #lead="{ grips }">
      <Tile rank="lead" :grips="grips" :title="t('legal.audit.open')">
        <p class="lead big">{{ number(books.open) }}</p>
        <p v-if="books.new > 0" class="said">{{ isolateFigures(many('fresh', books.new)) }}</p>
        <ChecksSkyline class="push" :checks="books.checks" :of="openOf" :to="checkPage" />
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile v-if="urgent.length > 0" hue="coral" :grips="grips" :title="isolateFigures(many('urgent', books.urgent))">
        <WorstChecks class="push" :checks="urgent" :of="openOf" :to="checkPage" />
      </Tile>
      <Tile v-else hue="sky" :grips="grips" :title="t('legal.audit.check.last')"><p class="said said--first">{{ scope[0] }}</p></Tile>
    </template>
    <Tile :title="t('legal.audit.check.last')" :period="isolateFigures(formatDateRange(last.from, last.to, locale))">
      <ul class="lines">
        <li v-if="books.companies.length === 1"><bdi>{{ company.name }}</bdi></li>
        <li v-for="line in scope" :key="line">{{ line }}</li>
      </ul>
      <div v-if="mayRun || meta.may.export" class="acts push">
        <UiButton v-if="mayRun" variant="secondary" size="sm" :loading="act.busy.value" @click="runNow">{{ t('legal.audit.runNow') }}</UiButton>
        <UiButton v-if="meta.may.export" variant="ghost" size="sm" @click="saving = true">{{ t('legal.audit.file.action') }}</UiButton>
      </div>
    </Tile>
  </Gripping>

  <AuditOutcomes
    v-if="last !== null"
    :title="t('legal.audit.found')"
    :checks="books.checks"
    :withheld="books.withheld"
    :to="checkPage"
    :company-id="books.company.id"
    :may-classify="meta.may.classify"
  >
    <template #about><ExplainNotes :title="t('legal.audit.about')" :notes="about" /></template>
  </AuditOutcomes>
  <ExplainNotes v-else :title="t('legal.audit.about')" :notes="about" />
  <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

  <AuditFile :open="saving" :company-id="company.id" @close="saving = false" />
</template>

<style scoped>
.lead { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.lead--words { font-size: clamp(28px, 3vw, var(--type-5)); line-height: var(--leading-head); }
.said { max-inline-size: 70ch; margin: var(--space-2) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.push { margin-block-start: auto; padding-block-start: var(--space-4); }
.lines { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
