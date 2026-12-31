<script setup>
/*
 * The checks every result goes through, by what it means when one does not hold: the critical ones first. Whether
 * anybody may set them aside is said once over those it is true of. In a hand each weight is one line that names its checks, and opens to how
 * they are looked at.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import StateMark from '../shared/StateMark.vue';
import { markOf } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    checks: { type: Array, required: true },
    /** The weights in the words of the server, `{ code, en, ar }`. */
    severities: { type: Array, required: true },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.quality.rules.${key}`);
const ORDER = ['critical', 'material', 'minor'];
const place = (code) => (ORDER.indexOf(code) + 1) || 9;
const weights = computed(() => [...Map.groupBy(props.checks, ({ severity }) => severity ?? null).entries()].map(([code, some]) => ({
    code: code ?? 'none', told: code === null ? null : markOf('severity', props.severities.find((one) => one.code === code)),
    parts: [false, true].map((may) => ({ may, some: some.filter((one) => Boolean(one.may_be_set_aside) === may) })).filter((part) => part.some.length > 0),
})).sort((one, other) => place(one.code) - place(other.code)));
const isNarrow = useNarrow('row');
const allOf = (one) => one.parts.flatMap(({ some }) => some);
const labelOf = (one) => inOneLine([one.told ? saidIn(one.told, locale.value) : t('workforce.quality.overview.check'), formatNumber(allOf(one).length, { locale: locale.value })], locale.value);
const namesOf = (one) => formatList(allOf(one).map((check) => inLocale(check, 'name', locale.value)), locale.value);
const asideOf = (may) => word(may ? 'maySetAside' : 'neverSetAside');
</script>

<template>
  <div class="weights">
    <section v-for="one in weights" :key="one.code" class="weight">
      <h3 v-if="!isNarrow"><StateMark v-if="one.told" :told="one.told" /><template v-else>{{ t('workforce.quality.overview.check') }}</template></h3>
      <component :is="isNarrow ? FoldedPart : 'div'" v-bind="isNarrow ? { label: labelOf(one), says: namesOf(one) } : {}">
        <template v-for="part in one.parts" :key="String(part.may)">
          <p class="weight__aside">{{ word('aside') }}: {{ asideOf(part.may) }}</p>
          <ul><li v-for="check in part.some" :key="check.key"><strong>{{ inLocale(check, 'name', locale) }}</strong><span>{{ inLocale(check, 'how', locale) }}</span></li></ul>
        </template>
      </component>
    </section>
  </div>
</template>

<style scoped>
.weights { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--space-6); align-items: start; }
.weight { min-width: 0; }
.weight h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); }
.weight__aside { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.weight ul + .weight__aside { margin-block-start: var(--space-5); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.weight ul { display: grid; gap: var(--space-4); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.weight li { display: grid; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.weight li strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.weight li span { color: var(--text-2); }
@media (max-width: 640px) { .weights { gap: var(--space-2); } .weight :deep(.fold--part) { --table-inset: 0; background: none; } .weight :deep(summary) { padding-block: var(--space-2); } }
</style>
