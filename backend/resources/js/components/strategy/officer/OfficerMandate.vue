<script setup>
/*
 * On whose authority the adviser works: the mandate that holds with its limits, those of before, and writing a new
 * one. `?mandate=` marks the one a notice or the search led to.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { heldMandate, MANDATE_TONES, mandateFields, mandateSays } from '../../../lib/strategy/officer.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMandateFacts } from '../../../composables/useMandateFacts.js';
import { useNamedRow } from '../../../composables/useNamedRow.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    officer: { type: Object, required: true },
    turn: { type: Number, default: 0 },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const factsOf = useMandateFacts();
const word = (key, values) => t(`strategy.cso.officer.mandate.${key}`, values);
const version = (one) => word('version', { n: formatNumber(one.version, { locale: locale.value }) });

/** Stopping ends the mandate, and the usual one does not take its place. */
/** Its last day is over, also while the adviser is paused. */
const hasEnded = computed(() => props.officer.state === 'mandate_ended' || props.officer.mandate?.day_passed === true);
const hasNone = computed(() => props.officer.is_usual && props.officer.state === 'stopped');

const history = useStrategyResource((ask) => ask('/officer/mandates'), { also: () => props.turn });
/** The one that waits has a place of its own above, and the one in force stands here already. */
const earlier = computed(() => (history.data.value?.data ?? []).filter(({ state }) => !['proposed', 'in_force'].includes(state.key)));
const { named, isThere } = useNamedRow('mandate', () => earlier.value.map(({ id }) => `mandate:${id}`));
const rows = computed(() => earlier.value.map((one) => ({
    key: one.id, id: `mandate:${one.id}`, marked: named.value === `mandate:${one.id}`, name: version(one), one,
    state: sentenceOf(one.state, locale.value), tone: MANDATE_TONES[one.state.key],
})));

const dialog = useDialog(() => emit('changed'));
const write = () => dialog.ask(async () => {
    const { data: people } = await center.get('/officer/people');
    const held = heldMandate(props.officer, people.find(({ id, may_answer_for_it: may }) => may && id === auth.user?.id)?.id);

    return {
        title: word('write'), body: word('writeBody'), action: word('send'), said: word('asked'), size: 'lg', held,
        fields: mandateFields(props.officer.choices, people, held, { t, locale: locale.value }),
        send: (body) => center.post('/officer/mandates', mandateSays(body)),
    };
});
</script>

<template>
  <CenterRegion :title="word('title')">
    <template v-if="officer.may.propose && !officer.proposed" #actions>
      <UiButton size="sm" :loading="dialog.opening.value !== null" @click="write">{{ word('write') }}</UiButton>
    </template>
    <div class="mandate">
      <p v-if="officer.is_usual" class="mandate__note">{{ word(hasNone ? 'none' : 'usual') }}</p>
      <p v-else class="mandate__head"><strong>{{ isolateFigures(version(officer.mandate)) }}</strong><StatusChip :tone="hasEnded ? 'warning' : MANDATE_TONES[officer.mandate.state.key]" :label="hasEnded ? t('strategy.cso.officer.stands.mandate_ended') : sentenceOf(officer.mandate.state, locale)" /></p>
      <FactList v-if="!hasNone" :facts="factsOf(officer.terms, officer.mandate)" />
      <p v-if="!officer.may.propose" class="mandate__note">{{ word('onlyAdministrators') }}</p>
      <FoldedPart v-if="rows.length > 0" :key="String(isThere)" :open="isThere" :label="`${word('earlier')} (${formatNumber(rows.length, { locale })})`">
        <RowList :rows="rows">
          <template #within="{ row }"><FactList :facts="factsOf(row.one.terms, row.one)" /></template>
        </RowList>
      </FoldedPart>
    </div>
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>

<style scoped>
.mandate { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.mandate__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-2); }
.mandate__note { max-width: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
