<script setup>
/*
 * Companies: which of them stand in Premier, under which account, and under what name.
 *
 * These records come from Odoo and are never written back. What can be changed here is a display
 * name, an accent colour, the order they appear in, and whether a company appears at all. The
 * line under the drawing says so, because whoever looks at a form reasonably assumes it saves to
 * the system of record.
 *
 * What leads is which Odoo account feeds which company: the account at the start, a stream in the company's own colour, and at its
 * end the name with what is known of it. A company that is taken out is held at a bar. Its form opens for the one that is being changed: these fields are set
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
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import Gripping from '../../components/layout/Gripping.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import Outlets from '../../components/access/Outlets.vue';
import Tile from '../../components/layout/Tile.vue';
import UiIcon from '../../components/UiIcon.vue';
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
import { formatDateTime, formatFacts } from '../../lib/format.js';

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

const isShown = (company) => company.is_selected !== false;
const hidden = computed(() => companies.value.filter((company) => !isShown(company)).length);

/** The latest reading of any of them, said once; a company whose own is older says its own. */
const lastRead = computed(() => companies.value.map(({ synced_at: at }) => at).filter(Boolean).sort().at(-1) ?? null);
const readAt = (moment) => (moment ? formatDateTime(moment, locale.value) : null);

/** What Odoo says of a company, on one line: its own name where it is called something else here. */
const about = (company) => formatFacts([
    company.name !== company.display_name ? company.name : null,
    company.legal_name !== company.name ? company.legal_name : null,
    company.vat,
    // One that was never read says so: the day over the page is of the others.
    !company.synced_at && lastRead.value ? t('admin.companies.neverRead') : null,
    company.synced_at && readAt(company.synced_at) !== readAt(lastRead.value) ? t('admin.companies.readOn', { on: readAt(company.synced_at) }) : null,
].filter(Boolean), locale.value);

/** What is not ordinary: two answers of two people, whether Odoo still uses it and whether it is wanted here. */
const standing = (company) => [
    company.is_active === false ? t('admin.odoo.companyInactive') : null,
    company.is_selected === false ? t('admin.odoo.companyHidden') : null,
].filter(Boolean);

/** Each company as the end of a stream from the account it was read from, in its own colour. */
const endsOf = (group) => group.companies.map((company) => ({
    key: company.id, company, name: company.display_name, own: companyChipStyle(company), icon: isShown(company) ? 'companies' : 'unseen', state: isShown(company) ? 'on' : 'off',
    says: formatFacts([
        company.currency_code, countryOf(company),
        company.warehouse_count > 0 ? tn('admin.companies.warehouses', company.warehouse_count) : null,
    ].filter(Boolean), locale.value),
}));
const countries = computed(() => { try { return new Intl.DisplayNames([locale.value], { type: 'region' }); } catch { return null; } });
const countryOf = ({ country_code: code }) => (code ? countries.value?.of(code) ?? code : null);
/** What money the companies here keep their books in, the one most of them use first. */
const moneys = computed(() => [...Map.groupBy(companies.value.filter((one) => one.currency_code), (one) => one.currency_code)]
    .map(([code, held]) => ({ code, held: held.length })).sort((a, b) => b.held - a.held));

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

        <PageComing v-else-if="!data" state="loading" :wide="8" :rows="[200, 100]" />
        <template v-else>
            <Gripping form="step" :wide="8" :rows="[300]" :fills="groups.length === 1">
                <!-- A drawing for each account, so that a company never appears above another's. -->
                <template #lead="{ grips }">
                    <div class="accounts">
                        <Tile v-for="(group, i) in groups" :key="group.key" :rank="i === 0 ? 'lead' : null" :title="group.name ?? t('admin.companies.accountUnknown')" :period="tn('admin.companies.inAccount', group.companies.length)" :wide="12" :grips="i === 0 ? grips : {}">
                            <Outlets :services="endsOf(group)" :row="groups.length === 1 && groups[0].companies.length < 4 ? 156 : 124" :label="group.name ?? t('admin.companies.accountUnknown')">
                                <template #house><UiIcon :name="group.id === null ? 'definitions' : 'odoo'" :size="38" /></template>
                                <template #end="{ service }">
                                    <span v-if="about(service.company)" class="company__about"><bdi>{{ about(service.company) }}</bdi></span>
                                    <span v-if="standing(service.company).length > 0" class="company__standing"><UiIcon name="unseen" :size="15" /> {{ standing(service.company).join(' ') }}</span>
                                </template>
                                <template #act="{ service }"><UiButton :aria-label="`${t('app.edit')}: ${service.company.display_name}`" @click="change(service.company)">{{ t('app.edit') }}</UiButton></template>
                            </Outlets>
                        </Tile>
                    </div>
                </template>
                <template #beside="{ grips }">
                    <Tile hue="teal" :title="t('admin.companies.lastRead')" :wide="12" :grips="grips">
                        <p class="last"><bdi>{{ lastRead ? readAt(lastRead) : t('admin.sync.never_synced') }}</bdi></p>
                        <!-- What money their books are in, which decides what may be added to what. -->
                        <div class="books">
                            <h3 class="books__name">{{ t('admin.companies.currencies') }}</h3>
                            <ul class="moneys"><li v-for="money in moneys" :key="money.code"><b>{{ money.code }}</b><span>{{ tn('admin.companies.inAccount', money.held) }}</span></li></ul>
                        </div>
                    </Tile>
                </template>
            </Gripping>
            <NoteLine :notes="[hidden > 0 ? tn('admin.companies.outOf', hidden) : null, t('admin.companies.readOnlyNote')].filter(Boolean)" />
        </template>

        <ActDialog
            :open="changing !== null"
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
.accounts { display: grid; gap: var(--space-2); }
.is-gripping .accounts :deep(> .tile:first-child .outlets) { margin-block-start: var(--space-5); }
.company__about, .company__standing { font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.company__about { color: var(--text-3); }
.company__standing { color: var(--warning-text); }
.last { margin: 0 0 var(--space-5); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.books { display: grid; gap: var(--space-2); margin-block-start: auto; }
.books__name { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.moneys { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; padding: 0; list-style: none; }
.moneys li { display: grid; }
.moneys b { font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.moneys span { color: var(--text-2); font-size: var(--type-1); }
.form { display: grid; gap: var(--space-4); }
@media (min-width: 640px) { .form { grid-template-columns: repeat(2, minmax(0, 1fr)); } .form__name, .form__shown { grid-column: 1 / -1; } }
.form__shown p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
