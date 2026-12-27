<script setup>
/*
 * Requests for approval in one region: what each is about and asks for, what the decision turns on, whose
 * it is and who asked. Each row opens the request itself, which is where it is decided.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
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
        opensWhat: t('legal.inbox.stepOn', { step: act, what: [words.act, words.lead].filter(Boolean).join(', ') }),
        isForYou: row.may_decide,
    };
};
const parts = computed(() => props.groups.map((group) => ({ ...group, rows: group.rows.map(line) })));
</script>

<template>
  <div class="asks">
    <section v-for="group in parts" :key="group.key" class="asks__group">
      <header v-if="group.title">
        <h3>{{ isolateFigures(group.title) }}</h3>
        <p v-if="group.note">{{ group.note }}</p>
      </header>
      <FirstFew v-slot="{ rows: shown }" :rows="group.rows" :most="group.key === 'mine' ? 10 : 6" inset><ul>
        <li v-for="row in shown" :key="row.id" class="ask" @click="$emit('open', row.id)">
          <div>
            <p class="ask__lead">{{ isolateFigures(row.lead) }}</p>
            <p v-if="row.act" class="ask__quiet">{{ row.act }}</p>
          </div>
          <div class="ask__facts">
            <p v-if="row.facts">{{ isolateFigures(row.facts) }}</p>
            <p v-if="row.note" class="ask__note"><bdi>{{ row.note }}</bdi></p>
            <p v-if="row.why" class="ask__quiet">{{ row.why }}</p>
          </div>
          <div>
            <p v-if="row.whose"><bdi>{{ row.whose }}</bdi></p>
            <p v-for="said in row.history" :key="said" class="ask__quiet">{{ isolateFigures(said) }}</p>
          </div>
          <div class="ask__act">
            <StatusChip v-if="row.state" :tone="row.state.tone" :label="row.state.label" />
            <UiButton size="sm" :variant="row.isForYou ? 'secondary' : 'ghost'" :aria-label="row.opensWhat" @click.stop="$emit('open', row.id)">{{ row.opens }}</UiButton>
          </div>
        </li>
      </ul></FirstFew>
    </section>
  </div>
</template>

<style scoped>
.asks { background: var(--surface); border-radius: var(--radius-lg); overflow: hidden; }
.asks p { margin: 0; line-height: var(--leading-body); }
.asks__group + .asks__group { border-block-start: 1px solid var(--border); }
.asks header { padding: var(--space-3) var(--space-4); background: var(--surface-sunken); border-block-end: 1px solid var(--border); }
.asks h3 { margin: 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.asks header p { max-width: 46rem; font-size: var(--type-1); color: var(--text-muted); }
.asks ul { margin: 0; padding: 0; list-style: none; }

.ask { display: grid; gap: var(--space-2) var(--space-5); padding: var(--space-3) var(--space-4); font-size: var(--type-1); color: var(--text); cursor: pointer; }
.ask + .ask { border-block-start: 1px solid var(--border); }
.ask:hover { background: var(--surface-sunken); }
.ask > div { min-width: 0; overflow-wrap: anywhere; }
.ask__lead { font-size: var(--type-1); font-weight: 500; }
.ask__quiet { font-size: var(--type-1); color: var(--text-muted); }
.ask__note { padding-inline-start: var(--space-3); color: var(--text-muted); border-inline-start: 2px solid var(--border-strong); }
.ask__act { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); }
@media (min-width: 900px) {
    /* The same measures in every row, so that a column can be read down. */
    .ask { grid-template-columns: minmax(0, 1.5fr) minmax(0, 1.2fr) minmax(0, 1fr) 8.5rem; align-items: start; }
    .ask__act { flex-direction: column; align-items: flex-end; justify-content: flex-start; }
}
</style>
