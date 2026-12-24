<script setup>
/* Every page of the center in one list, with its search above it: what a narrow window has instead of the column. */
import { nextTick, ref } from 'vue';
import SearchBox from '../SearchBox.vue';
import UiModal from '../UiModal.vue';
import { legalChoices as choicesApi } from '../../api/endpoints.js';
import { useNamedPages } from '../../composables/useNamedPages.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    open: { type: Boolean, required: true },
    /** From `legalNavigation()`. */
    groups: { type: Array, required: true },
    maySearch: { type: Boolean, required: true },
    /** What a page is called, as the column beside the page calls it. */
    nameOf: { type: Function, required: true },
});
defineEmits(['close']);

const { t } = useI18n();
const { ofTheCenter } = useNamedPages();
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
  <UiModal lightly :open="open" :title="t('legal.title')" size="lg" @close="$emit('close')">
    <SearchBox
      v-if="maySearch" ref="finder" inline class="sheet__find" name="legal-search-sheet" :ask="choicesApi.search"
      :pages="ofTheCenter" :label="t('legal.search.label')" :placeholder="t('legal.search.hint')"
    />
    <div class="sheet">
      <section v-for="group in groups" :key="group.key">
        <h3 class="sheet__name">{{ t(`legal.groups.${group.key}`) }}</h3>
        <router-link
          v-for="page in group.pages"
          :key="page.to"
          :to="page.to"
          class="sheet__page"
          :class="{ 'sheet__page--current': page.current }"
          :aria-current="page.current ? 'page' : undefined"
          @click="$emit('close')"
        >{{ nameOf(page) }}<span v-if="page.rests" class="sheet__rests">{{ t('legal.atRest.off') }}</span></router-link>
      </section>
    </div>
  </UiModal>
</template>

<style scoped>
.sheet__find { margin-block-end: 20px; }
.sheet {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 230px), 1fr));
    gap: 20px 24px;
}
.sheet__name {
    margin: 0 0 4px;
    padding-inline: 10px;
    color: var(--text-muted);
    font-size: 13px;
    font-weight: 600;
}
.sheet__rests { margin-inline-start: 8px; font-size: 12px; color: var(--text-muted); }
.sheet__page {
    display: flex;
    align-items: center;
    min-height: 40px;
    padding: 0 10px;
    border-radius: var(--radius-sm);
    color: var(--text);
    font-size: 14.5px;
    text-decoration: none;
}
.sheet__page:hover { background: var(--surface-sunken); }
.sheet__page--current {
    background: var(--brand-50);
    color: var(--brand-ink);
    font-weight: 600;
}
</style>
