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
 * What leads is how much of the platform this person has, beside the companies it counts for: a permission is half of
 * what somebody reaches, and the company grant the stronger half. What is sensitive among them stands by name beside it. Under it
 * stand the permissions by the parts of the platform: those the person has something in with their beads, and the ones that are shut to
 * them as names alone. One permission of a hundred and fifty is found by typing its name.
 *
 *   From the role → nothing decided here; the role answers.
 *   Always allow  → a decision about this person, over the role.
 *   Always deny   → the same, the other way. A row that differs from its role says what the role would say, because
 *                   "off" from a role and "off" from a decision are undone differently.
 *
 * Granting a permission you do not hold yourself, or one that only an owner gives, is refused on save, so the option is
 * closed here rather than offered and then rejected, and a row that only an owner gives says so.
 *
 * What was changed and not saved stands at the foot of the window until it is saved or thrown away: how much of it there
 * is, what it comes to, and that saving signs the person out.
 *
 * What was given for named companies stands apart from the rows (`CompanyGrants`), because it is
 * given and ended on its own and not with the rest. Its rows name the companies all the same.
 *
 * The owner's matrix is read-only: their authority comes from the account, and §28 asks for
 * safeguards against "accidental owner lockout" rather than a control that pretends to exist.
 */
import { computed, ref, watch } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import Gripping from '../../components/layout/Gripping.vue';
import PermissionDots from '../../components/access/PermissionDots.vue';
import CompanyGrants from '../../components/access/CompanyGrants.vue';
import WhoDecides from '../../components/access/WhoDecides.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FactList from '../../components/legal/FactList.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import NoteMark from '../../components/ui/NoteMark.vue';
import SearchField from '../../components/legal/SearchField.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import { admin } from '../../api/endpoints.js';
import { useInAddress } from '../../composables/useInAddress.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { amongOthers, asWritten } from '../../lib/bilingual.js';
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
/** Whose permissions these are stands in the address, so that a link leads to the very person. */
const asked = useInAddress('person');
const fallback = ref('');
const roster = computed(() => (people.data.value?.data ?? []).filter((row) => !row.is_deactivated));

/** Whoever is named in the address, and otherwise the first who is no owner: an owner holds everything. */
const chosen = computed(() => (roster.value.some(({ id }) => String(id) === asked.value) ? asked.value : fallback.value));

watch(roster, (rows) => {
    if (rows.length > 0) fallback.value = String((rows.find((row) => !row.is_owner) ?? rows[0]).id);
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

/** What a bead can say, in the words the rows use. */
const KEYS = [{ stands: 'open', word: 'permissions.allowed' }, { stands: 'some', word: 'permissions.byCompany.some' }, { stands: 'vain', word: 'permissions.inert' }, { stands: 'closed', word: 'permissions.notAllowed' }];

const filter = ref(ALL);
const words = ref('');
const filterOptions = computed(() => [
    { value: ALL, label: t('permissions.filter.all') },
    { value: HELD, label: t('permissions.filter.held') },
    { value: DECIDED, label: t('permissions.filter.decided') },
    { value: SENSITIVE, label: t('permissions.filter.sensitive') },
]);

const named = (row) => words.value.trim() === '' || [row.label, row.label_ar].some((said) => said?.toLowerCase().includes(words.value.trim().toLowerCase()));
const shown = computed(() => rows.value.filter(named).filter((row) => {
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
        // Shut to them: nothing in it is held, was decided or was changed here. Those stand after the others.
        .map(([group, items]) => ({ group, items, shut: filter.value === ALL && !items.some((row) => wouldHold(row) || companiesOf(row) !== '' || chosenState(row) !== INHERIT || changed(row)) }));
});
const sets = computed(() => [{ key: 'theirs', of: grouped.value.filter(({ shut }) => !shut) }, { key: 'shut', of: grouped.value.filter(({ shut }) => shut) }].filter(({ of }) => of.length > 0));
/** The sensitive ones they hold, by name: that is what most people come here to ask. */
const grave = computed(() => rows.value.filter((row) => row.sensitive && wouldHold(row)).map(nameOf));

const heldOf = (items) => { const { held, total } = summarise(items, chosenState); return { held: n(held), total: n(total) }; };
const decidedIn = (items) => items.filter((row) => chosenState(row) !== INHERIT).length;
/** What the unsaved changes come to, permission by permission. */
const pendingSaid = computed(() => changes.value.map((row) => t('permissions.pendingOne', { name: nameOf(row), state: t(`permissions.state.${chosenState(row)}`) })));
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
    if (opens(row)) return { key: 'open', label: t('permissions.allowed') };
    if (companiesOf(row) !== '') return { key: 'some', label: t('permissions.byCompany.some') };

    return wouldHold(row) ? { key: 'vain', label: t('permissions.inert') } : { key: 'closed', label: t('permissions.notAllowed') };
}

const beads = (items) => items.map((row) => ({ key: row.key, stands: standingOf(row).key, sensitive: row.sensitive, changed: changed(row) }));

/** Where they get to with it: the companies by their account, those that are not the reader's as a number. */
const reached = computed(() => [
    ...reach.value.connections.map((one) => ({
        key: one.id,
        label: asWritten(one.name),
        value: formatList(reach.value.companies.filter((company) => company.connection_id === one.id).map(({ name }) => amongOthers(name)), locale.value),
        sentence: true,
    })).filter(({ value }) => value !== ''),
    ...(reach.value.other_companies > 0 ? [{ key: 'others', label: t('permissions.reachOthers'), value: tn('permissions.otherCompanies', reach.value.other_companies), sentence: true }] : []),
]);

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
        <PageHeader :title="t('permissions.title')" :purpose="t('permissions.subtitle')" />

        <PageComing v-if="['idle', 'loading'].includes(people.state.value)" state="loading" :rows="[210, 176]" :reach="150" />
        <StateBlock v-else-if="people.state.value !== 'ready'" :state="people.state.value" page @retry="people.load()" />
        <template v-else>
            <Gripping form="step" :rows="[210, 176]" :reach="150">
                <template #lead="{ grips }">
                <Tile rank="lead" :title="t('permissions.person')" :grips="grips">
                    <label class="sr-only" for="permission-person">{{ t('permissions.person') }}</label>
                    <UiSelect
                        id="permission-person"
                        class="who"
                        :model-value="chosen"
                        :options="peopleOptions"
                        :disabled="peopleOptions.length === 0"
                        @update:model-value="asked = $event"
                    />
                    <template v-if="counts && sheet.state.value === 'ready'">
                        <p class="held big"><bdi>{{ n(counts.held) }}</bdi><span class="held__of">{{ isolateFigures(t('permissions.ofAll', { total: n(counts.total) })) }}</span></p>
                        <p class="quiet">{{ t('permissions.heldSays') }}</p>
                        <PermissionDots class="held__beads" :items="beads(rows)" :size="16" />
                    </template>
                    <template #foot>
                        <NoteMark :title="t('permissions.how')">
                            <p>{{ t('permissions.personHint') }}</p>
                            <p>{{ t('permissions.closing') }}</p>
                        </NoteMark>
                    </template>
                </Tile>
                </template>

                <!-- The other half of the answer. -->
                <template v-if="person" #beside="{ grips }">
                <Tile hue="petrol" :title="t('permissions.reachTitle')" :grips="grips">
                    <div class="reach">
                        <p v-if="companiesOf(reach) === ''" class="quiet">{{ t('permissions.reachNone') }}</p>
                        <FactList v-else :facts="reached" />
                        <NoteLine v-if="note" :notes="[note]" />
                    </div>
                </Tile>
                </template>

                <template v-if="counts && sheet.state.value === 'ready'" #default>
                    <Tile hue="coral" :title="t('permissions.tally.sensitive')">
                        <p class="count">{{ n(counts.sensitive) }}</p>
                        <ul v-if="grave.length > 0" class="grave"><li v-for="name in grave.slice(0, 3)" :key="name">{{ name }}</li></ul>
                        <UiButton v-if="grave.length > 3" class="more" size="sm" @click="filter = HELD">{{ t('legal.compliance.showAll', { n: n(grave.length) }) }}</UiButton>
                    </Tile>
                    <Tile :title="t('permissions.tally.overridden')">
                        <p class="count">{{ n(counts.overridden) }}</p>
                        <p class="quiet">{{ t('permissions.tally.conflicts') }}: <b class="num">{{ n(counts.conflicts) }}</b></p>
                    </Tile>
                </template>
            </Gripping>

            <StateBlock v-if="sheet.state.value !== 'ready'" :state="sheet.state.value" :rows="8" @retry="sheet.load()" />
            <template v-else-if="person">
                <section v-if="isOwner || isOutside" class="stays">
                    <h2>{{ t(isOwner ? 'permissions.ownerTitle' : 'permissions.outsideTitle') }}</h2>
                    <p>{{ t(isOwner ? 'permissions.ownerBody' : 'permissions.outsideBody') }}</p>
                </section>

                <Sheet :title="t('admin.roles.permissions')">
                    <template #acts><SegmentedTabs v-model="filter" :options="filterOptions" :aria-label="t('permissions.filterLabel')" /></template>

                    <SheetPart>
                    <div class="find"><FilterBar><SearchField id="permission-search" :model-value="words" :label="t('app.search')" @update:model-value="words = $event ?? ''" /></FilterBar></div>
                    <p class="key" aria-hidden="true">
                        <span v-for="one in KEYS" :key="one.stands"><PermissionDots :items="[{ key: one.stands, stands: one.stands }]" />{{ t(one.word) }}</span>
                        <span><PermissionDots :items="[{ key: 's', stands: 'open', sensitive: true }]" />{{ t('permissions.filter.sensitive') }}</span>
                    </p>
                    <div v-for="set in sets" :key="set.key" class="parts" :class="`parts--${set.key}`">
                    <!-- Closed with their count while everything is asked for. What was changed here and not saved stays open. -->
                    <details v-for="block in set.of" :key="`${filter}:${words !== ''}:${block.group}`" class="matter" :class="{ 'matter--shut': block.shut }" :open="filter !== ALL || words !== '' || block.items.some(changed)">
                        <summary>
                            <h3 class="matter__title">{{ groupLabel(block.group) }}</h3>
                            <PermissionDots v-if="!block.shut" class="matter__dots" :items="beads(block.items)" />
                            <span v-if="decidedIn(block.items) > 0" class="matter__decided">{{ tn('permissions.decidedHere', decidedIn(block.items)) }}</span>
                            <span class="matter__held">{{ isolateFigures(t('permissions.heldOf', heldOf(block.items))) }}</span>
                        </summary>

                        <ul class="perms">
                            <li v-for="row in block.items" :key="row.key" class="perm" :class="{ 'perm--changed': changed(row) }">
                                <div class="perm__what">
                                    <p class="perm__label" dir="auto">{{ nameOf(row) }}</p>
                                    <p v-if="says(row)" class="perm__why" dir="auto">{{ says(row) }}</p>
                                    <p v-if="row.sensitive" class="perm__why">{{ t('permissions.sensitive') }}</p>
                                    <p v-if="whyOf(row)" class="perm__why perm__why--strong">{{ isolateFigures(whyOf(row)) }}</p>
                                    <p v-if="conflicts(row, chosenState(row))" class="perm__why perm__why--strong">{{ t('permissions.differs') }}: {{ roleWord(row) }}</p>
                                    <!-- A decision that agrees with the role says so: without the decision it would stand the same. -->
                                    <p v-else-if="chosenState(row) !== INHERIT" class="perm__why">{{ t('permissions.role.heading') }}: {{ roleWord(row) }}</p>
                                    <p v-if="!readOnly && isAnOwnersToGive(row)" class="perm__why perm__why--strong">{{ t('permissions.byAnOwner') }}</p>
                                </div>

                                <p class="perm__now" :class="`perm__now--${standingOf(row).key}`">{{ standingOf(row).label }}</p>

                                <div v-if="!isOwner && !isOutside" class="perm__set">
                                    <label class="sr-only" :for="`perm-${row.key}`">{{ nameOf(row) }}</label>
                                    <UiSelect
                                        :id="`perm-${row.key}`"
                                        :model-value="chosenState(row)"
                                        :options="optionsFor(row)"
                                        :disabled="readOnly"
                                        @update:model-value="choose(row, $event)"
                                    />
                                </div>
                            </li>
                        </ul>
                    </details>
                    </div>

                    <p v-if="grouped.length === 0" class="quiet">{{ t('permissions.filterEmpty') }}</p>
                    </SheetPart>
                </Sheet>

                <CompanyGrants :person="chosen" :may="!readOnly" @changed="reload()" />
                <WhoDecides ref="decides" />

                <!-- What is not saved yet, wherever on the page it was changed. -->
                <aside v-if="changes.length > 0" class="unsaved ink" role="status">
                    <div class="unsaved__what">
                        <p class="unsaved__many">{{ tn('permissions.pendingTitle', changes.length) }}</p>
                        <p v-for="line in pendingSaid.slice(0, 3)" :key="line">{{ line }}</p>
                        <p v-if="pendingSaid.length > 3">{{ tn('permissions.pendingMore', pendingSaid.length - 3) }}</p>
                        <p class="unsaved__follows">{{ t('permissions.pendingBody') }}</p>
                    </div>
                    <div class="unsaved__acts">
                        <UiButton variant="ghost" @click="discard">{{ t('permissions.discard') }}</UiButton>
                        <UiButton variant="signal" :loading="saving" @click="save">{{ tn('permissions.save', changes.length) }}</UiButton>
                    </div>
                </aside>
            </template>
        </template>
    </PageBody>
</template>

<style scoped>
.who { max-width: 24rem; }
.held { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-3); margin: var(--space-4) 0 0; font-size: var(--figure-great); font-weight: var(--weight-lead); }
.held__of { font-size: var(--type-4); font-weight: var(--weight-text); color: var(--text-3); }
.held__beads { margin-block-start: var(--space-5); }
.reach { display: grid; gap: var(--space-3); }
.count { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.grave { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); font-weight: var(--weight-name); }
.more { align-self: start; margin-block-start: var(--space-2); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0 0 var(--space-3); color: var(--text-2); font-size: var(--type-1); }
.key > span { display: inline-flex; align-items: center; gap: var(--space-2); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.stays { max-width: 60rem; }
.stays h2 { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; }
.stays p { margin: 0; line-height: var(--leading-body); color: var(--text-2); }

/* Two beside each other, and the one that is open has the whole width. */
.parts { display: grid; grid-auto-flow: dense; align-items: start; gap: var(--space-2); }
.parts + .parts { margin-block-start: var(--space-2); }
@media (min-width: 1100px) { .parts { grid-template-columns: repeat(2, minmax(0, 1fr)); } .parts--shut { grid-template-columns: repeat(3, minmax(0, 1fr)); } .parts > [open] { grid-column: 1 / -1; } }
/* What is shut to them has no beads to show: a name, and how many permissions lie behind it. */
.matter.matter--shut:not([open]) { background: none; box-shadow: inset 0 0 0 1px var(--line); }
.matter.matter--shut summary { grid-template-columns: auto minmax(0, 1fr) auto; min-height: 44px; }
.matter--shut .matter__title { color: var(--text-2); font-weight: var(--weight-word); }
.matter--shut .matter__held { grid-column: 3; }
.find { margin-block-end: var(--space-3); }
.matter { padding-inline: var(--space-4); border-radius: var(--corner-inner); background: color-mix(in srgb, var(--text) 5%, transparent); }
.matter summary { display: grid; grid-template-columns: auto minmax(7rem, 1fr) minmax(0, 2fr) auto; align-items: center; gap: var(--space-1) var(--space-3); min-height: 60px; padding-block: var(--space-2); cursor: pointer; }
.matter__title { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.matter__decided { grid-column: 2 / span 2; grid-row: 2; font-size: var(--type-0); color: var(--text-2); }
.matter__held { grid-column: 4; grid-row: 1; font-size: var(--type-1); color: var(--text-2); text-align: end; }
@media (max-width: 640px) { .matter summary { grid-template-columns: auto minmax(0, 1fr) auto; } .matter__dots { grid-column: 2 / -1; } .matter__held { grid-column: 3; } .matter__decided { grid-row: auto; } }

.perms { display: grid; gap: var(--space-1); margin: 0; padding: 0 0 var(--space-5); list-style: none; }
.perm { display: grid; gap: var(--space-2) var(--space-4); grid-template-columns: minmax(0, 1fr) auto; align-items: start; padding-block: var(--space-3); }
.perm__what { grid-column: 1 / -1; min-width: 0; }
.perm__set { grid-area: 2 / 1; }
.perm__now { grid-area: 2 / 2; }
@media (min-width: 860px) {
    .perm { grid-template-columns: minmax(0, 1fr) 10rem 220px; }
    .perm__what { grid-column: 1; }
    .perm__now { grid-area: 1 / 2; }
    .perm__set { grid-area: 1 / 3; }
}
.perm--changed { margin-inline: calc(-1 * var(--space-3)); padding-inline: var(--space-3); background: var(--up); border-radius: var(--corner-inner); }
.perm__label { margin: 0; overflow-wrap: anywhere; }
.perm__why { margin: var(--space-1) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.perm__why--strong { color: var(--text-2); }
.perm__now { margin: 0; padding-block: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
.perm__now--open { color: var(--good); font-weight: var(--weight-word); }
.perm__now--vain, .perm__now--some { color: var(--warning-text); }

.unsaved { position: sticky; inset-block-end: var(--space-3); z-index: 2; display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-3) var(--space-5); padding: var(--space-4) var(--space-5); color: var(--text); border-radius: var(--corner-tile); box-shadow: var(--e3); }
.unsaved__what { flex: 1 1 24rem; }
.unsaved p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.unsaved .unsaved__many { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.unsaved .unsaved__follows { margin-block-start: var(--space-1); color: var(--text-3); }
.unsaved__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
