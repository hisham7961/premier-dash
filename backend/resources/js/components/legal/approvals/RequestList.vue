<script setup>
/*
 * Requests for approval in one region: what each is about and asks for, what the decision turns on, whose
 * it is and who asked. Each opens the request itself, which is where it is decided; only one that is this
 * reader's to decide has a button for it.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { historyOf, REQUEST_TONES, standingOf, wordsOf } from '../../../lib/legalRequests.js';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, title?, note?, rows }`, each a part of the one list with a line that names it. */
    groups: { type: Array, required: true },
});
defineEmits(['open']);

const { t, locale } = useI18n();

const line = (row) => {
    const words = wordsOf(row, { t, locale: locale.value });
    const act = t(row.may_decide ? 'legal.approval.decide' : 'legal.approval.look');

    return {
        ...words,
        id: row.id,
        whose: said(row.whose, locale.value) ?? (row.scope_kind === 'global' ? t('legal.approval.everybody') : null),
        history: historyOf(row, { t, locale: locale.value }),
        note: row.status === 'pending' ? row.request_note : row.taken_back?.reason ?? row.decision_note,
        state: row.status === 'pending' ? null : { tone: REQUEST_TONES[standingOf(row)], label: t(`legal.approval.state.${standingOf(row)}`) },
        // What the act itself says of this reader. The two general reasons stand above the part.
        why: row.status === 'pending' ? row.why_not_yours?.[locale.value] : null,
        opens: act,
        opensWhat: t('legal.inbox.stepOn', { step: act, what: inOneLine([words.act, words.lead], locale.value) }),
        isForYou: row.may_decide,
    };
};
const parts = computed(() => props.groups.map((group) => ({ ...group, rows: group.rows.map(line) })));
</script>

<template>
  <div class="asks">
    <section v-for="group in parts" :key="group.key" class="asks__group">
      <header v-if="group.title">
        <h2>{{ group.title }}</h2>
        <p v-if="group.note">{{ group.note }}</p>
      </header>
      <FirstFew v-slot="{ rows: shown }" :rows="group.rows" :most="group.key === 'mine' ? 10 : 6" inset><ul>
        <li v-for="row in shown" :key="row.id" class="ask" :class="{ 'ask--mine': row.isForYou }" @click="$emit('open', row.id)">
          <div>
            <p class="ask__lead"><button type="button" :aria-label="row.isForYou ? null : row.opensWhat" @click.stop="$emit('open', row.id)">{{ isolateFigures(row.lead) }}</button></p>
            <p v-if="row.act || row.facts" class="ask__facts"><span v-if="row.act">{{ row.act }}</span><span v-if="row.facts">{{ isolateFigures(row.facts) }}</span></p>
            <p v-if="row.note" class="ask__note"><bdi>{{ row.note }}</bdi></p>
            <p v-if="row.why" class="ask__quiet">{{ row.why }}</p>
          </div>
          <div class="ask__whose">
            <p v-if="row.whose"><bdi>{{ row.whose }}</bdi></p>
            <p v-for="said in row.history" :key="said" class="ask__quiet">{{ isolateFigures(said) }}</p>
          </div>
          <div v-if="row.state || row.isForYou" class="ask__act">
            <StatusChip v-if="row.state" :tone="row.state.tone" :label="row.state.label" />
            <UiButton v-if="row.isForYou" size="sm" :aria-label="row.opensWhat" @click.stop="$emit('open', row.id)">{{ row.opens }}</UiButton>
          </div>
        </li>
      </ul></FirstFew>
    </section>
  </div>
</template>

<style scoped>
.asks p { margin: 0; line-height: var(--leading-body); }
.asks__group + .asks__group { margin-block-start: var(--space-5); }
.asks header { padding: var(--space-3) var(--table-inset, var(--space-5)) var(--space-2); }
.asks h2 { margin: 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text-2); }
.asks header p { max-width: 46rem; font-size: var(--type-1); color: var(--text-3); }
.asks ul { margin: 0; padding: 0; list-style: none; }

.ask { display: grid; gap: var(--space-2) var(--space-5); padding: var(--space-3) var(--table-inset, var(--space-5)); font-size: var(--type-1); color: var(--text-2); cursor: pointer; }
.ask:hover { background: var(--up); }
.ask > div { min-width: 0; overflow-wrap: anywhere; }
.ask__lead button { padding: 0; font: inherit; font-size: var(--type-2); line-height: var(--leading-body); text-align: start; color: var(--text); background: none; border: 0; cursor: pointer; }
.ask__lead button:hover { text-decoration: underline; text-underline-offset: 4px; }
.ask__facts { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.ask__facts span:first-child:not(:only-child), .ask__quiet { color: var(--text-3); }
.ask__note { max-width: 46rem; margin-block-start: var(--space-1); padding-inline-start: var(--space-3); color: var(--text-2); border-inline-start: 2px solid var(--edge); }
.ask__act { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
@media (min-width: 900px) {
    /* The same measures in every row, so that a column can be read down. */
    .ask { grid-template-columns: minmax(0, 1fr) 18rem 8.5rem; align-items: start; }
    .ask__act { justify-content: flex-end; }
}
</style>
