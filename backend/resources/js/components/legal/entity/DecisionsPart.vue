<script setup>
/* Everything a company's bodies decided, what of it still waits for somebody, and who may sign because of it. */
import { computed, ref } from 'vue';
import ActRegister from '../governance/ActRegister.vue';
import Desk from '../Desk.vue';
import DotCount from '../../layout/DotCount.vue';
import OpenableName from '../../OpenableName.vue';
import Paper from '../Paper.vue';
import SignersTile from './SignersTile.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { useDecisionActs } from '../../../composables/useDecisionActs.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const { entityId, may, dialog } = useEntityRecord();
const { draft } = useDecisionActs();
const read = ref(null);
/** Written and not recorded yet, or recorded and not entered with its authority. */
const waits = computed(() => (read.value ?? []).filter((one) => one.waits));
</script>

<template>
  <Desk>
    <Paper :title="t('legal.governance.register')" :subtitle="t('legal.decision.registerBody')">
      <template v-if="may.write" #actions>
        <UiButton size="sm" :loading="dialog.opening.value === 'draft'" @click="draft()">{{ t('legal.decision.write') }}</UiButton>
      </template>
      <ActRegister filters :empty="t('legal.governance.noActs')" @whole="read = $event" />
    </Paper>
    <template #side>
      <Tile v-if="read !== null" :rank="waits.length > 0 ? 'signal' : null" :title="t('legal.folder.waits')" :wide="12">
        <template v-if="waits.length > 0">
          <DotCount :count="waits.length" :lines="1" />
          <ul class="waits"><li v-for="one in waits" :key="one.id"><OpenableName :to="{ name: 'legal.decision', params: { act: one.id }, query: { entity: entityId } }"><bdi>{{ one.title }}</bdi></OpenableName><span>{{ one.chip.label }}</span></li></ul>
        </template>
        <p v-else class="none">{{ t('legal.folder.waitsNone') }}</p>
      </Tile>
      <SignersTile />
    </template>
  </Desk>
</template>

<style scoped>
.waits { display: grid; gap: var(--space-3); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.waits li { display: grid; min-width: 0; }
.waits a { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; overflow-wrap: anywhere; }
.none { margin: 0; font-size: var(--type-1); color: var(--text-2); }
</style>
