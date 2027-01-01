<script setup>
/*
 * The pages that belong together, in one row whatever the window: those that have room, and the rest under "more".
 *
 *     <PagesRow :pages="[{ to, label, current, rests, apart, key }]" :label="t('nav.groupRecords')" />
 *
 * The page being read is always in sight. Every page is a link in the document from the start, so that a reader without
 * eyes for the row finds all of them. A page with words in `apart` stands under "more" in any case, below those words. A `key`
 * is only needed where `to` is no string. `lead` and `end` hold what stands before and after the row.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useSlots, watch } from 'vue';
import DropMenu from '../ui/DropMenu.vue';
import UiIcon from '../UiIcon.vue';
import { useNarrow } from '../../composables/useNarrow.js';
import { useSlidingMark } from '../../composables/useSlidingMark.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    pages: { type: Array, required: true },
    label: { type: String, required: true },
    /** `row` stands under the command bar, `tabs` within a page. */
    look: { type: String, default: 'row' },
});

const { t } = useI18n();
const outer = ref(null);
const row = ref(null);
const mark = ref(null);
const isApart = computed(() => props.pages.map((page) => Boolean(page.apart) && !page.current));
const apart = () => isApart.value.flatMap((one, index) => (one ? [index] : []));
/** The places in the list that have no room, or stand apart. */
const under = ref(apart());

const keyOf = (page) => page.key ?? page.to;
const current = computed(() => props.pages.findIndex((page) => page.current));
const { place, ready, again } = useSlidingMark(row, mark, () => (current.value < 0 ? null : keyOf(props.pages[current.value])), '[aria-current="page"]');

// Which pages have room changes where the one being read stands, and not how wide the row is.
watch(under, again, { flush: 'post' });

const MORE = 104;

/** What a link takes with its name in full in one line, also where it stands in two. */
function widthOf(link) {
    const name = link.querySelector?.('.pages__name');

    return link.offsetWidth + (name ? Math.max(0, name.scrollWidth - name.clientWidth) : 0);
}

/**
 * A small window has no room for the area, the pages beside this one and a way to the rest: there the page being read is the
 * button that opens the others.
 */
const narrow = useNarrow();
const slots = useSlots();
const isOneButton = computed(() => narrow.value && Boolean(slots.lead) && current.value >= 0 && under.value.length > 0);
const listed = computed(() => (isOneButton.value ? props.pages.map((_, index) => index) : under.value));

function fit() {
    const all = [...row.value?.querySelectorAll?.('a') ?? []];
    const wide = outer.value?.clientWidth ?? 0;
    if (wide === 0 || all.length === 0) { under.value = apart(); return; }

    const gap = Number.parseFloat(globalThis.getComputedStyle?.(row.value)?.columnGap) || 4;
    const beside = [...outer.value.children].filter((one) => one !== row.value && one.dataset?.more === undefined)
        .reduce((sum, one) => sum + one.offsetWidth + 8, 0);
    row.value.classList.add('pages__row--measured');
    const widths = all.map((one) => widthOf(one) + gap);
    row.value.classList.remove('pages__row--measured');
    const room = wide - beside - 8;
    if (!isApart.value.includes(true) && widths.reduce((sum, one) => sum + one, 0) <= room) { under.value = []; return; }

    // What is being read has its place first, and the others take what is left in their order.
    let left = room - MORE - (current.value >= 0 ? widths[current.value] : 0);
    let full = false;
    under.value = widths.flatMap((width, index) => {
        if (index === current.value) return [];
        full ||= width > left;
        if (full || isApart.value[index]) return [index];
        left -= width;

        return [];
    });
}

let watches = null;
onMounted(() => {
    fit();
    watches = new ResizeObserver(fit);
    if (outer.value) watches.observe(outer.value);
    // What stands after the row may come later than the row, and takes of its room.
    [...outer.value?.children ?? []].filter((one) => one !== row.value && one.dataset?.more === undefined).forEach((one) => watches.observe(one));
    document.fonts?.ready?.then(fit);
});
onBeforeUnmount(() => watches?.disconnect());
watch(() => props.pages, async () => { await nextTick(); fit(); }, { deep: true });
</script>

<template>
  <div ref="outer" class="pages" :class="[`pages--${look}`, { 'pages--one': isOneButton }]">
    <slot name="lead" />
    <nav v-if="pages.length > 0" ref="row" class="pages__row" :aria-label="label">
      <span v-show="ready" ref="mark" class="pages__mark" :style="place" aria-hidden="true" />
      <router-link
        v-for="(page, index) in pages" :key="keyOf(page)" :to="page.to" class="pages__page"
        :class="{ 'pages__page--now': page.current, 'pages__page--bare': page.current && !ready, 'pages__page--under': under.includes(index) }"
        :aria-current="page.current ? 'page' : undefined" :tabindex="under.includes(index) ? -1 : undefined"
      ><span class="pages__name" :title="page.current ? page.label : undefined">{{ page.label }}</span><span v-if="page.rests" class="pages__rests">{{ t('legal.atRest.off') }}</span></router-link>
    </nav>
    <span v-if="under.length > 0" data-more class="pages__more">
      <DropMenu side="end" :look="isOneButton ? 'chosen' : 'quiet'">
        <template #opener><span class="pages__name" :title="isOneButton ? pages[current].label : undefined">{{ isOneButton ? pages[current].label : t('nav.more') }}</span><UiIcon name="down" :size="14" /></template>
        <template #default="{ close }">
          <template v-for="(index, nth) in listed" :key="keyOf(pages[index])">
            <span v-if="pages[index].apart && !pages[listed[nth - 1]]?.apart" class="pages__apart">{{ pages[index].apart }}</span>
            <router-link :to="pages[index].to" :aria-current="pages[index].current ? 'page' : undefined" @click="close()">{{ pages[index].label }}<span v-if="pages[index].rests" class="pages__rests">{{ t('legal.atRest.off') }}</span></router-link>
          </template>
        </template>
      </DropMenu>
    </span>
    <slot name="end" />
  </div>
</template>

<style scoped>
.pages {
    position: relative;
    display: flex;
    align-items: center;
    gap: var(--space-2);
    min-width: 0;
}
.pages__row {
    position: relative;
    display: flex;
    gap: var(--space-1);
    min-width: 0;
    overflow: clip;
    overflow-clip-margin: 4px;
    isolation: isolate;
}
.pages__page {
    position: relative;
    z-index: 1;
    display: inline-flex;
    align-items: center;
    flex: none;
    gap: var(--space-2);
    min-height: 40px;
    padding: 0 var(--space-4);
    border-radius: var(--corner-pill);
    color: var(--text-2);
    font-size: var(--type-1);
    text-decoration: none;
    white-space: nowrap;
    transition: color var(--time-quick) var(--spring);
}
.pages__page:hover { color: var(--text); }
.pages__page--now, .pages__page--now:hover { flex: 0 1 auto; min-width: 0; color: var(--on-bone); font-weight: var(--weight-word); }
/* The room under the line is for the dots of a letter. */
.pages__name { overflow: hidden; padding-block: var(--space-2); text-overflow: ellipsis; }
.pages__page--bare { background: var(--bone); }
/* It keeps its width, which is what the next measure goes by, and takes no room. */
.pages__page--under { position: absolute; visibility: hidden; }
.pages__mark { position: absolute; z-index: 0; border-radius: var(--corner-pill); background: var(--bone); transform-origin: 0 0; }
.pages__more { flex: none; }
.pages--one .pages__row { position: absolute; inset-inline: 0; visibility: hidden; }
/* The button is what is chosen here: the mark of the row it stands for is not drawn at all. */
.pages--one .pages__mark { display: none; }
/* In a small window both say their names in full, in two lines where one has no room. */
.pages--one .pages__more { flex: 0 1 auto; min-width: min-content; }
.pages--one .pages__more :deep(.drop) { max-width: 100%; }
.pages--one .pages__more :deep(.drop__opener) { min-width: min-content; padding: var(--space-2) var(--space-3); white-space: normal; text-align: start; }
.pages--one .pages__name { overflow: visible; padding-block: 0; line-height: var(--leading-head); overflow-wrap: break-word; text-wrap: balance; }
.pages__apart { padding: var(--space-3) var(--space-3) var(--space-1); font-size: var(--type-0); color: var(--text-3); }
.pages__rests { font-size: var(--type-0); color: var(--text-3); }

/* Within a page the chosen one has a line under it, so that there are not two bone marks in two rows. */
.pages--tabs { border-block-end: 1px solid var(--line); }
.pages--tabs .pages__row { gap: var(--space-4); }
/* No name is cut: the row is never narrower than its words, and what stands after it goes under it before that. */
@media (max-width: 759px) { .pages--tabs { flex-wrap: wrap; } .pages--tabs .pages__row { flex: 1 1 min-content; min-width: min-content; max-width: max-content; } }
.pages--tabs .pages__page { padding: 0; }
.pages--tabs .pages__page--now, .pages--tabs .pages__page--now:hover { color: var(--text); }
/* The name of the page being read stands in two lines where one has no room, and is measured in one. */
.pages--tabs .pages__page--now { min-width: min-content; white-space: normal; }
.pages--tabs .pages__page--now .pages__name { padding-block: 0; line-height: var(--leading-head); text-wrap: balance; }
.pages--tabs .pages__row--measured .pages__page--now { white-space: nowrap; }
/* The way to the rest stands as far from the last name as the names from each other. */
.pages--tabs .pages__more :deep(.drop__opener) { padding-inline: var(--space-2); }
.pages--tabs .pages__page--bare { background: none; box-shadow: inset 0 -2px 0 var(--bone); }
.pages--tabs .pages__mark { border-radius: 0; background: linear-gradient(var(--bone), var(--bone)) bottom / 100% 2px no-repeat; }
</style>
