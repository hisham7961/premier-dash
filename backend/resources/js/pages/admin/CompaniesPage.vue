<script setup>
/*
 * Companies: which of them stand in Premier, under which account, and under what name.
 *
 * These records come from Odoo and are never written back. What can be changed here is a display
 * name, an accent colour, the order they appear in, and whether a company appears at all. The
 * line under the count says so, because whoever looks at a form reasonably assumes it saves to
 * the system of record.
 *
 * A company is a row, and its form opens for the one that is being changed: these fields are set
 * once and read for years. Taking one out says what follows beside the button that does it.
 *
 * They are grouped by the Odoo account they were read from, and that grouping is not a
 * nicety. A company is only identifiable alongside its account: two Odoo databases can hold
 * companies with the same name and the same internal id — the test suite seeds exactly that
 * collision, because it is the normal case rather than the odd one — so a flat list drawn
 * from several accounts is a list in which no row can be placed. That was the owner's
 * complaint about this screen in as many words: the accounts are separate, and the companies
 * under them have to look it.
 *
 * The grouping is computed here from the `connection` block the companies endpoint already
 * returns. No endpoint was added, and nothing is combined across accounts.
 */
import { computed, onMounted, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import Register from '../../components/layout/Register.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import { companyChipStyle } from '../../composables/companyChips.js';
import { admin } from '../../api/endpoints.js';
import { useAct } from '../../composables/useAct.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatFacts } from '../../lib/format.js';

const ui = useUiStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => admin.companies());
const companies = computed(() => data.value?.data ?? []);

/*
 * The companies of each account, in the order the server sent them.
 *
 * Keyed on the account's id and never on its name: the name is the owner's own label, two
 * accounts can carry the same one until one is renamed, and collapsing two accounts under one
 * heading is precisely the confusion this grouping exists to remove. A company whose account
 * the server did not name gets its own group rather than being filed under whichever account
 * came first — a missing account is not evidence of belonging to any particular one.
 */
const groups = computed(() => {
    const byKey = new Map();
    const ordered = [];

    for (const company of companies.value) {
        const id = typeof company.connection?.id === 'number' ? company.connection.id : null;
        const key = id === null ? 'unassigned' : `connection:${id}`;

        let group = byKey.get(key);

        if (group === undefined) {
            group = { key, id, name: company.connection?.name ?? null, companies: [] };
            byKey.set(key, group);
            ordered.push(group);
        }

        group.companies.push(company);
    }

    return ordered;
});

/* Only worth drawing a heading when there is more than one account to tell apart. */
const several = computed(() => groups.value.length > 1);
const isShown = (company) => company.is_selected !== false;
const hidden = computed(() => companies.value.filter((company) => !isShown(company)).length);

/** The latest reading of any of them, said once; a company whose own is older says its own. */
const lastRead = computed(() => companies.value.map(({ synced_at: at }) => at).filter(Boolean).sort().at(-1) ?? null);
const day = (moment) => (moment ? formatDate(moment, locale.value) : null);

/** What Odoo says of a company, on one line: its own name where it is called something else here. */
const about = (company) => formatFacts([
    company.name !== company.display_name ? company.name : null,
    company.legal_name !== company.name ? company.legal_name : null,
    company.vat,
    company.synced_at && day(company.synced_at) !== day(lastRead.value) ? t('admin.companies.readOn', { on: day(company.synced_at) }) : null,
].filter(Boolean), locale.value);

/** What is not ordinary: two answers of two people, whether Odoo still uses it and whether it is wanted here. */
const standing = (company) => [
    company.is_active === false ? t('admin.odoo.companyInactive') : null,
    company.is_selected === false ? t('admin.odoo.companyHidden') : null,
].filter(Boolean);

/* ── Changing one ───────────────────────────────────────────────────────────────────────── */

const changing = ref(null);
const draft = ref({});
const { busy, refusals, run, forget } = useAct();
/** It takes the company away from everybody, and not only from this page. */
const takesOut = computed(() => changing.value !== null && isShown(changing.value) && !draft.value.is_selected);

function change(company) {
    forget();
    draft.value = {
        display_name_override: company.display_name_override ?? '',
        accent_color: company.accent_color ?? '#4f46e5',
        sequence: company.sequence ?? 0,
        is_selected: isShown(company),
    };
    changing.value = company;
}

async function save() {
    const company = changing.value;
    const saved = await run(() => admin.updateCompany(company.id, {
        display_name_override: draft.value.display_name_override || null,
        accent_color: draft.value.accent_color || null,
        sequence: Number(draft.value.sequence) || 0,
        is_selected: draft.value.is_selected,
    }));
    // The last company cannot be taken out: the switch goes back to what the server holds, and why stands beside it.
    if (!saved) {
        draft.value.is_selected = isShown(company);

        return;
    }

    changing.value = null;
    ui.toast(t('app.saved'), 'success');
    // The companies at the top of every page are the session's own list of them.
    await Promise.all([load(), auth.refresh().catch(() => null)]);
}

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('admin.companies.title')" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />

        <Register
            v-else
            :label="t('admin.companies.title')"
            :noun="t('admin.companies.title')"
            :held="data ? companies.length : null"
            :notes="[
                hidden > 0 ? tn('admin.companies.outOf', hidden) : null,
                lastRead ? t('admin.companies.readOn', { on: day(lastRead) }) : null,
                t('admin.companies.readOnlyNote'),
            ]"
        >
            <StateBlock v-if="!data" state="loading" :rows="3" />
            <div v-else class="accounts">
                <!-- A heading and not a column on each row, so that a company never appears above its account. -->
                <section v-for="group in groups" :key="group.key" class="account">
                    <header v-if="several" class="account__head">
                        <h2><bdi>{{ group.name ?? t('admin.companies.accountUnknown') }}</bdi></h2>
                        <p>{{ tn('admin.companies.inAccount', group.companies.length) }}</p>
                    </header>
                    <ul>
                        <li v-for="company in group.companies" :key="company.id" class="company" :class="{ 'company--out': !isShown(company) }" :style="companyChipStyle(company)">
                            <div class="company__is">
                                <p class="company__name"><bdi>{{ company.display_name }}</bdi></p>
                                <p v-if="about(company)" class="company__about"><bdi>{{ about(company) }}</bdi></p>
                                <p v-if="standing(company).length > 0" class="company__standing">{{ standing(company).join(' ') }}</p>
                            </div>
                            <div class="company__foot">
                                <span class="company__money">{{ company.currency_code }}</span>
                                <UiButton size="sm" :aria-label="`${t('app.edit')}: ${company.display_name}`" @click="change(company)">{{ t('app.edit') }}</UiButton>
                            </div>
                        </li>
                    </ul>
                </section>
            </div>
        </Register>

        <ActDialog
            :open="changing !== null"
            holds
            :danger="takesOut"
            :title="`${t('app.edit')}: ${changing?.display_name ?? ''}`"
            :body="takesOut ? t('admin.companies.takeOutConfirm', { name: changing.display_name }) : t('admin.companies.changeBody')"
            :action="t(takesOut ? 'admin.companies.takeOut' : 'app.save')"
            :busy="busy"
            :refusals="refusals"
            @close="changing = null"
            @done="save"
        >
            <div class="form">
                <UiField class="form__name" :label="t('admin.companies.displayName')" :hint="t('admin.companies.nameHint', { name: changing?.name ?? '' })">
                    <UiInput v-model="draft.display_name_override" :placeholder="changing?.name" />
                </UiField>
                <UiField :label="t('admin.companies.accent')">
                    <UiInput v-model="draft.accent_color" type="color" />
                </UiField>
                <UiField :label="t('admin.companies.sequence')">
                    <UiInput v-model="draft.sequence" inputmode="numeric" numeric />
                </UiField>
                <div class="form__shown">
                    <UiSwitch v-model="draft.is_selected" :label="t('admin.companies.shown')" />
                    <p>{{ t('admin.companies.shownHint') }}</p>
                </div>
            </div>
        </ActDialog>
    </PageBody>
</template>

<style scoped>
.accounts { display: grid; gap: var(--space-6); padding: var(--space-4) var(--space-5) var(--space-5); background: var(--tile); border-radius: var(--corner-tile); --control-ground: var(--up); }
.account__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); margin-block-end: var(--space-2); }
.account__head h2 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.account__head p { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.account ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
/* Each company is a piece in the colour it goes by everywhere. The colour is chosen by hand, so no word stands on it bare. */

.company { --own: var(--company-ink-light); position: relative; display: grid; align-content: space-between; gap: var(--space-5); min-block-size: 210px; padding: var(--space-5); overflow: hidden; border-radius: var(--corner-tile); background: color-mix(in srgb, var(--own) 22%, var(--fill-b)); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--own) 34%, transparent); }
.company::before { content: ''; position: absolute; inset-block: 0; inset-inline-start: 0; inline-size: 8px; background: var(--own); }
:root[data-theme='dark'] .company { --own: var(--company-ink-dark); }
.company p { margin: 0; overflow-wrap: anywhere; }
.company__is { display: grid; gap: var(--space-1); }
.company__name { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.company__about, .company__standing { font-size: var(--type-1); color: var(--text-2); line-height: var(--leading-body); }
.company__standing { color: var(--warning-text); }
.company__foot { display: flex; align-items: end; justify-content: space-between; gap: var(--space-3); }
.company__money { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.company--out { background: var(--hatch); }
.form { display: grid; gap: var(--space-4); }
@media (min-width: 640px) { .form { grid-template-columns: repeat(2, minmax(0, 1fr)); } .form__name, .form__shown { grid-column: 1 / -1; } }
.form__shown p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
