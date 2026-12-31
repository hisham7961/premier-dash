<script setup>
/*
 * Whether the European regulation reaches this business: somebody's recorded answer, and never a guess from an address. It is a
 * question of its own beside the one the area's page leads with, so it has a piece of its own beside that answer.
 */
import { computed } from 'vue';
import Tile from '../../../layout/Tile.vue';
import UiButton from '../../../UiButton.vue';
import { isolateFigures } from '../../../figureText.js';
import { useI18n } from '../../../../i18n/index.js';
import { quoted, recordPlace, said } from '../../../../lib/compliance.js';
import { formatDate } from '../../../../lib/format.js';

const props = defineProps({
    module: { type: Object, required: true },
    entity: { type: Number, required: true },
    workspace: { type: String, required: true },
    actions: { type: Object, required: true },
    /** Where it is the piece beside the lead. */
    grips: { type: Object, default: null },
});
defineEmits(['add']);

const { t, locale } = useI18n();

const regime = computed(() => props.module.on_file.regime);
const kind = computed(() => props.module.registers.find((one) => one.key === 'regime_determination'));
const who = computed(() => regime.value.determined_on && isolateFigures(t('legal.compliance.regime.determined', {
    name: quoted(regime.value.determined_by ?? t('legal.compliance.nobody')), date: formatDate(regime.value.determined_on, locale.value),
})));
</script>

<template>
  <Tile class="regime" :title="t('legal.compliance.regime.title')" :grips="grips ?? undefined">
    <p class="regime__answer"><i v-if="regime.state === 'undetermined'" class="hatched" aria-hidden="true" />{{ said(regime, locale) }}</p>
    <p v-if="said(regime, locale, 'basis')" class="regime__says">{{ said(regime, locale, 'basis') }}</p>
    <p v-if="who" class="regime__says">
      {{ who }}
      <router-link v-if="regime.record_id" :to="recordPlace(workspace, module.key, regime.record_id, entity)">{{ t('legal.compliance.regime.reasons') }}</router-link>
    </p>
    <p v-if="regime.state === 'undetermined'" class="regime__says">{{ t('legal.compliance.regime.notGuessed') }}</p>
    <p v-if="!regime.rules_available" class="regime__says">{{ t('legal.compliance.regime.noRules') }}</p>
    <UiButton v-if="actions.mayWrite.value && kind" class="regime__act" size="sm" @click="$emit('add', kind)">{{ t('legal.compliance.regime.record') }}</UiButton>
  </Tile>
</template>

<style scoped>
.regime :deep(.tile__body) { display: grid; align-content: start; gap: var(--space-1); }
.regime__answer { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
.regime__answer i { flex: none; inline-size: var(--space-4); block-size: var(--space-4); border-radius: var(--corner-mark); }
.regime__says { margin: 0; max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.regime__says a { color: var(--text); text-decoration-line: underline; }
.regime__act { justify-self: start; margin-block-start: var(--space-2); }
</style>
