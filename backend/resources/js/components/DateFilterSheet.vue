<script setup>
/*
 * The whole analytics question in one sheet: period, companies, reporting currency and tax
 * basis. Nothing is applied until "Apply", so a half-chosen custom range never fires a
 * request — and the custom range is validated here rather than by a 422 from the server.
 */
import { ref, computed, watch } from 'vue';
import UiModal from './UiModal.vue';
import UiButton from './UiButton.vue';
import UiField from './UiField.vue';
import UiInput from './UiInput.vue';
import UiSelect from './UiSelect.vue';
import SegmentedTabs from './SegmentedTabs.vue';
import ViewChoices from './legal/ViewChoices.vue';
import { useFilterStore, RANGE_PRESETS, companyGroups, keptTwiceAmong } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /*
     * Which of the sheet's sections the reader came here for: `range`, the default and what
     * the date pill means, or `companies`, what `ScopePill` means.
     *
     * The sheet holds four questions and the period is the first of them, so a reader who
     * opened it to change company landed on the date presets and had to look for the company
     * chips below them. That is most of why note 1 reads as "the company selector is missing"
     * when it has been here all along. Nothing about the sheet's structure changes — the
     * section asked for is scrolled to and its first control focused.
     *
     * `jurisdiction` is the exception: the registers of the Legal & Compliance Center have no
     * period, currency or tax basis, so for them the sheet holds their own choices alone.
     */
    section: { type: String, default: 'range' }, // range | companies | jurisdiction
    /** On `jurisdiction`, which of its choices the page behind the sheet follows. */
    follows: { type: Array, default: () => ['place', 'activity', 'day'] },
});
/*
 * `close` only. `applied` was declared and emitted and nothing anywhere bound to it: the
 * pages watch the filter store instead, which is what actually makes the figures move.
 * A declared event with no consumer reads as the component's contract, so the next person
 * to need a hook here would wire correct work to a handler that is never called.
 */
const emit = defineEmits(['close']);

const filters = useFilterStore();
const auth = useAuthStore();
const { t } = useI18n();

const range = ref(filters.range);
const start = ref(filters.start ?? '');
const end = ref(filters.end ?? '');
const companies = ref([...filters.companies]);
const currency = ref(filters.currency ?? '');
const taxBasis = ref(filters.taxBasis);
const error = ref(null);

/** The center's own choices, taken up only by Apply like the rest of the sheet. */
const legal = computed(() => props.section === 'jurisdiction');
const NOTHING = { jurisdiction: null, activity: null, asOf: null, legalForm: null };
const view = ref(NOTHING);
const isNarrowed = computed(() => Object.values(view.value).some((value) => value !== null));

/* The companies section, so the sheet can be opened on it rather than at the top. */
const companySection = ref(null);

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) return;
        range.value = filters.range;
        start.value = filters.start ?? '';
        end.value = filters.end ?? '';
        companies.value = [...filters.companies];
        currency.value = filters.currency ?? '';
        taxBasis.value = filters.taxBasis;
        error.value = null;
        view.value = { jurisdiction: filters.jurisdiction, activity: filters.activity, asOf: filters.asOf, legalForm: filters.legalForm };

        if (props.section === 'companies') revealCompanies();
    },
);

/**
 * Bring the companies section into view and put the keyboard on it.
 *
 * Scheduled on a frame rather than on `nextTick`, which is the part worth knowing: `UiModal`
 * moves focus to the dialog panel itself one tick after it opens, so anything this does inside
 * the same flush is immediately undone — the sheet scrolls back to the top and the reader who
 * pressed the scope pill is left at the date presets again, which is the exact failure this
 * whole prop exists to prevent. A frame is unambiguously after every microtask the open has
 * queued.
 *
 * Focus goes to the section's first control, not to the section, because the panel scrolls and
 * a scroll that the keyboard has not followed strands a keyboard reader at the top of a sheet
 * whose visible part is somewhere else. `scrollIntoView` is guarded: it does not exist in
 * every rendering environment, and a sheet that opens is worth more than a sheet that scrolls.
 */
function revealCompanies() {
    requestAnimationFrame(() => {
        const section = companySection.value;
        if (!section) return;

        section.scrollIntoView?.({ block: 'nearest' });
        section.querySelector('button')?.focus();
    });
}

const presets = computed(() => [...RANGE_PRESETS, 'custom'].map((key) => ({ value: key, label: t(`range.${key}`) })));

/* Currencies on offer are the ones the companies in scope actually use, plus the user's own
   reporting currency — not a hardcoded list, which would go stale the moment a company is
   added in Odoo.

   No override is the normal state, and `null` matches no option, so the select rendered as an
   empty box under a label: a control that looks like a value the page failed to load. The
   placeholder names what no override means, so the default is a reading rather than a gap. */
const currencyOptions = computed(() => {
    const codes = new Set([auth.reportingCurrency]);
    auth.companies.forEach((company) => {
        if (company.currency_code) codes.add(company.currency_code);
    });
    return [...codes].sort().map((code) => ({ value: code, label: code }));
});

const taxOptions = computed(() => [
    { value: 'excluding_tax', label: t('filters.excludingTax') },
    { value: 'including_tax', label: t('filters.includingTax') },
]);

const mayCombine = computed(() => auth.can('reports.view_combined'));
const everyCompany = computed(() => companies.value.length === auth.companies.length);

/**
 * One tap on one company.
 *
 * There is always a company chosen, because figures always belong to one, so the last one cannot
 * be taken away. From "All companies" a tap means that company alone. A reader who may not
 * combine is choosing between companies rather than ticking them.
 */
function toggleCompany(id) {
    if (!mayCombine.value || everyCompany.value) {
        companies.value = [id];
    } else if (!companies.value.includes(id)) {
        companies.value = [...companies.value, id];
    } else if (companies.value.length > 1) {
        companies.value = companies.value.filter((c) => c !== id);
    }
}

function takeEvery() {
    companies.value = auth.companies.map((company) => company.id);
}

/*
 * The companies, under the Odoo account each belongs to — V3 §7's "one Odoo connection".
 *
 * A reader with companies in two connected accounts could not tell from this sheet which
 * account a company sat in, and two accounts can hold companies with similar names. The
 * account is a grouping of the companies already here, not a second thing to choose: nothing
 * about the stored selection, the query or any endpoint changes.
 */
const groups = computed(() => companyGroups(auth.companies));

/* Said at the moment of choosing: a business kept in two accounts would be counted twice. */
const keptTwice = computed(() => keptTwiceAmong(auth.user?.companies_kept_twice, auth.companies, companies.value));

/*
 * One account is the common case, and a heading that is always the same word is noise. So the
 * headings appear only once there are two, which is also exactly when the reader needs them.
 */
const showAccounts = computed(() => groups.value.length > 1);

/**
 * Whether this account's heading is a control or only a label.
 *
 * "Select this account" means "select every company in it", and selecting more than one
 * company is `reports.view_combined` (§8) — the server refuses the request either way, so an
 * affordance that builds that selection for a reader who may not hold it is an affordance
 * that only produces a 403. An account holding a single company is not a combination, so its
 * heading stays a control for everyone.
 */
function mayTakeWhole(group) {
    return group.companies.length === 1 || mayCombine.value;
}

/** Exactly this account's companies — no more, and not added to what was already chosen. */
function takeWhole(group) {
    companies.value = group.companies.map((company) => company.id);
}

/** True when every company of this account, and nothing else, is currently chosen. */
function isWhole(group) {
    const ids = group.companies.map((company) => company.id);
    return ids.length === companies.value.length && ids.every((id) => companies.value.includes(id));
}

function apply() {
    if (legal.value) {
        filters.setLegalView(view.value);
        emit('close');
        return;
    }

    if (range.value === 'custom') {
        if (!start.value || !end.value) {
            error.value = t('filters.custom');
            return;
        }
        if (end.value < start.value) {
            error.value = t('filters.custom');
            return;
        }
        filters.setCustomRange(start.value, end.value);
    } else {
        filters.setRange(range.value);
    }

    // `chooseCompanies`, not `setCompanies`: this is where a reader switches company, and
    // since the owner's decision of 2026-12-19 the act of choosing is what stores the
    // selection — a read naming `companies` no longer does. See `stores/filters.js`.
    filters.chooseCompanies(companies.value);
    filters.setCurrency(currency.value);
    filters.setTaxBasis(taxBasis.value);

    emit('close');
}
</script>

<template>
    <UiModal lightly :open="open" :title="t(legal ? 'legal.view.title' : 'filters.range')" @close="$emit('close')">
        <ViewChoices v-if="legal" v-model="view" :follows="follows" />
        <div v-else class="sheet">
            <div class="sheet__section">
                <p class="t-label sheet__legend">{{ t('filters.range') }}</p>
                <div class="presets">
                    <button
                        v-for="preset in presets"
                        :key="preset.value"
                        type="button"
                        class="preset"
                        :class="{ 'preset--active': preset.value === range }"
                        @click="range = preset.value"
                    >
                        {{ preset.label }}
                    </button>
                </div>
            </div>

            <div v-if="range === 'custom'" class="sheet__row">
                <UiField :label="t('filters.start')" for-id="range-start">
                    <UiInput id="range-start" v-model="start" type="date" />
                </UiField>
                <UiField :label="t('filters.end')" for-id="range-end">
                    <UiInput id="range-end" v-model="end" type="date" />
                </UiField>
            </div>

            <div v-if="auth.companies.length > 1" ref="companySection" class="sheet__section">
                <p class="t-label sheet__legend">{{ t('filters.companies') }}</p>

                <!--
                    "All companies" means every company in every account, so with more than one
                    account it stands above them rather than inside any of them. With a single
                    account it shares the row with the company chips, which is the row the sheet
                    has always drawn: a line of its own there would cost a line and say nothing.
                    Hence the same control written twice rather than a row that reads as two.
                -->
                <div v-if="showAccounts && mayCombine" class="presets">
                    <button
                        type="button"
                        class="preset"
                        :class="{ 'preset--active': everyCompany }"
                        :aria-pressed="everyCompany ? 'true' : 'false'"
                        @click="takeEvery"
                    >
                        {{ t('filters.allCompanies') }}
                    </button>
                </div>

                <!-- Grouped by the Odoo account each company belongs to. -->
                <div
                    v-for="group in groups"
                    :key="group.id ?? 'unnamed'"
                    class="group"
                    :class="{ 'group--titled': showAccounts && group.name }"
                >
                    <div v-if="showAccounts && group.name" class="group__head">
                        <p class="t-label group__name">
                            <span class="sr-only">{{ t('filters.connection') }}: </span>
                            <bdi>{{ group.name }}</bdi>
                        </p>
                        <!--
                            Present only where it can produce a selection the reader may hold.
                            Where it cannot, the account's name stays as a heading: the reader
                            is still told which account these companies are in, which is the
                            part of §7 that was missing.
                        -->
                        <button
                            v-if="mayTakeWhole(group)"
                            type="button"
                            class="group__all"
                            :class="{ 'group__all--active': isWhole(group) }"
                            :aria-pressed="isWhole(group) ? 'true' : 'false'"
                            @click="takeWhole(group)"
                        >
                            {{ t('filters.selectConnection') }}
                        </button>
                    </div>

                    <div class="presets">
                        <button
                            v-if="!showAccounts && mayCombine"
                            type="button"
                            class="preset"
                            :class="{ 'preset--active': everyCompany }"
                            :aria-pressed="everyCompany ? 'true' : 'false'"
                            @click="takeEvery"
                        >
                            {{ t('filters.allCompanies') }}
                        </button>
                        <button
                            v-for="company in group.companies"
                            :key="company.id"
                            type="button"
                            class="preset"
                            :class="{ 'preset--active': !everyCompany && companies.includes(company.id) }"
                            :aria-pressed="!everyCompany && companies.includes(company.id) ? 'true' : 'false'"
                            @click="toggleCompany(company.id)"
                        >
                            <bdi>{{ company.display_name ?? company.name }}</bdi>
                        </button>
                    </div>
                </div>

                <div aria-live="polite">
                    <p v-if="companies.length > 1" class="t-body-sm sheet__note">{{ t('filters.addedUp') }}</p>
                    <p v-for="pair in keptTwice" :key="`${pair.one}|${pair.other}`" class="t-body-sm sheet__note sheet__note--look">
                        {{ t('filters.keptTwice', pair) }}
                    </p>
                </div>
            </div>

            <div class="sheet__row">
                <UiField :label="t('filters.currency')" for-id="range-currency">
                    <UiSelect
                        id="range-currency"
                        v-model="currency"
                        :options="currencyOptions"
                        :placeholder="t('filters.currencyDefault', { code: auth.reportingCurrency })"
                    />
                </UiField>
                <UiField :label="t('filters.taxBasis')">
                    <SegmentedTabs v-model="taxBasis" :options="taxOptions" :aria-label="t('filters.taxBasis')" />
                </UiField>
            </div>

            <p v-if="error" class="t-body-sm sheet__error" role="alert">{{ error }}</p>
        </div>

        <template #footer>
            <UiButton v-if="legal && isNarrowed" variant="ghost" @click="view = NOTHING">{{ t('legal.view.everything') }}</UiButton>
            <UiButton variant="ghost" @click="$emit('close')">{{ t('app.cancel') }}</UiButton>
            <UiButton variant="primary" @click="apply">{{ t('filters.apply') }}</UiButton>
        </template>
    </UiModal>
</template>

<style scoped>
.sheet {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
}
.sheet__section {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
}
.sheet__legend {
    margin: 0;
    color: var(--text-muted);
}
.sheet__row {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: 1fr;
}
@media (min-width: 560px) {
    .sheet__row {
        grid-template-columns: 1fr 1fr;
    }
}
.presets {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
}
/* Groups sit directly under the "All companies" row; only a titled group needs separating,
   and a hairline does that better than a gap. */
.group {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
}
.group--titled {
    padding-block-start: var(--space-3);
    border-block-start: 1px solid var(--border);
}
.group__head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-2);
}
.group__name {
    margin: 0;
    color: var(--text-muted);
    /* An Odoo account name is a business's own name: whichever script it is written in, it
       keeps its own direction inside a page of the other one. */
    unicode-bidi: isolate;
}
.group__all {
    border: 0;
    background: transparent;
    /* The house ink for brand tints. `scopeSwitcher.test.mjs` measures this control's own
       pair: `--brand-800` is 11.62:1 and 10.72:1 on the dark `--surface` and `--brand-50`,
       and 11.42:1 and 10.22:1 in the light theme. The chips below read `--brand-ink`, which
       is the piece of work this comment used to defer: `--brand-600` was ink and fill both,
       and as ink it measured 3.88:1 on the dark card and 3.58:1 on `--brand-50`. */
    color: var(--brand-800);
    font: inherit;
    font-size: var(--type-0);
    font-weight: 500;
    padding: var(--space-1) var(--space-2);
    margin-inline-end: calc(-1 * var(--space-2));
    border-radius: var(--radius-sm);
    cursor: pointer;
    min-height: 28px;
    white-space: nowrap;
}
.group__all:hover,
.group__all:focus-visible {
    background: var(--brand-50);
}
.group__all--active {
    background: var(--brand-50);
}
.preset {
    border: 1px solid var(--border-strong);
    background: var(--surface);
    color: var(--text);
    border-radius: var(--corner-pill);
    padding: var(--space-2) var(--space-3);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
    min-height: 32px;
}
.preset--active {
    background: var(--brand-50);
    border-color: var(--brand-500);
    color: var(--brand-ink);
}
.sheet__note {
    margin: var(--space-1) 0 0;
    color: var(--text-muted);
}
.sheet__note--look {
    color: var(--warning-text);
}
.sheet__error {
    margin: 0;
    color: var(--danger-text);
}
</style>
