<script setup>
/*
 * How long things are kept, as a way: the days they hold, then the days their text still stands once they ended, hatched where it goes by itself. Kinds with the
 * same terms share one drawing and stand under it by name, each with who lets it in and the change of its terms.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ kind, name, enters, never, byRule, stays, forget, goes }]`: the words, and by `never`, `byRule` and `goes` whether no rule may let it in, one does, and its text goes by itself. */
    terms: { type: Array, required: true },
    mayChange: { type: Boolean, default: false },
});
const emit = defineEmits(['change']);
const { t } = useI18n();
const groups = computed(() => [...Map.groupBy(props.terms, ({ stays, forget }) => `${stays} ${forget}`)].map(([key, some]) => ({ key, stays: some[0].stays, forget: some[0].forget, goes: some[0].goes, some })));
const word = (key) => t(`workforce.memory.terms.${key}`);
</script>

<template>
  <section v-for="group in groups" :key="group.key" class="terms">
    <div class="terms__way">
      <p><Stretch look="full" hue="teal" /><small>{{ word('stays') }}</small>{{ group.stays }}</p>
      <p><Stretch :look="group.goes ? 'open' : 'rest'" hue="teal" /><small>{{ word('forget') }}</small>{{ group.forget }}</p>
    </div>
    <ul>
      <li v-for="one in group.some" :key="one.kind">
        <UiIcon :name="one.byRule ? 'assistant' : 'person'" :size="20" />
        <p><b>{{ one.name }}</b><span><template v-if="!one.never">{{ word('byRule') }}: </template>{{ one.enters }}</span></p>
        <UiButton v-if="mayChange" size="sm" :aria-label="`${word('change')}: ${one.name}`" @click="emit('change', one.kind)">{{ word('change') }}</UiButton>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.terms + .terms { margin-block-start: var(--space-6); padding-block-start: var(--space-6); border-block-start: 1px solid var(--line); }
.terms p { margin: 0; }
.terms__way { display: grid; grid-template-columns: 3fr 2fr; gap: var(--space-1); }
.terms__way p { min-inline-size: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.terms__way :deep(.stretch) { block-size: 28px; margin-block-end: var(--space-3); }
.terms__way small { display: block; margin-block-end: var(--space-1); font-size: var(--type-1); font-weight: 400; color: var(--text-2); }
.terms ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: 0 var(--space-7); margin: var(--space-5) 0 0; padding: 0; list-style: none; }
.terms li { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); padding-block: var(--space-3); color: var(--text-2); }
.terms li p { font-size: var(--type-1); line-height: var(--leading-body); }
.terms b { display: block; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
</style>
