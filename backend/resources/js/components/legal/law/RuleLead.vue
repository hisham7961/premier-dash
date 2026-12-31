<script setup>
/*
 * One rule as a clause: on whom it falls, then what it lays down, with its standing and its days under it and the way to
 * force as a row of marks. Beside it stands the one thing that is next: the step this reader may take on the signal, or the
 * day it has been in force since, or the version that took its place.
 *
 * A rule a model wrote says so in a piece of its own, with how sure the model was.
 */
import { computed } from 'vue';
import ConditionTree from './ConditionTree.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableLink from '../OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import RefusalNote from '../RefusalNote.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { sureness, versionLine } from '../../../lib/legalLaw.js';
import { daysCovered } from '../../../lib/legalSources.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    sheet: { type: Object, required: true },
    /** What does each step: `{ [step]: { label, to } }`, or `{ label }` for one the page carries out. */
    acts: { type: Object, default: () => ({}) },
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
});
defineEmits(['act']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const words = computed(() => ({ t, locale: locale.value }));

const version = computed(() => props.sheet.version);
const isLive = computed(() => props.sheet.live_version_id === version.value.id);
const isProposal = computed(() => version.value.provenance === 'ai_proposed');

/** What it lays down: the first is the answer, the others say of what. */
const gives = computed(() => props.sheet.gives.map(({ field, label, value, rule, note }) => ({
    key: field,
    label: said(label, locale.value),
    value: said(value, locale.value),
    note: rule ? inLocale(rule, 'title', locale.value) : note && said(note, locale.value),
})));

const steps = computed(() => props.sheet.path.steps);
const done = computed(() => steps.value.filter(({ state }) => state === 'done').length);
const next = computed(() => props.sheet.path.next);
const mine = computed(() => next.value !== null && auth.can(next.value.permission));
const act = computed(() => (mine.value ? props.acts[next.value.step] ?? null : null));
const nextName = computed(() => next.value && said(steps.value.find(({ step }) => step === next.value.step)?.name ?? {}, locale.value));

/** Who put it in force, and when. */
const since = computed(() => {
    const step = steps.value.find((one) => one.step === 'in_force' && one.state === 'done');

    return step ? inOneLine([step.by && asWritten(step.by), step.at && formatDateTime(step.at, locale.value)], locale.value) : null;
});

/** The version that is in force in its place, where this one is not. */
const live = computed(() => (!isLive.value && props.sheet.live_version_id ? props.sheet.versions.find(({ id }) => id === props.sheet.live_version_id) ?? null : null));
</script>

<template>
  <Gripping form="step" :wide="7" :rows="isProposal || sheet.pack.test_only ? undefined : [200, 100]" class="rule">
    <template #lead="{ grips }">
      <Tile rank="lead" class="rule__lead" :title="said(sheet.rule.kind, locale)" :wide="12" :grips="grips">
        <template v-if="$slots.acts" #acts><slot name="acts" /></template>
        <div class="clause">
          <div class="clause__if">
            <p class="clause__label">{{ t('legal.law.asks') }}</p>
            <ConditionTree :node="sheet.asks" />
          </div>
          <span class="clause__then" aria-hidden="true"><i /></span>
          <div class="clause__so">
            <p class="clause__label">{{ t('legal.law.gives') }}</p>
            <dl v-if="gives.length > 0" class="clause__gives">
              <div v-for="(one, index) in gives" :key="one.key" :class="{ 'is-first': index === 0 }">
                <dt>{{ one.label }}</dt>
                <dd><bdi class="big">{{ isolateFigures(one.value) }}</bdi><span v-if="one.note">{{ one.note }}</span></dd>
              </div>
            </dl>
            <p v-else class="clause__only">{{ t('legal.law.givesOnly') }}</p>
          </div>
        </div>

        <div class="foot">
          <div class="stands">
            <p class="stands__word">{{ said(version.worded.status, locale) }}</p>
            <p class="stands__days">{{ isolateFigures(versionLine(version, words)) }}</p>
            <p class="stands__where">
              <OpenableName :to="{ name: 'legal.pack', params: { pack: sheet.pack.id }, query: { version: sheet.pack_version.id } }"><bdi>{{ inLocale(sheet.pack, 'title', locale) }}</bdi></OpenableName>{{ locale === 'ar' ? '، ' : ', ' }}<OpenableName :to="{ name: 'legal.jurisdiction', params: { place: sheet.place.id } }"><bdi>{{ inLocale(sheet.place, 'name', locale) }}</bdi></OpenableName>
            </p>
            <p v-if="version.status_note" class="stands__note"><bdi>{{ version.status_note }}</bdi></p>
          </div>
          <div v-if="next || (!isLive && done < steps.length)" class="way">
            <ol class="way__marks" :aria-label="t('legal.law.path')">
              <li v-for="step in steps" :key="step.step" :class="`is-${step.state}`" :title="said(step.name, locale)" :aria-current="step.state === 'now' ? 'step' : undefined"><span class="sr-only">{{ said(step.name, locale) }}</span></li>
            </ol>
            <p class="way__says">{{ isolateFigures(t('legal.law.stepsDone', { n: done, all: steps.length })) }}</p>
          </div>
        </div>
      </Tile>
    </template>

    <template #beside="{ grips }">
      <Tile v-if="next" :rank="act ? 'signal' : null" :hue="act ? null : 'graphite'" :title="t('legal.law.now')" :grips="grips">
        <p class="next__name">{{ nextName }}</p>
        <p class="next__asks">{{ isolateFigures(said(next, locale)) }}</p>
        <p v-if="!mine" class="next__whose">{{ t(`legal.law.whose.${next.permission.split('.')[1]}`) }}</p>
        <div v-if="act" class="next__act">
          <UiButton v-if="act.to" variant="primary" :to="act.to">{{ act.label }}</UiButton>
          <UiButton v-else variant="primary" :loading="busy" @click="$emit('act', next.step)">{{ act.label }}</UiButton>
        </div>
        <RefusalNote :reasons="refusals" />
      </Tile>
      <Tile v-else-if="isLive" hue="sky" :title="t('legal.law.inForceFrom')" :grips="grips">
        <p class="since big"><bdi>{{ version.effective_from ? formatDate(version.effective_from, locale) : t('legal.law.noDay') }}</bdi></p>
        <p v-if="version.effective_to" class="next__asks">{{ isolateFigures(t('legal.law.until', { date: formatDate(version.effective_to, locale) })) }}</p>
        <p v-if="since" class="next__asks">{{ isolateFigures(since) }}</p>
      </Tile>
      <Tile v-else hue="graphite" :title="t('legal.law.liveNow')" :grips="grips">
        <p v-if="live" class="next__name"><OpenableLink :to="{ name: 'legal.rule', params: { version: live.id } }"><bdi>{{ asWritten(live.version_label) }}</bdi></OpenableLink></p>
        <p v-else class="next__name">{{ t('legal.law.noneLive') }}</p>
        <p v-if="live?.effective_from" class="next__asks">{{ isolateFigures(daysCovered(live.effective_from, live.effective_to, words)) }}</p>
      </Tile>
    </template>

    <Tile v-if="isProposal" hue="amber" :title="t('legal.law.byWhom')">
      <p class="model">{{ isolateFigures(t('legal.law.byModel', { sure: sureness(version.confidence, locale) })) }}</p>
      <p class="model__says">{{ t('legal.law.byModelMeans') }}</p>
    </Tile>
    <Tile v-if="sheet.pack.test_only" :title="t('legal.law.invented')">
      <p class="invented">{{ t('legal.law.inventedMeans') }}</p>
    </Tile>
    <slot name="under" />
  </Gripping>
</template>

<style scoped>
.clause { display: grid; grid-template-columns: minmax(0, 5fr) auto minmax(0, 6fr); align-items: stretch; gap: var(--space-4) var(--space-5); }
.clause__label { margin: 0 0 var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.clause__if :deep(.node__text) { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.clause__if :deep(.node__under .node__text) { font-size: var(--type-2); font-weight: var(--weight-text); }
/* The turn of the sentence: a stem that ends in a point, toward what follows. */
.clause__then { position: relative; display: grid; place-items: center; inline-size: var(--space-6); }
.clause__then i { position: absolute; inset-block: var(--space-2); inset-inline-start: calc(50% - 1px); inline-size: 2px; border-radius: var(--corner-mark); background: var(--sky); }
.clause__then::after { content: ''; position: relative; inline-size: var(--space-3); block-size: var(--space-3); border-radius: var(--corner-pill); background: var(--sky); }
.clause__gives { display: grid; gap: var(--space-3); margin: 0; }
.clause__gives dt { font-size: var(--type-1); color: var(--text-2); }
.clause__gives dd { display: grid; justify-items: start; margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.clause__gives dd span { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.clause__gives .is-first dd .big { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.clause__only { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }

.rule__lead :deep(.tile__body) { display: flex; flex-direction: column; gap: var(--space-6); }
.foot { display: grid; gap: var(--space-4); margin-block-start: auto; }
.stands { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.stands p { margin: 0; }
.stands__word { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
.stands__where a { color: var(--text); text-decoration-line: underline; }
.stands__note { flex-basis: 100%; }

/* The way to force, one stretch a step, over the width of the piece: what is done is solid, the next carries the signal. */
.way { display: grid; gap: var(--space-2); }
.way__marks { display: flex; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.way__marks li { flex: 1 1 0; block-size: 12px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.way__marks .is-done { background: var(--sky); }
.way__marks .is-now { background: var(--signal); }
.way__says { margin: 0; font-size: var(--type-1); color: var(--text-2); }

.next__name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.next__name a { color: inherit; text-decoration-line: underline; }
.next__asks, .next__whose { max-width: 40ch; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.next__act { margin-block-start: var(--space-4); }
.since { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.model { max-width: 24ch; margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.model__says, .invented { max-width: 40ch; margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.invented { color: var(--text-2); }

@media (max-width: 720px) {
    .clause { grid-template-columns: minmax(0, 1fr); }
    .clause__then { place-items: end start; inline-size: var(--space-6); block-size: var(--space-6); }
    .clause__then i { inset-block: 0; inset-inline-start: calc(var(--space-3) / 2 - 1px); }
    .clause__gives .is-first dd .big { font-size: var(--type-5); }
}
</style>
