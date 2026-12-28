<script setup>
/* What stands open in one company's books after the last run of the checks. */
import { computed, ref } from 'vue';
import AuditBar from './AuditBar.vue';
import AuditFile from './AuditFile.vue';
import AuditOutcomes from './AuditOutcomes.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import LeadFigure from '../../LeadFigure.vue';
import RefusalNote from '../RefusalNote.vue';
import RunProgress from './RunProgress.vue';
import UiButton from '../../UiButton.vue';
import { audit as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useBooksOf } from '../../../composables/useBooks.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { counted, inLanguage, madeCount } from '../../../lib/legalAudit.js';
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

const standing = computed(() => [
    books.value.urgent > 0 && many('urgent', books.value.urgent),
    books.value.new > 0 && many('fresh', books.value.new),
].filter(Boolean).join(' '));

const scope = computed(() => (last.value === null ? [] : [
    t('legal.audit.made', { done: number(madeCount(books.value.checks)), total: number(books.value.checks.length) }),
    books.value.explained > 0 && many('explained', books.value.explained),
    t('legal.audit.lookedAt', { when: formatDateTime(last.value.finished_at, locale.value) }),
].filter(Boolean).map(isolateFigures)));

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
  <AuditBar :companies="books.companies" :company-id="company.id" :not-open="books.companies_not_open" @choose="emit('choose', $event)">
    <UiButton v-if="meta.may.export && last !== null" @click="saving = true">{{ t('legal.audit.file.action') }}</UiButton>
    <UiButton v-if="meta.may.run && !recentIsRunning" :variant="last === null ? 'primary' : 'secondary'" :loading="act.busy.value" @click="runNow">
      {{ t('legal.audit.runNow') }}
    </UiButton>
  </AuditBar>

  <RefusalNote :reasons="act.refusals.value" />
  <RunProgress v-for="run in books.running" :key="run.id" :run="run" :may-stop="meta.may.run" :stopping="act.busy.value" @stop="stop(run)" />

  <LeadFigure
    :label="t('legal.audit.open')"
    :metric="counted(books.open)"
    kind="count"
    :statement="last === null ? t('legal.audit.never') : null"
  >
    <template #answer>
      <p v-if="last === null" class="said">{{ t('legal.audit.neverBody') }}</p>
      <p v-else-if="standing" class="said">{{ isolateFigures(standing) }}</p>
    </template>
    <template v-if="last !== null" #default>
      <p class="days figures">{{ isolateFigures(formatDateRange(last.from, last.to, locale)) }}</p>
      <ul class="lines figures">
        <li v-for="line in scope" :key="line">{{ line }}</li>
      </ul>
    </template>
  </LeadFigure>

  <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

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

  <AuditFile :open="saving" :company-id="company.id" @close="saving = false" />
</template>

<style scoped>
.said { margin: var(--space-2) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-muted); }
.days { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; color: var(--text); }
.lines { margin: 0; padding: 0; list-style: none; }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
