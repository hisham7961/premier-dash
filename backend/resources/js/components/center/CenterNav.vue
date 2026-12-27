<script setup>
/*
 * The navigation inside a centre: what `lib/center.js` makes of its list of pages for one reader.
 *
 * The main menu holds one entry for all of it. Inside it, a wide window keeps the groups in a
 * column beside the page, with the pages of the group being read under its name. A narrower one
 * has no room for that column: it shows the group, the pages beside the current one, and the whole
 * list behind a button (`CenterNavSheet`). The search of the centre stands above the list in both.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import CenterNavSheet from './CenterNavSheet.vue';
import SearchBox from '../SearchBox.vue';
import UiIcon from '../UiIcon.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** As `lib/center.js` describes one. */
    center: { type: Object, required: true },
    /** From `navigationOf()`. */
    groups: { type: Array, required: true },
    /** The page beside it is a picture that needs the width: the line over it stands for the list until there is room for both. */
    yields: { type: Boolean, default: false },
    /** Whom the search of the centre asks, or null where this reader has none. */
    ask: { type: Function, default: null },
    /** The pages it finds by name, from `useNamedPages()`. */
    named: { type: Array, default: () => [] },
    /** One page is nothing to choose between, except where there is something to search. */
    evenOne: { type: Boolean, default: false },
});

const route = useRoute();
const { t } = useI18n();

const open = ref(false);
const siblings = ref(null);
const sheet = ref(null);

const current = computed(() => props.groups.find((group) => group.current) ?? null);
const pageCount = computed(() => props.groups.reduce((n, group) => n + group.pages.length, 0));

const groupName = (group) => t(props.center.groupName(group.key));
const pageName = (page) => t(props.center.pageName(page.key));

function look() {
    open.value = true;
    sheet.value?.look();
}

watch(() => route.path, () => { open.value = false; });

/* The pages beside this one run under the edge, and the one being read may be the one that does. */
watch([siblings, () => route.path], ([bar]) => {
    const link = [...(bar?.children ?? [])].find((child) => child.getAttribute('aria-current') === 'page');
    if (!link) return;

    const room = bar.getBoundingClientRect();
    const at = link.getBoundingClientRect();
    if (at.left < room.left || at.right > room.right) {
        bar.scrollLeft += at.left + at.width / 2 - room.left - room.width / 2;
    }
}, { flush: 'post' });
</script>

<template>
  <div v-if="pageCount > (evenOne ? 0 : 1)" class="cnav" :class="{ 'cnav--yields': yields }">
    <div class="cnav__rail">
      <SearchBox
        v-if="ask" class="cnav__find" :name="center.search.name" :ask="ask" :pages="named"
        :label="t(center.search.label)" :placeholder="t(center.search.hint)"
      />
      <nav class="cnav__list" :aria-label="t(center.title)"><ul class="cnav__groups">
        <li v-for="group in groups" :key="group.key">
          <router-link
            :to="group.to"
            class="cnav__group"
            :class="{
              'cnav__group--current': group.current,
              'cnav__group--page': group.current && group.pages.length === 1,
            }"
            :aria-current="group.current && group.pages.length === 1 ? 'page' : undefined"
          >{{ groupName(group) }}</router-link>

          <ul v-if="group.current && group.pages.length > 1" class="cnav__pages">
            <li v-for="page in group.pages" :key="page.to">
              <router-link
                :to="page.to"
                class="cnav__page"
                :class="{ 'cnav__page--current': page.current }"
                :aria-current="page.current ? 'page' : undefined"
              >{{ pageName(page) }}<span v-if="page.rests" class="cnav__rests">{{ t('legal.atRest.off') }}</span></router-link>
            </li>
          </ul>
        </li>
      </ul></nav>
    </div>

    <nav class="cnav__bar" :aria-label="t(center.title)">
      <button type="button" class="cnav__all" aria-haspopup="dialog" :aria-expanded="open" @click="open = true">
        <UiIcon name="menu" :size="16" />
        <span>{{ current ? groupName(current) : t('legal.frame.sections') }}</span>
        <UiIcon class="cnav__caret" name="down" :size="14" />
      </button>
      <button v-if="ask" type="button" class="cnav__look" aria-haspopup="dialog" :aria-label="t(center.search.label)" @click="look">
        <UiIcon name="search" :size="17" />
      </button>

      <div v-if="current && current.pages.length > 1" ref="siblings" class="cnav__siblings">
        <router-link
          v-for="page in current.pages"
          :key="page.to"
          :to="page.to"
          class="cnav__sibling"
          :class="{ 'cnav__sibling--current': page.current }"
          :aria-current="page.current ? 'page' : undefined"
        >{{ pageName(page) }}</router-link>
      </div>
    </nav>

    <CenterNavSheet ref="sheet" :open="open" :center="center" :groups="groups" :ask="ask" :named="named" @close="open = false" />
  </div>
</template>

<style scoped>
.cnav__rail { display: none; }

.cnav__bar {
    display: flex;
    align-items: center;
    gap: var(--space-1);
    padding: var(--space-3) var(--space-4) 0;
}

.cnav__all {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    flex-shrink: 0;
    min-height: 40px;
    padding: 0 var(--space-4);
    border: 1px solid var(--border-strong);
    border-radius: var(--corner-pill);
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
}
.cnav__all:hover { background: var(--surface-sunken); }
.cnav__look {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 40px;
    height: 40px;
    border: 0;
    border-radius: var(--corner-pill);
    background: transparent;
    color: var(--text-muted);
    cursor: pointer;
}
.cnav__look:hover { background: var(--surface-sunken); color: var(--text); }
.cnav__caret { color: var(--text-muted); font-size: var(--type-0); }

/* The pages beside this one scroll under the edge; the button that lists every page does not. */
.cnav__siblings {
    display: flex;
    gap: var(--space-1);
    min-width: 0;
    overflow-x: auto;
    scrollbar-width: none;
}
.cnav__siblings::-webkit-scrollbar { display: none; }

.cnav__sibling {
    display: inline-flex;
    align-items: center;
    min-height: 40px;
    padding: 0 var(--space-3);
    border-radius: var(--corner-pill);
    color: var(--text-muted);
    font-size: var(--type-1);
    font-weight: 500;
    text-decoration: none;
    white-space: nowrap;
}
.cnav__sibling:hover { color: var(--text); }
.cnav__sibling--current {
    background: var(--brand-50);
    color: var(--brand-ink);
    font-weight: 500;
}

/* On a phone what is left of the line holds half a name, and the button beside it lists every page. */
@media (max-width: 639px) {
    .cnav__siblings { display: none; }
}

@media (min-width: 900px) {
    .cnav__bar { padding: var(--space-5) var(--space-6) 0; }
}

@media (min-width: 1280px) {
    .cnav__bar { display: none; }

    .cnav {
        flex-shrink: 0;
        width: 224px;
        border-inline-end: 1px solid var(--border);
    }
    .cnav__rail {
        display: flex;
        flex-direction: column;
        position: sticky;
        /* The height of the bar at the top of the application, which is sticky as well. */
        inset-block-start: 56px;
        max-height: calc(100vh - 56px);
        /* What a search finds lies over the page beside it, and under that bar. */
        z-index: 20;
    }
    .cnav__find {
        --search-panel: min(420px, 60vw);
        flex: none;
        margin: var(--space-4) var(--space-3) 0;
    }
    .cnav__list {
        min-height: 0;
        overflow-y: auto;
        padding: var(--space-4) var(--space-3) var(--space-6);
    }
    .cnav__groups,
    .cnav__pages {
        list-style: none;
        margin: 0;
        padding: 0;
    }
    .cnav__group,
    .cnav__page {
        display: flex;
        align-items: center;
        min-height: 34px;
        padding: var(--space-1) var(--space-3);
        border-radius: var(--radius-sm);
        color: var(--text-muted);
        font-size: var(--type-1);
        text-decoration: none;
    }
    .cnav__group { font-weight: 500; }
    .cnav__rests { margin-inline-start: auto; padding-inline-start: var(--space-2); font-size: var(--type-0); font-weight: 500; color: var(--text-muted); }
    .cnav__group:hover,
    .cnav__page:hover {
        background: var(--surface-sunken);
        color: var(--text);
    }
    .cnav__group--current {
        color: var(--text);
        font-weight: 500;
    }
    .cnav__group--page,
    .cnav__page--current,
    .cnav__group--page:hover,
    .cnav__page--current:hover {
        background: var(--brand-50);
        color: var(--brand-ink);
        font-weight: 500;
    }
    .cnav__pages {
        margin: var(--space-1) 0 var(--space-2);
        margin-inline-start: var(--space-3);
        padding-inline-start: var(--space-2);
        border-inline-start: 1px solid var(--border);
    }
}

@media (min-width: 1280px) and (max-width: 1759px) {
    .cnav--yields { width: auto; border-inline-end: 0; }
    .cnav--yields .cnav__rail { display: none; }
    .cnav--yields .cnav__bar { display: flex; padding-block-start: var(--space-3); }
}
</style>
