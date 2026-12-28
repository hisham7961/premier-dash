<script setup>
/*
 * Whom a rule reaches, put together from conditions: all of them or one of them, each looking at one
 * thing. A group can stand inside a group. With none at all the rule holds for everybody.
 *
 * The object it is given is edited in place: it belongs to the page that is writing the rule.
 */
import { computed } from 'vue';
import FormFields from '../FormFields.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import UiButton from '../../UiButton.vue';
import { openWith } from '../../../lib/formFields.js';
import { said } from '../../../lib/legalDuty.js';
import { emptyGroup, emptyLeaf, leafFields } from '../../../lib/legalRuleForm.js';
import { useI18n } from '../../../i18n/index.js';

defineOptions({ name: 'ConditionEditor' });
const props = defineProps({
    /** A group from `rootOf()`. Each condition in it holds what its boxes hold in `values`. */
    node: { type: Object, required: true },
    reads: { type: Array, required: true },
    offers: { type: Object, required: true },
    deep: { type: Number, default: 1 },
});

/** The grammar allows more. Nobody reads more. */
const DEEPEST = 4;

const { t, locale } = useI18n();
const fields = computed(() => leafFields(props.reads, props.offers, { t, locale: locale.value }));
const groups = computed(() => props.offers.operators.filter(({ code }) => ['all', 'any'].includes(code)).map((one) => ({ value: one.code, label: said(one, locale.value) })));

function add(node) {
    props.node.parts.push(node.leaf ? { ...node, values: openWith(fields.value, node.held) } : node);
}
const remove = (at) => props.node.parts.splice(at, 1);
</script>

<template>
  <div class="group">
    <SegmentedTabs v-if="node.parts.length > 1" v-model="node.op" :options="groups" :aria-label="t('legal.law.together')" />
    <p v-if="node.parts.length === 0" class="nobody">{{ t(deep === 1 ? 'legal.law.everybody' : 'legal.law.emptyGroup') }}</p>
    <ol v-else class="parts">
      <li v-for="(part, at) in node.parts" :key="part.key" class="part">
        <FormFields v-if="part.leaf" v-model="part.values" :fields="fields" />
        <ConditionEditor v-else :node="part" :reads="reads" :offers="offers" :deep="deep + 1" />
        <div class="part__foot">
          <label class="part__not"><input v-model="part.not" type="checkbox" /> {{ t('legal.law.not') }}</label>
          <UiButton variant="ghost" size="sm" @click="remove(at)">{{ t('legal.law.removeCondition') }}</UiButton>
        </div>
      </li>
    </ol>
    <div class="adds">
      <UiButton size="sm" :disabled="reads.length === 0" @click="add(emptyLeaf())">{{ t('legal.law.addCondition') }}</UiButton>
      <UiButton v-if="deep < DEEPEST && reads.length > 0" variant="ghost" size="sm" @click="add(emptyGroup(node.op === 'all' ? 'any' : 'all'))">{{ t('legal.law.addGroup') }}</UiButton>
    </div>
  </div>
</template>

<style scoped>
.group { display: grid; gap: var(--space-3); }
.nobody { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.parts { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.part { padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.part .part { background: var(--bg); }
.part__foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-2); }
.part__not { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 36px; font-size: var(--type-1); color: var(--text); cursor: pointer; }
.part__not input { width: 16px; height: 16px; accent-color: var(--brand-fill); }
.adds { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
