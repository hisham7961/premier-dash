<script setup>
/*
 * What is different between two versions of an employee, step by step: from and to, what came and what was taken away.
 * What has to be tested and approved anew is said with a word, beside each change it is true of.
 */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `changes` of `GET versions/{v}/compare`, or `about.compared` of an approval. */
    changes: { type: Array, required: true },
    /** Beside nothing: a first version, where everything came. */
    isFirst: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.parts.changes.${key}`, values);
const own = (one) => inLocale(one, 'name', locale.value);

/** A value is a word of the server, a figure, or words of somebody. Nothing said is said so. */
function says(value) {
    if (value === null || value === undefined || value === '') return word('unsaid');
    if (Array.isArray(value)) return value.length === 0 ? word('unsaid') : value.map(says).join(locale.value === 'ar' ? '، ' : ', ');
    if (typeof value === 'object') return own(value) ?? String(value.key ?? '');

    return typeof value === 'number' ? formatNumber(value, { locale: locale.value }) : String(value);
}
const steps = computed(() => [...new Set(props.changes.map(({ step }) => step))].map((step) => ({ step, changes: props.changes.filter((one) => one.step === step) })));
</script>

<template>
  <div class="changes">
    <section v-for="{ step, changes: these } in steps" :key="step" class="changes__step">
      <h3>{{ t(`workforce.parts.changes.steps.${step}`) }}</h3>
      <div class="changes__these"><div v-for="one in these" :key="one.what.key" class="change">
        <p class="change__what"><strong>{{ own(one.what) }}</strong> <span v-if="one.material && !isFirst" class="change__material">{{ word('material') }}</span></p>
        <p v-if="one.kept_from_you" class="change__kept">{{ word('kept') }}</p>
        <dl v-for="part in one.parts ?? ('to' in one ? [{ part: null, from: one.from, to: one.to }] : [])" :key="part.part?.key ?? 'whole'" class="change__turn">
          <dt v-if="part.part">{{ own(part.part) }}</dt>
          <dd><template v-if="!isFirst"><span class="change__from"><span class="sr-only">{{ word('from') }}{{ ' ' }}</span><bdi>{{ isolateFigures(says(part.from)) }}</bdi></span> <UiIcon class="change__arrow" name="chevron" :size="12" /> <span class="sr-only">{{ word('to') }}{{ ' ' }}</span></template><bdi>{{ isolateFigures(says(part.to)) }}</bdi></dd>
        </dl>
        <ul v-if="one.added || one.taken_away" class="change__list">
          <li v-for="(said, n) in one.added ?? []" :key="`a${n}`"><UiIcon v-if="!isFirst" name="plus" :size="14" /><span v-if="!isFirst" class="sr-only">{{ word('added') }}: </span><bdi>{{ says(said) }}</bdi></li>
          <li v-for="(said, n) in one.taken_away ?? []" :key="`t${n}`" class="change__gone"><UiIcon name="close" :size="14" /><span class="sr-only">{{ word('takenAway') }}: </span><bdi>{{ says(said) }}</bdi></li>
        </ul>
      </div></div>
    </section>
  </div>
</template>

<style scoped>
.changes__step { display: grid; grid-template-columns: 200px minmax(0, 1fr); gap: var(--space-1) var(--space-5); padding: var(--space-4) 0; border-block-end: 1px solid var(--border); }
.changes__step:last-child { border-block-end: 0; }
.changes__step h3 { margin: 0; font-weight: 500; font-size: var(--type-2); line-height: var(--leading-body); }
.changes__these { display: grid; gap: var(--space-3); min-width: 0; }
.change { min-width: 0; line-height: var(--leading-body); }
.change p, .change dl, .change dd { margin: 0; }
.change__material { margin-inline-start: var(--space-2); font-size: var(--type-0); font-weight: 500; color: var(--warning-text); }
.change__kept, .change__from { color: var(--text-muted); }
.change__turn { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.change__turn dt { color: var(--text-muted); }
.change__arrow { display: inline-block; vertical-align: middle; margin-inline: var(--space-1); color: var(--text-muted); }
.change__list { list-style: none; margin: 0; padding: 0; }
.change__list li { display: flex; align-items: flex-start; gap: var(--space-2); }
.change__list li:not(.change__gone) > svg { flex: none; margin-block-start: var(--space-2); color: var(--positive-text); }
.change__gone > bdi { text-decoration: line-through; color: var(--text-muted); }
.change__gone > svg { flex: none; margin-block-start: var(--space-2); color: var(--danger-text); }
@media (max-width: 760px) { .changes__step { grid-template-columns: minmax(0, 1fr); } }
</style>
