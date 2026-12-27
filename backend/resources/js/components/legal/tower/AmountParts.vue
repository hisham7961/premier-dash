<script setup>
/*
 * What one company's amount is made of: every part that was added, and beneath each the rules, duties,
 * papers, lines and places it rests on, each leading to the page it is read on.
 *
 * It is asked for when somebody opens the amount. A record this reader may open and not read the name
 * of keeps its link and says that the name is withheld; one that was left out is counted.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import OpenableLink from '../OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import { legal as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useResource } from '../../../composables/useResource.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { unavailableText } from '../../../lib/metric.js';

const props = defineProps({
    /** The company whose amount it is. */
    entity: { type: Number, required: true },
    amount: { type: String, required: true },
    /** What the tower is narrowed to, as the parameters of its own question. */
    view: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const made = useResource((signal) => api.amountMadeOf(props.entity, props.amount, props.view, signal), { immediate: true });
const answer = computed(() => made.data.value.data);

/** What stands behind a part, in the order somebody checks it. */
const BEHIND = [['rule_versions', 'rules'], ['obligations', 'duties'], ['evidence', 'papers'], ['transactions', 'lines'], ['jurisdictions', 'places']];

const called = (row) => ({ key: `${row.kind}-${row.id}`, to: opens(row.to), name: inLocale(row, 'title', locale.value) });

function behind({ about, references }) {
    const groups = BEHIND.map(([key, label]) => {
        const block = references[key];
        const rows = (block.rows ?? []).map(called);

        return {
            key,
            label: t(`legal.tower.madeOf.${label}`),
            withheld: block.state === 'withheld' ? inLocale(block, 'note', locale.value) : null,
            rows,
            lines: key === 'transactions' && block.count > 0 ? { count: tn('legal.tower.madeOf.lineCount', block.count), to: opens(block.link) } : null,
            unnamed: key === 'transactions' ? 0 : (block.count ?? 0) - rows.length,
        };
    });

    return [{ key: 'about', label: t('legal.tower.madeOf.about'), rows: about.map(called), unnamed: 0 }, ...groups]
        .filter(({ withheld, rows, lines, unnamed }) => withheld || lines || rows.length + unnamed > 0);
}

const parts = computed(() => answer.value.parts.map((part, index) => ({
    key: index,
    name: inLocale(part, 'name', locale.value),
    to: opens(part.link),
    amount: part.amount,
    line: inOneLine([
        part.on && `${saidIn(part.dated, locale.value) ?? ''} ${formatDate(part.on, locale.value)}`.trim(),
        inLocale(part, 'said', locale.value),
    ], locale.value),
    behind: behind(part),
})));
</script>

<template>
  <ResourceState :resource="made" :rows="3">
    <p v-if="answer.note" class="line">{{ saidIn(answer.note, locale) }}</p>
    <p v-if="parts.length === 0" class="line">{{ unavailableText(answer.figure, t, locale) || t('legal.tower.madeOf.nothing') }}</p>

    <ul v-else class="parts">
      <li v-for="part in parts" :key="part.key" class="part">
        <p class="part__head">
          <router-link v-if="part.to" :to="part.to" class="part__name">{{ part.name }}</router-link>
          <span v-else class="part__name">{{ part.name }}</span>
          <FigureValue :metric="part.amount" />
        </p>
        <p v-if="part.line" class="line">{{ isolateFigures(part.line) }}</p>
        <dl v-if="part.behind.length > 0" class="behind">
          <div v-for="group in part.behind" :key="group.key" class="behind__row">
            <dt>{{ group.label }}</dt>
            <dd>
              <template v-if="group.withheld">{{ group.withheld }}</template>
              <ul v-if="group.rows.length > 0">
                <li v-for="row in group.rows" :key="row.key">
                  <component :is="row.to ? 'router-link' : 'span'" :to="row.to ?? undefined"><bdi>{{ row.name ?? t('legal.calendar.withheld') }}</bdi></component>
                </li>
              </ul>
              <template v-if="group.lines">
                <router-link v-if="group.lines.to" :to="group.lines.to">{{ isolateFigures(group.lines.count) }}</router-link>
                <template v-else>{{ isolateFigures(group.lines.count) }}</template>
              </template>
              <span v-if="group.unnamed > 0" class="line">{{ isolateFigures(tn('legal.tower.madeOf.unnamed', group.unnamed)) }}</span>
            </dd>
          </div>
        </dl>
      </li>
    </ul>

    <p class="line">
      <template v-if="answer.more > 0">{{ isolateFigures(tn('legal.tower.more', answer.more)) }}. </template>
      <OpenableLink v-if="answer.link" :to="answer.link">{{ t('legal.tower.madeOf.all') }}</OpenableLink>
    </p>
  </ResourceState>
</template>

<style scoped>
.line { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.line:empty { display: none; }
.parts { display: grid; margin: 0; padding: 0; list-style: none; }
.part { padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.part__head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-5); margin: 0; font-size: var(--type-1); }
.part__name { font-weight: 500; color: var(--text); }
.behind { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.behind__row { display: grid; grid-template-columns: minmax(5rem, 9rem) minmax(0, 1fr); gap: var(--space-1) var(--space-3); }
.behind dt { color: var(--text-muted); }
.behind dd { margin: 0; min-width: 0; color: var(--text-muted); overflow-wrap: anywhere; }
.behind ul { display: grid; margin: 0; padding: 0; list-style: none; }
a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
a:hover { text-decoration: underline; }
</style>
