<script setup>
/*
 * Which companies the figures on this screen cover — said out loud, and changeable from here.
 *
 * Note 1, in the owner's words: "show an option at the top for the data by company — I pick
 * one company or two or all. So there are no numbers where we do not know which company they
 * are coming from. … And of course the right to change which companies are shown from
 * anywhere, not only on the home page."
 *
 * The switcher itself was never missing: it has always been the company section of
 * `DateFilterSheet`. What was missing is that the section opens from the date pill, so the
 * only way to reach it was to go looking for the period — and the home page's own scope line
 * was static text that read "one company" and did nothing. This is that section's own control,
 * and `PageHeader` puts it on every screen that has a header.
 *
 * ## Why this component carries its own sheet
 *
 * The obvious wiring is to emit upwards and let the page open the sheet it already owns. Only
 * 19 of the 38 reporting screens with a header own one — a record list has no period to filter,
 * so it has no sheet — and on the other 19 the pill would be a control that does nothing, which
 * is worse than no pill at all. Those 19 are exactly the lists of invoices, orders, payments
 * and shipments whose rows note 6 is about.
 *
 * The sheet renders nothing until it is open (`UiModal` is `v-if`), so a page that owns one and
 * a pill that owns one cost nothing standing side by side, and the two triggers are mutually
 * exclusive — a reader opens one or the other. Both write to the same store, so whichever was
 * used the answer afterwards is the same.
 */
import { ref, computed } from 'vue';
import { useRoute } from 'vue-router';
import CompanyChip from './CompanyChip.vue';
import DateFilterSheet from './DateFilterSheet.vue';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { scopeSummary } from '../composables/companyChips.js';
import { useI18n } from '../i18n/index.js';

defineProps({
    /** On the dashboard hero, which is painted in the brand colour. As `DateRangePill`. */
    onDark: { type: Boolean, default: false },
});

const filters = useFilterStore();
const auth = useAuthStore();
const route = useRoute();
const { t, tn } = useI18n();

const open = ref(false);

/*
 * Two reasons to draw nothing, and both of them are about the pill saying something untrue
 * rather than about saving space. The guard is here rather than in `PageHeader` so that every
 * caller inherits it, the dashboard hero included.
 *
 * A reader granted one company has nothing to choose between: their figures can only be that
 * company's, and a control with one option is not a control.
 *
 * And the administration screens are configuration rather than reporting. This pill states
 * which companies the figures in front of the reader cover, and on a page of users or roles
 * there are no such figures — beside the heading "Users", "All companies" asserts that the
 * list below it is filtered by company, which it is not. The selection is still reachable from
 * every reporting screen, which is what note 1 asked for. An administration screen that really
 * is company-scoped can be given the pill back deliberately; none is assumed to be.
 */
const shown = computed(
    // An adviser chooses an engagement and not companies: those of the entity follow from it.
    // The strategic center names its own company above every page and the workforce center its office, and a second choice beside it would contradict it.
    () => auth.companies.length > 1 && !auth.isFromOutside && !String(route?.path ?? '').startsWith('/admin') && !/^\/(strategy|workforce)(\/|$)/.test(route?.path ?? ''),
);

const scope = computed(() => scopeSummary(auth.companies, filters.companies));

/*
 * Whether the single chosen company can actually be named.
 *
 * `CompanyChip` draws nothing for a company the grant does not hold — it has no honest name or
 * colour for one — and a pill whose only content was that chip would then be a glyph and a
 * caret with no words in it. `confineToGranted` makes the case rare rather than impossible
 * (the grant arrives one request after the stored selection is read back), so the pill falls
 * back to counting, which is true whatever the company turns out to be called.
 */
const namedOne = computed(
    () => scope.value.kind === 'one' && auth.companies.some((company) => company.id === scope.value.id),
);
</script>

<template>
    <!--
        One root element rather than a fragment of two, and `display: contents` so the button
        is still the flex child its container lays out. The sheet has to be rendered somewhere
        in this component's tree, and a multi-root component takes no class or attribute from
        its parent without a warning — `PageHeader` and the dashboard hero both lay their
        controls out with flex, so the wrapper must not become a box of its own.
    -->
    <span v-if="shown" class="scope">
        <button
            type="button"
            class="pill"
            :class="{ 'pill--dark': onDark }"
            :title="t('scope.change')"
            @click="open = true"
        >
            <span aria-hidden="true" class="pill__glyph">&#127970;</span>
            <span class="sr-only">{{ t('scope.companiesShown') }}: </span>
            <!--
                One company is drawn as its own chip, so the colour the owner chose for it is
                carried by the control that names it as well as by the rows underneath. The
                chip names itself to a screen reader already, so the prefix above and the
                chip's own label would be the word twice: `labelled` is false here.
            -->
            <CompanyChip v-if="namedOne" :company-id="scope.id" size="sm" :labelled="false" />
            <span v-else-if="scope.kind === 'none'">{{ t('filters.companies') }}</span>
            <span v-else-if="scope.kind === 'all'">{{ t('filters.allCompanies') }}</span>
            <span v-else>{{ tn('filters.nCompanies', scope.count) }}</span>
            <span aria-hidden="true" class="pill__caret">&#9662;</span>
        </button>

        <!-- Opened on the companies, not on the period: this control is about the companies,
             and landing the reader at the top of a sheet whose first section is the date range
             is how the switcher came to feel missing in the first place. -->
        <DateFilterSheet :open="open" section="companies" @close="open = false" />
    </span>
</template>

<style scoped>
.scope { display: contents; }
/*
 * Deliberately the same shape as `DateRangePill`: the two stand next to each other in the page
 * header and in the dashboard hero, and they answer the two halves of one question — over what
 * period, and for which companies. Two different shapes there would read as two unrelated
 * controls.
 */
.pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 14px;
    border-radius: 999px;
    border: 1px solid var(--border-strong);
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    min-height: 36px;
    max-inline-size: 100%;
}
.pill--dark {
    background: var(--surface-on-brand);
    border-color: var(--border-on-brand);
    color: var(--text-on-brand);
}
.pill:hover {
    border-color: var(--brand-500);
}
.pill--dark:hover {
    background: var(--surface-on-brand-hover);
    border-color: var(--border-on-brand-hover);
}
.pill__glyph { font-size: 14px; }
.pill__caret { font-size: 10px; opacity: 0.8; }
</style>
