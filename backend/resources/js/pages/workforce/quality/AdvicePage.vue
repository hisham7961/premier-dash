<script setup>
/* What could be changed about the AI staff of an office and what speaks for it. Nothing here changes anything: the way leads to where it is decided. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { markOf } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWorkforceStore } from '../../../stores/workforce.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.advice.${key}`, values);
const opens = useOpenable();
const offices = useWorkforceStore();
const advice = useWorkforceResource((ask) => ask('/quality/advice'));
const may = computed(() => advice.data.value?.meta.may.includes('change_staff') === true);
/** What several offices could share is about all of them, and only for whoever may change their staff. */
const sharing = useWorkforceResource((ask) => ask('/advice/sharing'), { of: 'center', ready: () => may.value });
const rows = computed(() => advice.data.value?.data ?? []);
const reasons = (one) => one.because.map(({ en, ar }) => ({ text: en, text_ar: ar }));
/** The form it means, filled in by the server. Where that page is not open here, the employee's own. */
const wayOf = (one) => (one.form ? [one.form, one.who?.to].find((to) => to && opens(to)) ?? null : null);
/** What was carried out, with what was advised then. The history of an employee leads to one of them by its number. */
const meant = Number(useRoute().query.done) || null;
const taken = useWorkforceResource((ask) => ask('/quality/advice/carried-out', meant ? { done: meant } : {}));
/** All that is asked here has answered, and none of it has anything to say. */
const isBare = computed(() => [advice, taken, ...(may.value ? [sharing] : [])].every((one) => one.data.value?.data.length === 0));
const officeName = (id) => inLocale(offices.offices?.find((one) => one.id === id), 'name', locale.value);
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.advice')" :subtitle="word('subtitle')">
    <QualityTabs of="performance" />
    <NothingYet v-if="isBare" shape="reading" :text="word('none')" :means="word('noneMeans')" />
    <template v-else><WorkforceRegion :title="word('here')" :subtitle="advice.data.value ? isolateFigures(tn('workforce.quality.advice.how', advice.data.value.meta.days)) : null" :resource="advice" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
      <ul class="list">
        <li v-for="(one, index) in rows" :key="index">
          <div class="list__what"><StateMark :told="markOf('advice', one.kind)" /><router-link v-if="wayOf(one)" :to="wayOf(one)">{{ word(`ways.${wayOf(one) === one.who?.to ? 'employee' : one.kind.code}`) }}</router-link></div>
          <div class="list__who"><WhoLine :who="one.who" :size="32" /><template v-if="one.with"><span class="list__with">{{ word(one.kind.code === 'move_work' ? 'to' : 'with') }}</span><WhoLine :who="one.with" :size="32" /></template></div>
          <SaidLines :said="reasons(one)" />
        </li>
      </ul>
    </WorkforceRegion>
    <WorkforceRegion v-if="may" :title="word('between')" :subtitle="word('betweenHow')" :resource="sharing" :is-empty="(answer) => answer.data.length === 0" :empty="word('noneBetween')" :rows="2">
      <ul class="list">
        <li v-for="one in sharing.data.value?.data ?? []" :key="one.role">
          <div class="list__what"><StateMark :told="markOf('advice', one.kind)" /><router-link v-if="one.form && opens(one.form)" :to="one.form">{{ word('ways.share') }}</router-link></div>
          <div class="list__who"><div v-for="its in one.staff" :key="its.who.id"><WhoLine :who="its.who" :size="32" /><small><bdi>{{ officeName(its.office_id) ?? word('anOffice') }}</bdi></small></div></div>
          <SaidLines :said="{ text: one.en, text_ar: one.ar }" />
        </li>
      </ul>
    </WorkforceRegion>
    <WorkforceRegion :title="word('carriedOut')" :subtitle="word('carriedOutHow')" :resource="taken" :is-empty="(answer) => answer.data.length === 0" :empty="word('nothingCarriedOut')" :rows="2">
      <ul class="list">
        <li v-for="one in taken.data.value?.data ?? []" :key="one.id" :aria-current="one.id === meant ? 'true' : null">
          <div class="list__what"><StateMark :told="markOf('advice', one.kind)" /><small>{{ isolateFigures(word('doneBy', { when: formatDateTime(one.at, locale), who: inLocale(one.by, 'name', locale) })) }}</small></div>
          <div class="list__who"><WhoLine :who="one.who" :size="32" /><template v-if="one.with"><span class="list__with">{{ word(one.kind.code === 'move_work' ? 'to' : 'with') }}</span><WhoLine :who="one.with" :size="32" /></template></div>
          <div class="list__what"><OpenableLink v-if="one.to" :to="one.to">{{ isolateFigures(saidIn(one.did, locale)) }}</OpenableLink><span v-else>{{ isolateFigures(saidIn(one.did, locale)) }}</span><SaidLines :said="reasons(one)" /></div>
        </li>
      </ul>
    </WorkforceRegion></template>
  </WorkforcePage>
</template>

<style scoped>
.list { list-style: none; margin: 0; padding: 0; }
.list li { display: grid; grid-template-columns: minmax(11rem, 1fr) minmax(0, 1.6fr) minmax(0, 2fr); align-items: start; gap: var(--space-2) var(--space-5); padding: var(--space-4) var(--table-inset, var(--space-4)); }
.list__what, .list__who { display: grid; justify-items: start; gap: var(--space-2); min-width: 0; }
.list__what a { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.list__with { font-size: var(--type-0); color: var(--text-muted); }
.list li[aria-current] { border-inline-start: 3px solid var(--brand-ink); }
.list__what small, .list__who small { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
@media (max-width: 860px) { .list li { grid-template-columns: minmax(0, 1fr); } }
</style>
