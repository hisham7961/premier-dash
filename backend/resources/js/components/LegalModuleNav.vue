<script setup>
/*
 * The Legal & Compliance Center's internal navigation — V4 §3.
 *
 * §3 is binding and specific: "precisely one main navigation destination for legal, regulatory,
 * tax-compliance and governance functions", with the capabilities organised "as internal pages,
 * tabs or routes inside the center". So the sidebar gains one entry and this strip is how a
 * reader moves between the center's modules. Scattering a second legal link into the sidebar, or
 * a legal item into each module's own section, is the thing §3 forbids by name.
 *
 * ## Links, not a segmented control
 *
 * `SegmentedTabs` is the house pill strip and this borrows its look, but not its mechanism: it
 * emits a value, and these are router links with real URLs. §3 requires that "a direct route
 * must revalidate permissions; saved URLs do not grant access" — which presumes a reader can
 * save a module's URL at all. A tab that only sets local state has no URL to save, no back
 * button, and nothing for the guard to revalidate.
 *
 * ## Why only the modules that exist
 *
 * §3 proposes thirteen groupings and §35 asks, at release, that every module have a navigation
 * entry and that nothing be lost to consolidation. That is a completion condition, not a licence
 * to draw eleven tabs over screens nobody has built: a tab that opens an empty page is a worse
 * answer to "where is my data" than no tab at all, and it makes the center look finished when it
 * is not. Modules appear here as they are built, and the tracker records which remain.
 *
 * ## Permission, not decoration
 *
 * A module the reader may not open is absent, exactly as `SideNav` treats a section — an
 * executive with no administrative permission should not meet a Tax tab that can only refuse
 * them. The permissions declared here are the same lists the router guard reads, because a strip
 * that disagrees with the guard sends readers to `/forbidden` from a link it drew for them.
 * The list itself lives in `lib/legalModules.js`, and `router.test.mjs` holds it to the router's
 * own permission table.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { LEGAL_MODULES } from '../lib/legalModules.js';

const auth = useAuthStore();
const route = useRoute();
const { t } = useI18n();

const modules = computed(() =>
    LEGAL_MODULES.filter((m) => m.permission.every((p) => auth.can(p))).map((m) => ({
        ...m,
        label: t(`legal.modules.${m.key}`),
        current: m.exact ? route.path === m.to : route.path.startsWith(m.to),
    })),
);
</script>

<template>
  <!--
    Hidden entirely when one module is all the reader can open: a strip of one is a pill with a
    word in it, and it would sit at the top of every center screen saying nothing.
  -->
  <nav v-if="modules.length > 1" class="lmod" :aria-label="t('legal.title')">
    <router-link
      v-for="module in modules"
      :key="module.to"
      :to="module.to"
      class="lmod__item"
      :class="{ 'lmod__item--current': module.current }"
      :aria-current="module.current ? 'page' : undefined"
    >{{ module.label }}</router-link>
  </nav>
</template>

<style scoped>
/*
 * The house pill strip's surfaces, so the center reads as part of the application rather than
 * as a second application inside it. `--surface-raised` for the current module rather than
 * `--surface`, for the reason `SegmentedTabs` records: against the sunken track, `--surface` is
 * a two-step difference in the dark theme and nobody can see which tab they are on.
 */
.lmod {
    display: inline-flex;
    padding: 3px;
    gap: 2px;
    margin-block-end: 20px;
    background: var(--surface-sunken);
    border-radius: 999px;
    max-width: 100%;
    overflow-x: auto;
    scrollbar-width: none;
}

.lmod::-webkit-scrollbar { display: none; }

.lmod__item {
    color: var(--text-muted);
    font-size: 13.5px;
    font-weight: 600;
    padding: 6px 14px;
    border-radius: 999px;
    white-space: nowrap;
    min-height: 32px;
    display: inline-flex;
    align-items: center;
    text-decoration: none;
    transition: background-color var(--motion-base) var(--enter), color var(--motion-base) var(--enter);
}

.lmod__item:hover {
    color: var(--text);
}

.lmod__item--current {
    background: var(--surface-raised);
    color: var(--text);
    box-shadow: var(--e1);
}
</style>
