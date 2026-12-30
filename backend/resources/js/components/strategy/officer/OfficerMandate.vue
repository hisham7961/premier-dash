<script setup>
/*
 * On whose authority the adviser works: what it may do in a day as three figures, until when and who answers for it, the rest of
 * the mandate and those of before folded, and writing a new one. `?mandate=` marks the one a notice or the search led to.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { heldMandate, MANDATE_TONES, mandateFields, mandateSays } from '../../../lib/strategy/officer.js';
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

/** What a day may come to leads; its last day and who answers for it stand under that, and the rest opens. */
const facts = computed(() => factsOf(props.officer.terms, props.officer.mandate));
const DAILY = ['steps_a_day', 'minutes_a_day', 'tasks_a_day'];
const most = computed(() => facts.value.filter(({ key }) => DAILY.includes(key)).map((one) => ({ ...one, label: word(`daily.${one.key}`) })));
const days = computed(() => facts.value.filter(({ key }) => ['responsible', 'until'].includes(key)));
const rest = computed(() => facts.value.filter(({ key }) => ![...DAILY, 'responsible', 'until'].includes(key)));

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
  <Tile :title="word('title')" :period="officer.is_usual ? null : version(officer.mandate)" :wide="5">
    <template v-if="officer.may.propose && !officer.proposed" #acts>
      <UiButton size="sm" :loading="dialog.opening.value !== null" @click="write">{{ word('write') }}</UiButton>
    </template>
    <div class="mandate">
      <p v-if="officer.is_usual" class="mandate__note">{{ word(hasNone ? 'none' : 'usual') }}</p>
      <p v-else-if="hasEnded || officer.mandate.state.key !== 'in_force'" class="mandate__state"><StatusChip :tone="hasEnded ? 'warning' : MANDATE_TONES[officer.mandate.state.key]" :label="hasEnded ? t('strategy.cso.officer.stands.mandate_ended') : sentenceOf(officer.mandate.state, locale)" /></p>
      <dl v-if="!hasNone" class="mandate__most">
        <div v-for="one in most" :key="one.key"><dt>{{ one.label }}</dt><dd class="num">{{ one.value }}</dd></div>
      </dl>
      <p v-if="most.length > 0 && !hasNone" class="mandate__note">{{ word('mostADay') }}</p>
      <FactList v-if="!hasNone && days.length > 0" :facts="days" />
      <FoldedPart v-if="!hasNone" :label="word('rest')"><FactList :facts="rest" /></FoldedPart>
      <p v-if="!officer.may.propose" class="mandate__note">{{ word('onlyAdministrators') }}</p>
      <FoldedPart v-if="rows.length > 0" :key="String(isThere)" :open="isThere" :label="`${word('earlier')} (${formatNumber(rows.length, { locale })})`">
        <RowList :rows="rows">
          <template #within="{ row }"><FactList :facts="factsOf(row.one.terms, row.one)" /></template>
        </RowList>
      </FoldedPart>
    </div>
    <LegalDialog :dialog="dialog" />
  </Tile>
</template>

<style scoped>
.mandate { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.mandate__most { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0; }
.mandate__most dt { font-size: var(--type-1); color: var(--text-2); }
.mandate__most dd { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.mandate__state { margin: 0; }
.mandate__note { max-width: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
