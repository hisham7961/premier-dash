<script setup>
/*
 * What one person may actually do — V3 §28.
 *
 * The users screen already lets an administrator pick a role and tick extra permissions. This
 * one answers a different question, and it is the question an owner actually asks: *does this
 * person see the margin?* The answer is not in the role. It is the sum of three things — the
 * role, a per-user decision about that one key, and `is_owner` — and §28 says so plainly:
 * *"Preview effective permissions. Identify conflicting or inherited grants. Test effective
 * permission behavior rather than only testing stored role values."*
 *
 * So every row carries its provenance rather than a tick:
 *
 *   From role (allowed) → nothing decided here; the role answers.
 *   Always allow        → a decision about this person, over the role.
 *   Always deny         → the same, the other way. Marked as differing from the role, because
 *                         "off" from a role and "off" from a decision are undone differently.
 *
 * Two things on the screen are not permissions and belong there anyway:
 *
 * - The companies. A permission is half of what somebody reaches; §4–§8 make the company grant
 *   the stronger half. An administrator reading the permission list alone reads half the answer.
 * - What this administrator may hand out. Granting a permission you do not hold yourself, or one
 *   that only an owner gives, is refused on save, so the option is disabled here rather than
 *   offered and then rejected, and a row that only an owner gives says so.
 *
 * What was given for named companies stands apart from the rows (`CompanyGrants`), because it is
 * given and ended on its own and not with the rest. Its rows name the companies all the same.
 *
 * The owner's matrix is read-only: their authority comes from the account, and §28 asks for
 * safeguards against "accidental owner lockout" rather than a control that pretends to exist.
 */
import { computed, ref, watch } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import CompanyGrants from '../../components/access/CompanyGrants.vue';
import WhoDecides from '../../components/access/WhoDecides.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import UiCard from '../../components/UiCard.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten } from '../../lib/bilingual.js';
import { companiesHeld } from '../../lib/companiesHeld.js';
import { formatList, formatNumber } from '../../lib/format.js';
import {
    DENY,
    GRANT,
    INHERIT,
    conflicts,
    stateOf,
    summarise,
    wouldHold as holds,
    wouldOpen,
} from '../../lib/permissionState.js';
import { linesOf } from '../../lib/refusals.js';

const { t, tn, locale } = useI18n();
const companiesOf = (of) => companiesHeld(of, tn, locale.value);
const auth = useAuthStore();
const ui = useUiStore();

/* Who there is to look at. Deactivated accounts are left out: a matrix for an account that
   cannot sign in answers nothing, and the users screen is where one is restored. */
const people = useResource(() => admin.users(), { immediate: true });
const chosen = ref('');

const roster = computed(() => (people.data.value?.data ?? []).filter((row) => !row.is_deactivated));

watch(roster, (rows) => {
    if (chosen.value !== '' || rows.length === 0) return;

    chosen.value = String((rows.find((row) => !row.is_owner) ?? rows[0]).id);
}, { immediate: true });

const peopleOptions = computed(() =>
    roster.value.map((row) => ({
        value: String(row.id),
        label: row.role ? `${row.name} — ${locale.value === 'ar' ? row.role.name_ar : row.role.name}` : row.name,
    })),
);

/* The preview itself. A read: no password, no audit entry — an administrator should be able to
   check what somebody sees without that costing anything. */
const sheet = useResource((signal) => admin.userPermissions(chosen.value, signal), { immediate: false });

watch(chosen, (id) => {
    pending.value = {};
    if (id !== '') sheet.load();
});

/* Changes not yet saved, keyed by permission. Kept apart from the server's answer so the screen
   can show both — what is true now, and what pressing save would make true. */
const pending = ref({});
const saving = ref(false);

const chosenState = (row) => pending.value[row.key] ?? stateOf(row);

const wouldHold = (row) => holds(row, chosenState(row));
const opens = (row) => wouldOpen(row, rows.value, chosenState);

const person = computed(() => sheet.data.value?.data?.user ?? null);
const rows = computed(() => sheet.data.value?.data?.permissions ?? []);
const reach = computed(() => sheet.data.value?.data?.reach ?? { companies: [], other_companies: 0, connections: [] });
/*
 * The tally counts what is ON THE SCREEN, not what is in the database.
 *
 * The server sends its own counts and they are right; they are also one edit out of date the
 * moment somebody changes a control. A summary that disagrees with the rows under it is worse
 * than no summary, so the rows win and the banner above says nothing is saved yet.
 */
const counts = computed(() => (sheet.data.value === null ? null : summarise(rows.value, chosenState)));
const grantable = computed(() => new Set(sheet.data.value?.meta?.grantable ?? []));
const note = computed(() =>
    locale.value === 'ar' ? sheet.data.value?.meta?.note_ar : sheet.data.value?.meta?.note,
);

const isOwner = computed(() => person.value?.is_owner === true);
const isOutside = computed(() => person.value?.from_outside === true);
const readOnly = computed(() => isOwner.value || isOutside.value || !auth.can('admin.manage_users'));

/* A row somebody has touched in this sitting, and all of them. */
const changed = (row) => chosenState(row) !== stateOf(row);
const changes = computed(() => rows.value.filter(changed));

/* The list below everybody's rows, which a change to one of them may have changed as well. */
const decides = ref(null);

function reload() {
    decides.value?.load();

    return sheet.load();
}

function choose(row, state) {
    if (state === stateOf(row)) {
        const next = { ...pending.value };
        delete next[row.key];
        pending.value = next;

        return;
    }

    pending.value = { ...pending.value, [row.key]: state };
}

function discard() {
    pending.value = {};
}

/* Groups in catalogue order, which is the order the product itself is arranged in. */
const ALL = 'all';
const HELD = 'held';
const DECIDED = 'decided';
const SENSITIVE = 'sensitive';

const filter = ref(ALL);
const filterOptions = computed(() => [
    { value: ALL, label: t('permissions.filter.all') },
    { value: HELD, label: t('permissions.filter.held') },
    { value: DECIDED, label: t('permissions.filter.decided') },
    { value: SENSITIVE, label: t('permissions.filter.sensitive') },
]);

const shown = computed(() => rows.value.filter((row) => {
    if (filter.value === HELD) return wouldHold(row) || companiesOf(row) !== '';
    if (filter.value === DECIDED) return chosenState(row) !== INHERIT;
    if (filter.value === SENSITIVE) return row.sensitive;

    return true;
}));

const grouped = computed(() => {
    const order = sheet.data.value?.meta?.groups ?? [];
    const byGroup = new Map(order.map((name) => [name, []]));

    shown.value.forEach((row) => {
        if (!byGroup.has(row.group)) byGroup.set(row.group, []);
        byGroup.get(row.group).push(row);
    });

    return [...byGroup.entries()]
        .filter(([, items]) => items.length > 0)
        .map(([group, items]) => ({ group, items }));
});

const heldOf = (items) => { const { held, total } = summarise(items, chosenState); return { held: n(held), total: n(total) }; };
const groupLabel = (group) => t(`permissions.group.${group}`, {}, group);

const optionsFor = (row) => [
    { value: INHERIT, label: t('permissions.state.inherit') },
    {
        value: GRANT,
        label: t('permissions.state.grant'),
        // The server says what this reader may hand out; anything else would be refused on save,
        // so the option is closed here instead of offered. What is given already may stay.
        disabled: !grantable.value.has(row.key) && stateOf(row) !== GRANT,
    },
    { value: DENY, label: t('permissions.state.deny') },
];

/** Not theirs to give, although they may hold it themselves. */
const isAnOwnersToGive = (row) => row.by_an_owner_only && !grantable.value.has(row.key);

const roleWord = (row) => (row.from_role ? t('permissions.role.grants') : t('permissions.role.silent'));

const nameOf = (row) => (locale.value === 'ar' ? row.label_ar : row.label);

/** How it stands with every edit applied: for every company, for some of them, held in vain, or not. */
function standingOf(row) {
    if (opens(row)) return { tone: 'positive', label: t('permissions.allowed') };
    if (companiesOf(row) !== '') return { tone: 'info', label: t('permissions.byCompany.some') };

    return wouldHold(row) ? { tone: 'warning', label: t('permissions.inert') } : { tone: 'neutral', label: t('permissions.notAllowed') };
}

/** What a word cannot say: the companies it was given for, or what it opens nothing without. */
function whyOf(row) {
    if (opens(row)) return null;
    if (companiesOf(row) !== '') return t('permissions.byCompany.only', { companies: companiesOf(row) });
    if (!wouldHold(row)) return null;

    const needed = rows.value.filter(({ key }) => row.refines.includes(key)).map(nameOf);

    return tn('permissions.inertWhy', needed.length, { names: formatList(needed, locale.value) });
}

const says = (row) => (locale.value === 'ar' ? row.description_ar : row.description) || row.description;

const n = (value) => formatNumber(Number(value ?? 0), { locale: locale.value });

async function save() {
    if (changes.value.length === 0) return;

    /* The API replaces the whole override list, so every row that is not inheriting is sent —
       not only the ones touched in this sitting. Sending the changes alone would quietly undo
       every earlier decision about this person. */
    const overrides = rows.value
        .map((row) => ({ key: row.key, state: chosenState(row) }))
        .filter((row) => row.state !== INHERIT)
        .map((row) => ({ key: row.key, granted: row.state === GRANT }));

    saving.value = true;
    try {
        await admin.updateUser(chosen.value, { permission_overrides: overrides });
        ui.toast(tn('permissions.saved', changes.value.length), 'success');
        pending.value = {};
        await reload();
    } catch (cause) {
        ui.toast(Object.values(linesOf(cause)).join(' '), 'danger');
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <PageBody>
        <PageHeader :title="t('permissions.title')" :subtitle="t('permissions.subtitle')">
            <template #actions>
                <UiButton v-if="changes.length > 0" variant="ghost" @click="discard">
                    {{ t('permissions.discard') }}
                </UiButton>
                <UiButton
                    v-if="!readOnly"
                    variant="primary"
                    :disabled="changes.length === 0"
                    :loading="saving"
                    @click="save"
                >
                    {{ changes.length === 0 ? t('permissions.saveIdle') : tn('permissions.save', changes.length) }}
                </UiButton>
            </template>
        </PageHeader>

        <UiCard padded>
            <UiField :label="t('permissions.person')" for-id="permission-person" :hint="t('permissions.personHint')">
                <UiSelect
                    id="permission-person"
                    :model-value="chosen"
                    :options="peopleOptions"
                    :disabled="people.state.value !== 'ready' || peopleOptions.length === 0"
                    @update:model-value="chosen = $event"
                />
            </UiField>
        </UiCard>

        <StateBlock
            v-if="people.state.value !== 'ready'"
            :state="people.state.value"
            :rows="3"
            @retry="people.load()"
        />
        <StateBlock
            v-else-if="sheet.state.value !== 'ready'"
            :state="sheet.state.value"
            :rows="8"
            @retry="sheet.load()"
        />

        <template v-else-if="person">
            <!-- What is true now, in four figures. The count of decisions made about this person
                 is the one an administrator is usually looking for: it is the part that will not
                 be explained by the role. -->
            <UiCard v-if="counts" padded>
                <ul class="tally">
                    <li>
                        <span class="tally__figure num">{{ n(counts.held) }}<span class="tally__of">/{{ n(counts.total) }}</span></span>
                        <span class="tally__label">{{ t('permissions.tally.held') }}</span>
                    </li>
                    <li>
                        <span class="tally__figure num">{{ n(counts.sensitive) }}</span>
                        <span class="tally__label">{{ t('permissions.tally.sensitive') }}</span>
                    </li>
                    <li>
                        <span class="tally__figure num">{{ n(counts.overridden) }}</span>
                        <span class="tally__label">{{ t('permissions.tally.overridden') }}</span>
                    </li>
                    <li>
                        <span class="tally__figure num">{{ n(counts.conflicts) }}</span>
                        <span class="tally__label">{{ t('permissions.tally.conflicts') }}</span>
                    </li>
                </ul>
            </UiCard>

            <AlertBanner
                v-if="isOwner"
                tone="info"
                :title="t('permissions.ownerTitle')"
                :body="t('permissions.ownerBody')"
            />

            <AlertBanner
                v-if="isOutside"
                tone="info"
                :title="t('permissions.outsideTitle')"
                :body="t('permissions.outsideBody')"
            />

            <AlertBanner
                v-if="changes.length > 0"
                tone="warning"
                :title="tn('permissions.pendingTitle', changes.length)"
                :body="t('permissions.pendingBody')"
            />

            <SegmentedTabs
                v-model="filter"
                :options="filterOptions"
                :aria-label="t('permissions.filterLabel')"
            />

            <!-- The other half of the answer. -->
            <UiCard padded>
                <h2 class="t-h4 reach__title">{{ t('permissions.reachTitle') }}</h2>
                <p v-if="companiesOf(reach) === ''" class="t-body reach__none">
                    {{ t('permissions.reachNone') }}
                </p>
                <ul v-else-if="reach.companies.length > 0" class="reach">
                    <li v-for="connection in reach.connections" :key="connection.id">
                        <p class="reach__connection"><bdi>{{ connection.name }}</bdi></p>
                        <ul class="reach__companies">
                            <li
                                v-for="company in reach.companies.filter((c) => c.connection_id === connection.id)"
                                :key="company.id"
                            ><bdi>{{ company.name }}</bdi></li>
                        </ul>
                    </li>
                </ul>
                <p v-if="reach.other_companies > 0" class="t-body reach__none">{{ tn('permissions.otherCompanies', reach.other_companies) }}</p>
                <p v-if="note" class="t-caption reach__note">{{ note }}</p>
            </UiCard>

            <CompanyGrants :person="chosen" :may="!readOnly" @changed="reload()" />

            <!-- Closed with their count while everything is asked for. What was changed here and not saved stays open. -->
            <details v-for="block in grouped" :key="`${filter}:${block.group}`" class="block" :open="filter !== ALL || block.items.some(changed)">
                <summary>
                    <h2 class="t-h4 block__title">{{ groupLabel(block.group) }}</h2>
                    <span class="block__held">{{ isolateFigures(t('permissions.heldOf', heldOf(block.items))) }}</span>
                </summary>

                <ul class="perms">
                    <li
                        v-for="row in block.items"
                        :key="row.key"
                        class="perm"
                        :class="{ 'perm--changed': changed(row) }"
                    >
                        <div class="perm__what">
                            <p class="perm__label" dir="auto">
                                {{ nameOf(row) }}
                                <StatusChip
                                    v-if="row.sensitive"
                                    tone="warning"
                                    :label="t('permissions.sensitive')"
                                />
                            </p>
                            <p v-if="says(row)" class="perm__why" dir="auto">{{ says(row) }}</p>
                            <p v-if="whyOf(row)" class="perm__why perm__why--strong">{{ isolateFigures(whyOf(row)) }}</p>
                            <p v-if="!readOnly && isAnOwnersToGive(row)" class="perm__why perm__why--strong">{{ t('permissions.byAnOwner') }}</p>
                        </div>

                        <p class="perm__role">
                            <span class="perm__roleLabel">{{ t('permissions.role.heading') }}</span>
                            <span>{{ roleWord(row) }}</span>
                        </p>

                        <div class="perm__set">
                            <label class="sr-only" :for="`perm-${row.key}`">{{ nameOf(row) }}</label>
                            <UiSelect
                                :id="`perm-${row.key}`"
                                :model-value="chosenState(row)"
                                :options="optionsFor(row)"
                                :disabled="readOnly"
                                @update:model-value="choose(row, $event)"
                            />
                        </div>

                        <div class="perm__now">
                            <StatusChip :tone="standingOf(row).tone" :label="standingOf(row).label" />
                            <span v-if="conflicts(row, chosenState(row))" class="perm__differs">
                                {{ t('permissions.differs') }}
                            </span>
                        </div>
                    </li>
                </ul>
            </details>

            <p v-if="grouped.length === 0" class="t-body closing">{{ t('permissions.filterEmpty') }}</p>

            <WhoDecides ref="decides" />

            <p class="t-caption closing">{{ t('permissions.closing') }}</p>
        </template>
    </PageBody>
</template>

<style scoped>
.tally {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 20px;
}
@media (min-width: 720px) {
    .tally { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
.tally li { display: flex; flex-direction: column; gap: 2px; }
.tally__figure { font-size: 26px; font-weight: 650; line-height: 1.1; color: var(--text); }
.tally__of { font-size: 15px; font-weight: 500; color: var(--text-subtle); }
.tally__label { font-size: 12.5px; color: var(--text-muted); }

.reach__title { margin: 0 0 8px; }
.reach__none { margin: 0; color: var(--text-muted); }
.reach { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.reach li { display: grid; gap: 1px; }
.reach__connection { margin: 0; font-size: 13px; font-weight: 600; color: var(--text); }
.reach__companies {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: 4px 6px;
}
.reach__companies li {
    font-size: 12.5px;
    color: var(--text-muted);
    background: var(--surface-sunken);
    border-radius: var(--radius-sm);
    padding: 2px 8px;
}
.reach__note { margin: 10px 0 0; color: var(--text-subtle); }

.block summary { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 14px; min-height: 44px; padding-block: 9px; border-block-end: 1px solid var(--border); cursor: pointer; }
.block summary::before { content: ''; flex: none; inline-size: 7px; block-size: 7px; border-inline-end: 1.5px solid var(--text-muted); border-block-end: 1.5px solid var(--text-muted); transform: rotate(45deg) translate(-2px, -2px); }
.block[open] summary { border-block-end-color: transparent; }
.block[open] summary::before { transform: translateY(1px) rotate(225deg); }
.block__title { margin: 0; }
.block__held { color: var(--text-muted); font-size: 13.5px; }

.perms {
    list-style: none;
    margin: 0;
    padding: 0;
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    background: var(--surface);
    overflow: hidden;
}
.perm {
    display: grid;
    gap: 6px 16px;
    padding: 10px 14px;
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas:
        'what what'
        'set now'
        'role role';
    align-items: center;
}
.perm__what { grid-area: what; }
.perm__role { grid-area: role; }
.perm__set { grid-area: set; }
.perm__now { grid-area: now; }
.perm + .perm { border-top: 1px solid var(--border); }
.perm--changed {
    background: var(--warning-tint);
    box-shadow: inset 3px 0 0 var(--warning);
}
html[dir='rtl'] .perm--changed { box-shadow: inset -3px 0 0 var(--warning); }

@media (min-width: 860px) {
    .perm {
        grid-template-columns: minmax(0, 1fr) 150px 220px 160px;
        grid-template-areas: 'what role set now';
    }
}

.perm__what { min-width: 0; }
.perm__label {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: var(--text);
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.perm__why { margin: 1px 0 0; font-size: 12.5px; color: var(--text-muted); }
.perm__why--strong { font-weight: 600; color: var(--text); }

/* The label stays at every width: without it the column is a word with nothing to attach it to. */
.perm__role { margin: 0; font-size: 12.5px; color: var(--text-muted); display: flex; gap: 6px; }
.perm__roleLabel { color: var(--text-subtle); }

.perm__now { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.perm__differs { font-size: 12px; color: var(--warning-text); }

.closing { margin: 4px 0 0; color: var(--text-subtle); }
</style>
