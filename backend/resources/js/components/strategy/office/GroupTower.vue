<script setup>
/*
 * The towers of several companies beside each other, by country. Every answer stands under its company and leads into
 * it. Nothing is added up over them, and what one of them could not say is not told of the others.
 */
import { computed, ref, watch } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import CompareTable from '../CompareTable.vue';
import FactValue from '../FactValue.vue';
import FirstFew from '../../FirstFew.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { linesOfTheGroup } from '../../../lib/strategy/office.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource, useStrategyView } from '../../../composables/useStrategyView.js';

const props = defineProps({ days: { type: Number, required: true } });
const TONES = { good: 'neutral', watch: 'warning', act: 'danger', unknown: 'neutral' };
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.group.${key}`, values);
const { scope } = useStrategyView();

const page = ref(1);
watch(() => JSON.stringify(scope.value), () => { page.value = 1; }, { flush: 'sync' });
const read = useStrategyResource((ask) => ask('/office/tower', { days: props.days, page: page.value }), { also: () => [props.days, page.value] });

const nameOf = (company) => inLocale(company, 'name', locale.value);
const thingsOf = (companies) => companies.map(({ company, state, failed, made_at: at }) => ({
    key: String(company.id), name: nameOf(company), to: `/strategy?entity=${company.id}`,
    // Each on a line of its own: they are three things, and not one sentence.
    note: [
        company.country ? countryName(company.country, locale.value) : null,
        state === 'failed' ? word('failed') : word('madeAt', { at: formatDateTime(at, locale.value) }),
        failed > 0 ? tn('strategy.office.group.partsFailed', failed) : null,
    ].filter(Boolean).join('\n'),
}));
const tablesOf = ({ questions, companies }) => questions
    .map(({ key, name }) => ({ key, name: sentenceOf(name, locale.value), lines: linesOfTheGroup(key, companies, (card) => sentenceOf(card.title, locale.value)) }))
    .filter(({ lines }) => lines.length > 0);
const isOne = computed(() => (read.data.value?.meta.last_page ?? 1) === 1);
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="read" :is-empty="(answer) => answer.data.companies.length === 0" :rows="8">
    <template #default="{ answer }">
      <div class="group">
        <section v-for="one in tablesOf(answer.data)" :key="one.key" class="group__question">
          <h3>{{ one.name }}</h3>
          <FirstFew v-slot="{ rows: lines }" :rows="one.lines" :most="4">
            <CompareTable :things="thingsOf(answer.data.companies)" :lines="lines" :caption="one.name">
              <template v-for="line in lines" :key="line.key" #[`cell-${line.key}`]="{ fact: card, thing }">
                <div v-if="card" class="group__cell">
                  <div v-if="TONES[card.state] || card.figure || card.count" class="group__stands">
                    <FactValue v-if="card.figure || card.count" :fact="{ figure: card.figure, count: card.count }" />
                    <StatusChip v-if="TONES[card.state]" :tone="TONES[card.state]" :label="t(`strategy.parts.tower.${card.state}`)" />
                  </div>
                  <OpenableLink v-if="card.link" :to="card.link" :aria-label="`${line.label}: ${thing.name}`">{{ sentenceOf(card.said, locale) ?? line.label }}</OpenableLink>
                  <span v-else>{{ sentenceOf(card.said, locale) }}</span>
                </div>
                <span v-else class="group__none">{{ word('noCard') }}</span>
              </template>
            </CompareTable>
          </FirstFew>
        </section>
        <TablePager v-if="!isOne" :meta="answer.meta" @page="page = $event" />
        <p v-if="answer.data.left_out.length > 0" class="group__none">{{ word('leftOut', { names: formatList(answer.data.left_out.map(({ company }) => nameOf(company)), locale) }) }}</p>
      </div>
    </template>
  </CenterRegion>
</template>

<style scoped>
.group { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-7); }
.group__question h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.group__cell { display: grid; justify-items: start; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.group__stands :deep(.fact__value) { font-size: var(--type-4); font-weight: 400; }
.group__stands { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); }
.group__cell { color: var(--text-2); }
.group__cell a { color: inherit; text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
.group__cell a:hover { color: var(--text); }
.group__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
