<script setup>
/*
 * The studio: who is on the way to work and what each waits for, who could be taken in and why, and who approves the
 * fields that weigh most. A name here is no employee at work: tests and an approval stand between.
 */
import { computed } from 'vue';
import { useAdvice } from '../../../composables/useAdvice.js';
import { useRoute, useRouter } from 'vue-router';
import ApproversPart from '../../../components/workforce/studio/ApproversPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ProposalsPart from '../../../components/workforce/studio/ProposalsPart.vue';
import RoundWay from '../../../components/layout/RoundWay.vue';
import Piece from '../../../components/layout/Piece.vue';
import StageRoad from '../../../components/workforce/studio/StageRoad.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useDialog } from '../../../composables/useDialog.js';
import { hasTerms } from '../../../lib/workforce/studio.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.${key}`, values);
const route = useRoute();
const router = useRouter();
const office = useWorkforceApi();
const resource = useWorkforceResource((ask) => ask('/studio'));
const now = computed(() => resource.data.value?.data ?? null);
const begins = computed(() => now.value?.may.includes('begin') ?? false);

/** Nobody stands at a stage and nobody is held, and the office has written no template: there is no way to draw yet. */
const isBare = computed(() => now.value !== null && now.value.templates === 0 && held.value.length === 0 && now.value.stages.every(({ count }) => count === 0));
const held = computed(() => (now.value?.held ?? []).filter(({ count }) => count > 0));

/** What somebody at work does is changed by a new version, which is tested and approved like the first. */
const advised = useAdvice();
const dialog = useDialog(async (answer) => { await advised.done(); router.push(`/workforce/studio/versions/${answer.data.id}`); });
const nameOf = (one) => [inLocale(one, 'name', locale.value), inLocale(one, 'title', locale.value)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
const change = (who = null) => dialog.ask(async () => {
    const { data } = await office.get('/employees', { per_page: 100 });
    const here = data.filter(hasTerms);
    // An advice was put away with its form: a version begun by hand after it is nobody's advice.
    advised.advice.value = null;

    return {
        title: word('change.title'), body: word('change.body'), action: word('change.act'),
        fields: [{ key: 'who', type: 'choice', label: word('change.who'), options: here.map((one) => ({ value: String(one.id), label: nameOf(one) })), required: true, wide: true }],
        held: { who },
        send: ({ who: id }) => office.post(`/deployments/${id}/versions`, { lock_version: here.find((one) => String(one.id) === id).lock_version, terms: {} }),
    };
}, 'change');
/** What an advice says goes into a new version of whoever it was worked out for, and of nobody else. */
const changeAsAdvised = (id, terms) => dialog.ask(async () => {
    const { data } = await office.get('/employees', { per_page: 100 });
    const one = data.find((its) => its.id === id) ?? (await office.get(`/deployments/${id}`)).data;

    return {
        title: word('change.title'), body: [`${nameOf(one)}.`, ...advised.reasons(), word('change.body')].join(' '), action: word('change.act'), fields: [],
        send: () => office.post(`/deployments/${id}/versions`, { lock_version: one.lock_version, terms }),
    };
}, 'change');

// Another page leads here with the employee whose version is to be written.
if (/^\d+$/.test(String(route.query.change ?? ''))) {
    if (advised.key === null) change(String(route.query.change));
    else advised.begin(({ filled }) => changeAsAdvised(Number(route.query.change), filled.terms ?? {}));
}
</script>

<template>
  <WorkforcePage :title="word('pages.studio')" :subtitle="word('subtitle')">
    <template #actions>
      <UiButton v-if="begins" :loading="dialog.opening.value === 'change'" @click="change()">{{ word('change.open') }}</UiButton>
      <UiButton v-if="begins" variant="primary" @click="router.push('/workforce/studio/new')">{{ word('begin') }}</UiButton>
    </template>

    <div class="parts">
      <WorkforceRegion :title="word('waits')" plain quiet :resource="resource" :rows="6">
        <!-- Before the first one the four stages are a sentence with the act that begins them, and who approves stands under it. -->
        <div v-if="isBare" class="parts">
          <NothingYet leads :text="word('new.nobodyOnTheWay')" :means="`${word('none.draft')} ${word('new.wayMeans')}`" />
          <ApproversPart />
        </div>
        <Gripping v-else form="bay" :wide="4" :reach="64" :rows="[260, 120]">
          <template #lead="{ grips }">
            <StageRoad :title="word('waits')" :stages="now.stages" :grips="grips">
              <template v-if="held.length > 0" #default><template v-for="one in held" :key="one.state">{{ tn(`workforce.studio.held.${one.state}`, one.count) }}{{ ' ' }}</template><OpenableLink to="/workforce/employees">{{ word('held.open') }}</OpenableLink></template>
            </StageRoad>
          </template>
          <template #beside>
            <Piece class="patterns" hue="orchid" :cuts="{ te: [60, 60] }">
              <!-- As many sheets as there are templates; beyond six the sentence counts them. -->
              <span v-if="now.templates > 0" class="patterns__sheets" aria-hidden="true"><span v-for="n in Math.min(now.templates, 6)" :key="n"><i v-for="line in 3" :key="line" /></span></span>
              <p>{{ now.templates === 0 ? word('templatesNone') : tn('workforce.studio.templatesHere', now.templates) }}</p>
              <template #cut><RoundWay to="/workforce/studio/templates" :label="word('pages.templates')" /></template>
            </Piece>
          </template>
          <ApproversPart />
        </Gripping>
      </WorkforceRegion>
      <!-- Who approves is asked for by itself, and stands where the way to work does not answer. -->
      <ApproversPart v-if="now === null && resource.error.value" />
      <ProposalsPart v-if="begins" @changed="resource.load()" />
    </div>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); }
.patterns { display: grid; align-content: space-between; gap: var(--space-4); padding: var(--space-5); }
.patterns p { margin: 0; padding-inline-end: var(--space-7); font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.patterns__sheets { display: flex; }
.patterns__sheets span { display: grid; align-content: start; gap: var(--space-2); inline-size: 132px; block-size: 172px; margin-inline-end: calc(-1 * var(--space-8)); padding: var(--space-6) var(--space-5); border-radius: var(--corner-inner); background: rgb(255 255 255 / 45%); box-shadow: 0 0 0 2px color-mix(in srgb, currentcolor 70%, transparent); }
.patterns__sheets i { block-size: 6px; border-radius: var(--corner-mark); background: color-mix(in srgb, currentcolor 26%, transparent); }
.patterns__sheets i:first-child { inline-size: 60%; }
.parts a { text-decoration-line: underline; }
</style>
