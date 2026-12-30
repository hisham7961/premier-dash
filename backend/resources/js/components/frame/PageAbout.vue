<script setup>
/*
 * What a page is there for, behind one mark at the end of the row of its pages, so that nothing stands over its first figure. Whoever
 * hears the page hears it with the mark. `PageHeader` puts it there.
 */
import { computed, useId } from 'vue';
import DropMenu from '../ui/DropMenu.vue';
import UiIcon from '../UiIcon.vue';
import InBar from './InBar.vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

/** A sentence, or several that each stand for themselves. */
const props = defineProps({ says: { type: [String, Array], required: true } });

/* The server's own note often opens with what the page has said already: what one sentence has said, a later one does not say again. */
const bare = (one) => one.replace(/^و(?=ال)/, '').replace(/[.؟?!]+$/, '');
const said = computed(() => {
    const heard = new Set();
    const isNew = (one) => one.split(' ').length < 4 || (!heard.has(bare(one)) && heard.add(bare(one)));
    return [props.says].flat().filter(Boolean).map((one) => one.split(/(?<=[.؟?!])\s+/).filter(isNew).join(' ')).filter(Boolean);
});

const { t } = useI18n();
const id = useId();
</script>

<template>
  <InBar place="purpose">
    <span class="about">
      <DropMenu look="round" :label="t('nav.purpose')" :described-by="id">
        <template #opener><UiIcon name="info" :size="18" /></template>
        <span class="about__says"><span v-for="one in said" :key="one">{{ isolateFigures(one) }}</span></span>
      </DropMenu>
      <span :id="id" hidden><template v-for="one in said" :key="one"><span>{{ one }}</span>{{ ' ' }}</template></span>
    </span>
  </InBar>
</template>

<style scoped>
.about { display: inline-flex; }
.about :deep(.drop__opener--round) { inline-size: 40px; block-size: 40px; min-block-size: 0; background: transparent; color: var(--text-3); }
.about :deep(.drop__opener--round:is(:hover, [aria-expanded='true'])) { background: var(--up); color: var(--text); }
.about__says { display: grid; gap: var(--space-2); padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); text-align: start; }
@media (pointer: coarse) { .about :deep(.drop__opener--round) { inline-size: 44px; block-size: 44px; } }
</style>
