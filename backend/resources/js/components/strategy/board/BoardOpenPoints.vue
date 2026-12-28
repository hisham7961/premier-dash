<script setup>
/* What is not settled: what nobody could say of an option, what the audit found, and the work that was given out to find out. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import WorkRows from './WorkRows.vue';
import { asTyped, asWritten } from '../../../lib/bilingual.js';
import { formatFacts } from '../../../lib/format.js';
import { optionName } from '../../../lib/strategy/board.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ session: { type: Object, required: true }, forms: { type: Object, required: true }, mayPrepare: { type: Boolean, default: false } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.open.${key}`, values);
const dialog = useDialog(() => emit('done'));
const gaps = computed(() => (props.session.result?.gaps ?? []).map((one, index) => ({ key: index, name: sentenceOf(one.said, locale.value), about: [formatFacts([optionName(props.session.version, one.option) ? word('ofOption', { name: asWritten(optionName(props.session.version, one.option)) }) : null, t(`strategy.board.criteria.${one.part}`, {}, '')], locale.value)] })));
/** The title a task opens with: the gap itself, cut to what a title holds. */
const give = (title = null) => dialog.ask(() => props.forms.task(`/board-sessions/${props.session.id}/tasks`, title === null ? null : asTyped(title).slice(0, 200)));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')">
    <template #actions><OpenableLink class="way" to="/strategy/research">{{ word('research') }}</OpenableLink></template>
    <NothingYet v-if="gaps.length === 0" :text="session.result_withheld ? t('strategy.parts.region.withheld') : session.result ? word('none') : t('strategy.board.voices.notHeard')" />
    <RowList v-else :rows="gaps">
      <template v-if="mayPrepare" #acts="{ row }"><UiButton size="sm" :aria-label="word('giveOf', { what: row.name })" @click="give(row.name)">{{ word('give') }}</UiButton></template>
    </RowList>
  </CenterRegion>
  <div v-if="session.result" class="beside">
  <CenterRegion v-if="session.result.checks.length > 0 || session.result.checks_withheld" :title="word('checks')" :subtitle="word('checksNote')" :withheld="session.result.checks_withheld"><SaidLines :said="session.result.checks" /></CenterRegion>
  <CenterRegion :title="word('work')">
    <template v-if="mayPrepare" #actions><UiButton size="sm" @click="give()">{{ t('strategy.board.form.task') }}</UiButton></template>
    <WorkRows :tasks="session.work_to_settle" :empty="word('noWork')" />
  </CenterRegion>
  </div>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.beside { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-4); min-width: 0; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
