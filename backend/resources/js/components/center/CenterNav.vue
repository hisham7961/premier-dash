<script setup>
/*
 * The navigation inside a centre: what `lib/center.js` makes of its list of pages for one reader.
 *
 * One row under the command bar: the group being read, the pages of that group with the rest of them under "more", and behind
 * the name of the group every page of the centre with its search (`CenterNavSheet`).
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import CenterNavSheet from './CenterNavSheet.vue';
import PagesRow from '../frame/PagesRow.vue';
import UiIcon from '../UiIcon.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** As `lib/center.js` describes one. */
    center: { type: Object, required: true },
    /** From `navigationOf()`. */
    groups: { type: Array, required: true },
    /** Whom the search of the centre asks, or null where this reader has none. */
    ask: { type: Function, default: null },
    /** Whom it asks is still to be known: its place is kept, so that the pages beside it do not move when it comes. */
    waits: { type: Boolean, default: false },
    /** The pages it finds by name, from `useNamedPages()`. */
    named: { type: Array, default: () => [] },
    /** One page is nothing to choose between, except where there is something to search. */
    evenOne: { type: Boolean, default: false },
});

const route = useRoute();
const { t } = useI18n();

const open = ref(false);
const sheet = ref(null);

const current = computed(() => props.groups.find((group) => group.current) ?? null);
const pageCount = computed(() => props.groups.reduce((n, group) => n + group.pages.length, 0));

const groupName = (group) => t(props.center.groupName(group.key));
const pages = computed(() => (current.value?.pages ?? []).map((page) => ({ ...page, label: t(props.center.pageName(page.key)) })));

function look() {
    open.value = true;
    sheet.value?.look();
}

watch(() => route.path, () => { open.value = false; });
</script>

<template>
  <Teleport defer to="#row-pages">
    <div v-if="pageCount > (evenOne ? 0 : 1)" class="cnav">
      <PagesRow :key="current?.key" :pages="pages.length > 1 ? pages : []" :label="current ? groupName(current) : t(center.title)">
        <template #lead>
          <button type="button" class="cnav__all" aria-haspopup="dialog" :aria-expanded="open" :title="`${current ? groupName(current) : t('legal.frame.sections')}: ${t('nav.ofCenter')}`" @click="open = true">
            <span>{{ current ? groupName(current) : t('legal.frame.sections') }}</span>
            <UiIcon class="cnav__caret" name="down" :size="14" />
          </button>
        </template>
        <template v-if="ask || waits" #end>
          <span v-if="!ask" class="cnav__look skeleton" aria-hidden="true" />
          <button v-else type="button" class="cnav__look" aria-haspopup="dialog" :aria-label="t(center.search.label)" :title="t(center.search.label)" @click="look"><UiIcon name="search" :size="18" /></button>
        </template>
      </PagesRow>

      <CenterNavSheet ref="sheet" :open="open" :center="center" :groups="groups" :ask="ask" :named="named" @close="open = false" />
    </div>
  </Teleport>
</template>

<style scoped>
.cnav__all, .cnav__look {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: none;
    gap: var(--space-2);
    min-height: 40px;
    padding: 0 var(--space-4);
    border: 0;
    border-radius: var(--corner-pill);
    background: var(--tile);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    white-space: nowrap;
    cursor: pointer;
}
.cnav__all:hover, .cnav__look:hover { background: var(--up); }
.cnav__all { flex: 0 1 auto; min-width: 0; }
.cnav__all > span { overflow: hidden; text-overflow: ellipsis; }
@media (max-width: 899px) { .cnav { padding-block-end: var(--space-2); } .cnav__all { min-width: min-content; padding: var(--space-2) var(--space-3); white-space: normal; text-align: start; } .cnav__all > span { line-height: var(--leading-head); overflow-wrap: break-word; text-wrap: balance; } }
.cnav__caret { color: var(--text-3); }
.cnav__look { width: 40px; margin-inline-start: auto; padding: 0; }
</style>
