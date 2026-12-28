<script setup>
/* Whether the European regulation reaches this business: somebody's recorded answer, and never a guess from an address. */
import { computed } from 'vue';
import PageSection from '../../../PageSection.vue';
import StatusChip from '../../../StatusChip.vue';
import UiButton from '../../../UiButton.vue';
import { isolateFigures } from '../../../figureText.js';
import { useI18n } from '../../../../i18n/index.js';
import { quoted, recordPlace, said, toneOf } from '../../../../lib/compliance.js';
import { formatDate } from '../../../../lib/format.js';

const props = defineProps({
    module: { type: Object, required: true },
    entity: { type: Number, required: true },
    workspace: { type: String, required: true },
    actions: { type: Object, required: true },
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
  <PageSection :title="t('legal.compliance.regime.title')">
    <template v-if="actions.mayWrite.value && kind" #actions>
      <UiButton size="sm" @click="$emit('add', kind)">{{ t('legal.compliance.regime.record') }}</UiButton>
    </template>
    <div class="regime">
      <StatusChip :tone="toneOf(regime.state === 'undetermined' ? 'undecided' : regime.state)" :label="said(regime, locale)" />
      <p v-if="said(regime, locale, 'basis')" class="regime__basis">{{ said(regime, locale, 'basis') }}</p>
      <p v-if="who" class="regime__who">
        {{ who }}
        <router-link v-if="regime.record_id" :to="recordPlace(workspace, module.key, regime.record_id, entity)">{{ t('legal.compliance.regime.reasons') }}</router-link>
      </p>
      <p v-if="regime.state === 'undetermined'" class="regime__basis">{{ t('legal.compliance.regime.notGuessed') }}</p>
      <p v-if="!regime.rules_available" class="regime__basis">{{ t('legal.compliance.regime.noRules') }}</p>
    </div>
  </PageSection>
</template>

<style scoped>
.regime { display: grid; justify-items: start; gap: var(--space-2); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.regime__basis, .regime__who { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.regime__who a { color: var(--brand-ink); text-decoration-line: underline; }
</style>
