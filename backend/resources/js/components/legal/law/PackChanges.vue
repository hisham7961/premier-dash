<script setup>
/*
 * What one version of a pack says that another does not, rule by rule and in words. The rules that
 * say the same are counted and not listed.
 */
import { computed } from 'vue';
import Differences from './Differences.vue';
import NothingYet from '../NothingYet.vue';
import Tile from '../../layout/Tile.vue';
import RowList from '../RowList.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { said } from '../../../lib/legalDuty.js';
import { CHANGE_TONES } from '../../../lib/legalLaw.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Rows of a comparison: `{ rule_id, title, kind, change, differs, version_id, was_version_id }`. */
    changes: { type: Array, required: true },
    /** The versions it can be held against, as choices, and the chosen one. */
    against: { type: Array, required: true },
    chosen: { type: [String, Number], default: '' },
    wide: { type: Number, default: 12 },
});
defineEmits(['choose']);

const { t, tn, locale } = useI18n();
const moved = computed(() => props.changes.filter(({ change }) => change.code !== 'same'));
const same = computed(() => props.changes.length - moved.value.length);
const rows = computed(() => moved.value.map((row) => ({
    key: row.rule_id,
    name: inLocale(row, 'title', locale.value),
    to: { name: 'legal.rule', params: { version: row.version_id ?? row.was_version_id } },
    about: [said(row.kind, locale.value)],
    state: said(row.change, locale.value),
    tone: CHANGE_TONES[row.change.code] ?? 'neutral',
    differs: row.differs,
})));
</script>

<template>
  <Tile :title="t('legal.law.whatChanges')" :wide="wide" class="flat">
    <template #acts>
      <UiField :label="t('legal.law.heldAgainst')" for-id="pack-against" class="against">
        <UiSelect id="pack-against" :model-value="String(chosen)" :options="against" @update:model-value="$emit('choose', $event)" />
      </UiField>
    </template>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template #within="{ row }"><Differences v-if="row.differs.length > 0" :differs="row.differs" /></template>
    </RowList>
    <NothingYet v-else :text="t('legal.law.saysTheSame')" />
    <p v-if="same > 0 && rows.length > 0" class="same">{{ isolateFigures(tn('legal.law.sameRules', same)) }}</p>
  </Tile>
</template>

<style scoped>
.flat { --table-ground: transparent; --table-inset: 0px; }
/* Rules that say one line each stand beside each other where there is room. */
.flat :deep(> .rows), .flat :deep(.rows) { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: 0 var(--space-6); align-items: start; }
.against { min-width: 12rem; }
.same { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
