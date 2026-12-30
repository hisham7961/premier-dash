<script setup>
/* Every page of a centre in one list, with its search above it: behind the name of the group being read. */
import { nextTick, ref } from 'vue';
import SearchBox from '../SearchBox.vue';
import UiModal from '../UiModal.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    open: { type: Boolean, required: true },
    /** The same as `CenterNav` has them. */
    center: { type: Object, required: true },
    groups: { type: Array, required: true },
    ask: { type: Function, default: null },
    named: { type: Array, default: () => [] },
});
defineEmits(['close']);

const { t } = useI18n();
const finder = ref(null);

/** Opened to look for something: the dialog takes the focus as it opens, and the field after it. */
async function look() {
    await nextTick();
    await nextTick();
    finder.value?.focusField();
}

defineExpose({ look });
</script>

<template>
  <UiModal lightly :open="open" :title="t(center.title)" size="lg" @close="$emit('close')">
    <SearchBox
      v-if="ask" ref="finder" inline class="sheet__find" :name="`${center.search.name}-sheet`" :ask="ask"
      :pages="named" :label="t(center.search.label)" :placeholder="t(center.search.hint)"
    />
    <div class="sheet">
      <section v-for="group in groups" :key="group.key">
        <h3 class="sheet__name">{{ t(center.groupName(group.key)) }}</h3>
        <router-link
          v-for="page in group.pages"
          :key="page.to"
          :to="page.to"
          class="sheet__page"
          :class="{ 'sheet__page--current': page.current }"
          :aria-current="page.current ? 'page' : undefined"
          @click="$emit('close')"
        >{{ t(center.pageName(page.key)) }}<span v-if="page.rests" class="sheet__rests">{{ t('legal.atRest.off') }}</span></router-link>
      </section>
    </div>
  </UiModal>
</template>

<style scoped>
.sheet__find { margin-block-end: var(--space-4); }
/* Read down and then across, each group whole: no group leaves a hole beside a longer one, and the center is in sight at once. On a phone
   two columns, so that no page of the center is more than a turn of the finger away. */
.sheet { columns: 3 9rem; column-gap: var(--space-4); }
.sheet section { break-inside: avoid; padding-block-end: var(--space-4); }
.sheet__name {
    margin: 0 0 var(--space-1);
    padding-inline: var(--space-3);
    color: var(--text-3);
    font-size: var(--type-1);
    font-weight: var(--weight-word);
}
.sheet__rests { margin-inline-start: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.sheet__page {
    display: flex;
    align-items: center;
    min-height: 40px;
    padding: var(--space-1) var(--space-3);
    border-radius: var(--corner-inner);
    color: var(--text);
    font-size: var(--type-2);
    line-height: var(--leading-head);
    text-decoration: none;
}
@media (pointer: fine) { .sheet__page { min-height: 32px; } }
.sheet__page:not(.sheet__page--current):hover { background: var(--up); }
.sheet__page--current {
    background: var(--bone);
    color: var(--on-bone);
    font-weight: var(--weight-word);
}
</style>
