<script setup>
/*
 * The Legal & Compliance Center's own navigation — V4 §3, owner §35.
 *
 * The main menu holds one entry for all of this. Inside it, a wide window keeps the groups in a
 * column beside the page, with the pages of the group being read under its name. A narrower one
 * has no room for that column: it shows the group, the pages beside the current one, and the whole
 * list behind a button. The search of the center stands above the list in both.
 *
 * A page the reader may not open is absent, as it is from the main menu, and so is one that is turned
 * off for every company they can open. What is listed, in which
 * group and for whom, is `lib/legalModules.js`.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import SearchBox from '../SearchBox.vue';
import UiIcon from '../UiIcon.vue';
import UiModal from '../UiModal.vue';
import WaitingCount from './WaitingCount.vue';
import { legalChoices as choicesApi } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useLegalWaitingStore } from '../../stores/legalWaiting.js';
import { useI18n } from '../../i18n/index.js';
import { legalNavigation } from '../../lib/legalModules.js';

const auth = useAuthStore();
const route = useRoute();
const { t } = useI18n();

const open = ref(false);
const siblings = ref(null);
const finder = ref(null);

const groups = computed(() => legalNavigation((permission) => auth.can(permission), route.path, auth.user?.legal_parts_off));
const current = computed(() => groups.value.find((group) => group.current) ?? null);
const pageCount = computed(() => groups.value.reduce((n, group) => n + group.pages.length, 0));

const groupName = (group) => t(`legal.groups.${group.key}`);
const pageName = (page) => t(`legal.modules.${page.key}`);
/*
 * The one entry in the main menu says how much waits for this reader in all. In here the number of
 * requests for a decision stands beside the page where they are decided, and it is asked for only here.
 */
const waiting = useLegalWaitingStore();
watch(() => route.path, () => waiting.keep(), { immediate: true });

/** Where requests are decided: the page itself, or its group while that one is closed. */
const decides = (page) => page.key === 'approvals';
const holdsDecisions = (group) => !(group.current && group.pages.length > 1) && group.pages.some(decides);

const maySearch = computed(() => auth.can('legal.view'));

async function look() {
    open.value = true;
    // The dialog takes the focus as it opens, and the field after it.
    await nextTick();
    await nextTick();
    finder.value?.focusField();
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
  <!-- One page is nothing to choose between. -->
  <div v-if="pageCount > 1" class="lnav">
    <div class="lnav__rail">
      <SearchBox
        v-if="maySearch" class="lnav__find" name="legal-search" :ask="choicesApi.search"
        :label="t('legal.search.label')" :placeholder="t('legal.search.label')"
      />
      <nav class="lnav__list" :aria-label="t('legal.title')"><ul class="lnav__groups">
        <li v-for="group in groups" :key="group.key">
          <router-link
            :to="group.to"
            class="lnav__group"
            :class="{
              'lnav__group--current': group.current,
              'lnav__group--page': group.current && group.pages.length === 1,
            }"
            :aria-current="group.current && group.pages.length === 1 ? 'page' : undefined"
          >{{ groupName(group) }}<WaitingCount v-if="holdsDecisions(group)" /></router-link>

          <ul v-if="group.current && group.pages.length > 1" class="lnav__pages">
            <li v-for="page in group.pages" :key="page.to">
              <router-link
                :to="page.to"
                class="lnav__page"
                :class="{ 'lnav__page--current': page.current }"
                :aria-current="page.current ? 'page' : undefined"
              >{{ pageName(page) }}<WaitingCount v-if="decides(page)" /></router-link>
            </li>
          </ul>
        </li>
      </ul></nav>
    </div>

    <nav class="lnav__bar" :aria-label="t('legal.title')">
      <button type="button" class="lnav__all" aria-haspopup="dialog" :aria-expanded="open" @click="open = true">
        <UiIcon name="menu" :size="16" />
        <span>{{ current ? groupName(current) : t('legal.frame.sections') }}</span>
        <span aria-hidden="true" class="lnav__caret">&#9662;</span>
      </button>
      <button v-if="maySearch" type="button" class="lnav__look" aria-haspopup="dialog" :aria-label="t('legal.search.label')" @click="look">
        <UiIcon name="search" :size="17" />
      </button>

      <div v-if="current && current.pages.length > 1" ref="siblings" class="lnav__siblings">
        <router-link
          v-for="page in current.pages"
          :key="page.to"
          :to="page.to"
          class="lnav__sibling"
          :class="{ 'lnav__sibling--current': page.current }"
          :aria-current="page.current ? 'page' : undefined"
        >{{ pageName(page) }}<WaitingCount v-if="decides(page)" class="lnav__count" /></router-link>
      </div>
    </nav>

    <UiModal :open="open" :title="t('legal.title')" size="lg" @close="open = false">
      <SearchBox
        v-if="maySearch" ref="finder" inline class="lnav__sheet-find" name="legal-search-sheet" :ask="choicesApi.search"
        :label="t('legal.search.label')" :placeholder="t('legal.search.label')"
      />
      <div class="lnav__sheet">
        <section v-for="group in groups" :key="group.key">
          <h3 class="lnav__sheet-name">{{ groupName(group) }}</h3>
          <router-link
            v-for="page in group.pages"
            :key="page.to"
            :to="page.to"
            class="lnav__sheet-page"
            :class="{ 'lnav__sheet-page--current': page.current }"
            :aria-current="page.current ? 'page' : undefined"
            @click="open = false"
          >{{ pageName(page) }}<WaitingCount v-if="decides(page)" /></router-link>
        </section>
      </div>
    </UiModal>
  </div>
</template>

<style scoped>
.lnav__rail { display: none; }

.lnav__bar {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 12px 16px 0;
}

.lnav__all {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
    min-height: 40px;
    padding: 0 14px;
    border: 1px solid var(--border-strong);
    border-radius: 999px;
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
}
.lnav__all:hover { background: var(--surface-sunken); }
.lnav__look {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 40px;
    height: 40px;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: var(--text-muted);
    cursor: pointer;
}
.lnav__look:hover { background: var(--surface-sunken); color: var(--text); }
.lnav__caret { color: var(--text-muted); font-size: 11px; }

/* The pages beside this one scroll under the edge; the button that lists every page does not. */
.lnav__siblings {
    display: flex;
    gap: 2px;
    min-width: 0;
    overflow-x: auto;
    scrollbar-width: none;
}
.lnav__siblings::-webkit-scrollbar { display: none; }

.lnav__sibling {
    display: inline-flex;
    align-items: center;
    min-height: 40px;
    padding: 0 12px;
    border-radius: 999px;
    color: var(--text-muted);
    font-size: 13.5px;
    font-weight: 500;
    text-decoration: none;
    white-space: nowrap;
}
.lnav__sibling:hover { color: var(--text); }
.lnav__sibling--current {
    background: var(--brand-50);
    color: var(--brand-ink);
    font-weight: 600;
}

.lnav__sheet-find { margin-block-end: 20px; }
.lnav__sheet {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 230px), 1fr));
    gap: 20px 24px;
}
.lnav__sheet-name {
    margin: 0 0 4px;
    padding-inline: 10px;
    color: var(--text-muted);
    font-size: 13px;
    font-weight: 600;
}
.lnav__sheet-page {
    display: flex;
    align-items: center;
    min-height: 40px;
    padding: 0 10px;
    border-radius: var(--radius-sm);
    color: var(--text);
    font-size: 14.5px;
    text-decoration: none;
}
.lnav__sheet-page:hover { background: var(--surface-sunken); }
.lnav__sheet-page--current {
    background: var(--brand-50);
    color: var(--brand-ink);
    font-weight: 600;
}

@media (min-width: 900px) {
    .lnav__bar { padding: 20px 32px 0; }
}

@media (min-width: 1280px) {
    .lnav__bar { display: none; }

    .lnav {
        flex-shrink: 0;
        width: 224px;
        border-inline-end: 1px solid var(--border);
    }
    .lnav__rail {
        display: flex;
        flex-direction: column;
        position: sticky;
        /* The height of the bar at the top of the application, which is sticky as well. */
        inset-block-start: 56px;
        max-height: calc(100vh - 56px);
        /* What a search finds lies over the page beside it, and under that bar. */
        z-index: 20;
    }
    .lnav__find {
        --search-panel: min(420px, 60vw);
        flex: none;
        margin: 20px 12px 0;
    }
    .lnav__list {
        min-height: 0;
        overflow-y: auto;
        padding: 14px 12px 32px;
    }
    .lnav__groups,
    .lnav__pages {
        list-style: none;
        margin: 0;
        padding: 0;
    }
    .lnav__group,
    .lnav__page {
        display: flex;
        align-items: center;
        min-height: 34px;
        padding: 4px 12px;
        border-radius: var(--radius-sm);
        color: var(--text-muted);
        font-size: 13.5px;
        text-decoration: none;
    }
    .lnav__group { font-weight: 500; }
    .lnav__group:hover,
    .lnav__page:hover {
        background: var(--surface-sunken);
        color: var(--text);
    }
    .lnav__group--current {
        color: var(--text);
        font-weight: 600;
    }
    .lnav__group--page,
    .lnav__page--current,
    .lnav__group--page:hover,
    .lnav__page--current:hover {
        background: var(--brand-50);
        color: var(--brand-ink);
        font-weight: 600;
    }
    .lnav__pages {
        margin: 2px 0 8px;
        margin-inline-start: 12px;
        padding-inline-start: 8px;
        border-inline-start: 1px solid var(--border);
    }
}
</style>
