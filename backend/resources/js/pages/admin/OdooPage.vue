<script setup>
/*
 * The Integration Center: every Odoo account that has been connected.
 *
 * Four things this screen is careful about:
 *
 *  1. The API key is write-only. It is posted once, encrypted server-side, and only its last
 *     four characters ever come back. There is no "show key" and there never will be.
 *  2. Installing or removing a key asks for the administrator's own password, so a stolen
 *     session is not enough to hand the platform a new credential.
 *  3. Switching to the live connection requires acknowledging that demo figures are replaced
 *     by real ones — the two must never silently mix.
 *  4. Everything this platform does with Odoo is a read. The page says so, and the capability
 *     probe shows which models were actually readable when it was last checked.
 *
 * And a fifth, because of what this screen used to get wrong. It was built around a single
 * hardcoded connection id — the one the installer creates — on the assumption that there is
 * one Odoo account per deployment. That was never true of the server: `odoo_connections` has
 * always been a list, each account has its own credentials, health, circuit breaker and
 * queue lane, and `companies` hangs off the account that was read to discover them. What the
 * assumption did was make a second account invisible: it could be created through the API and
 * then never seen, tested, re-keyed or disabled from the screen again.
 *
 * So the screen is a list of accounts with one of them being administered, and EVERY call
 * carries that account's id — settings, name, enabling, key, provider, test, capabilities,
 * inventory, removal. No figure on this screen is combined across accounts: two Odoo
 * databases are two sets of books, and combining them is an accounting decision rather than a
 * layout one. Which account is being administered is also kept in the address bar, so the
 * key-expiry reminder can link to the account whose key is expiring rather than to whichever
 * one happens to sort first.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import UiCard from '../../components/UiCard.vue';
import AuthorizedHosts from '../../components/odoo/AuthorizedHosts.vue';
import UiButton from '../../components/UiButton.vue';
import UiModal from '../../components/UiModal.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import StatusChip from '../../components/StatusChip.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import StateBlock from '../../components/StateBlock.vue';
import ConnectionList from '../../components/odoo/ConnectionList.vue';
import ConnectionCompanies from '../../components/odoo/ConnectionCompanies.vue';
import AddConnectionDialog from '../../components/odoo/AddConnectionDialog.vue';
import RemoveConnectionDialog from '../../components/odoo/RemoveConnectionDialog.vue';
import AccountHealth from '../../components/odoo/AccountHealth.vue';
import SetupGuide from '../../components/odoo/SetupGuide.vue';
import ProtocolCard from '../../components/odoo/ProtocolCard.vue';
import ReleaseDifferences from '../../components/odoo/ReleaseDifferences.vue';
import { HEALTH_TONES, keyTone, keysNeedingAttention, parseConnectionId, resolveSelection } from '../../components/odoo/connections.js';
import { admin } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateTime, formatList } from '../../lib/format.js';
import { ApiError } from '../../api/client.js';
import { isolateFigures } from '../../components/figureText.js';

const ui = useUiStore();
const route = useRoute();
const router = useRouter();
const { t, tn, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => admin.odooConnections());
const capabilities = useResource(() => admin.capabilities(selectedId.value));

const accounts = computed(() => data.value?.data ?? []);

/*
 * Which account the rest of the screen is about, held as an id rather than as the account
 * object: every save reloads the list, and a stored object would leave the screen editing a
 * stale copy of the account it had in hand when the page last rendered.
 */
const selectedId = ref(null);

const connection = computed(() => accounts.value.find((account) => account.id === selectedId.value) ?? null);
const key = computed(() => connection.value?.api_key ?? null);
const health = computed(() => connection.value?.health ?? null);

/*
 * The capability ladder, and — the part that matters — WHICH account it belongs to.
 *
 * The defect this exists to make impossible: `ladder` was a page-level ref set by a test and
 * never cleared when the account selection changed, so testing a healthy account and then
 * switching to a failing one drew the healthy account's eight green rungs, its field count, its
 * company count and its record count under the failing account's name. The owner's screenshot
 * shows exactly that — a degraded account whose every dataset was failing on a 303, presented as
 * having verified everything, with the other database's figures.
 *
 * That is both halves of what §P2 forbids at once: a connection presented as healthy without its
 * capabilities having been verified, and one account's figures shown under another's name.
 *
 * So the ladder carries the id it came from and is rendered only when that id is the selected
 * one. A future code path that sets `ladder` and forgets `ladderFor` renders nothing, which is
 * the right way round: an empty panel asks to be tested, a wrong one is believed.
 */
const ladder = ref(null);
const ladderVerified = ref(null);
const ladderFor = ref(null);

/** The ladder, only if it is this account's. */
const shownLadder = computed(() => (ladderFor.value === selectedId.value ? ladder.value : null));
const shownLadderVerified = computed(() => (ladderFor.value === selectedId.value ? ladderVerified.value : null));

/** When it was taken: a ladder from last week is a different fact from one taken now. */
const ladderCheckedAt = ref(null);

const LADDER_TONES = { passed: 'positive', failed: 'danger', not_attempted: 'neutral' };

/**
 * One rung's name, in this locale, from whatever the row carries.
 *
 * The server sends `title` as an `{en, ar}` pair and that is preferred. A stored ladder without
 * one is not a crash: the column is JSON written by the server, and a row from an older version
 * or from a direct repair can lack it. The dictionary answers from the capability key, and the
 * key itself is the floor under that — an odd-looking label beats a blank screen.
 *
 * @param {{capability: string, title?: {en: string, ar: string}}} rung
 * @returns {string}
 */
function rungTitle(rung) {
    const pair = rung?.title;

    if (pair && typeof pair === 'object') {
        const written = locale.value === 'ar' ? pair.ar : pair.en;

        if (typeof written === 'string' && written !== '') return written;
    }

    return t(`admin.odoo.capability.${rung?.capability}`, {}, rung?.capability ?? '');
}

const companies = computed(() => connection.value?.companies ?? []);

/* Worth saying only when there is more than one: with one account every figure on the page
   is already about it, and a heading naming it is noise. */
const several = computed(() => accounts.value.length > 1);

const expiring = computed(() => keysNeedingAttention(accounts.value));
const expiringNote = computed(() => formatList(
    expiring.value.map((entry) => (entry.expired
        ? t('admin.odoo.keyExpiredFor', { name: entry.name })
        : tn('admin.odoo.keyExpiringFor', entry.days_remaining, { name: entry.name, days: entry.days_remaining }))),
    locale.value,
));

const settings = ref({ base_url: '', database_name: '', timeout_seconds: 60, page_size: 200 });
const settingsBusy = ref(false);
const settingsErrors = ref({});

/* The owner's own label for the account, kept as its own draft beside its own Save: it is
   not a transport setting, and it is what every destructive confirmation asks to be typed
   back, so saving it by accident with a half-typed URL would be the wrong kind of cheap. */
const nameDraft = ref('');
const nameBusy = ref(false);
const nameError = ref('');

const keyOpen = ref(false);
const keyForm = ref({ api_key: '', expires_at: '', current_password: '' });
const keyBusy = ref(false);
const keyErrors = ref({});

const clearOpen = ref(false);
const clearPassword = ref('');

const providerOpen = ref(false);
const providerAck = ref(false);
const addOpen = ref(false);
const removeOpen = ref(false);
const busy = ref(false);

/* Odoo 19 caps an API key's life at three months; offering a later date would only produce
   a rejection, so the picker stops there. */
const maxExpiry = computed(() => {
    const date = new Date();
    date.setMonth(date.getMonth() + 3);
    return date.toISOString().slice(0, 10);
});

/*
 * Settle on an account after every load.
 *
 * `resolveSelection` prefers an account named in the address bar, then the one already being
 * administered, then the first. So reloading the list after a save keeps the reader where
 * they were, and a reminder's deep link lands on the account whose key it is about.
 */
function settleSelection() {
    const next = resolveSelection(accounts.value, parseConnectionId(route.query.connection), selectedId.value);

    if (next !== selectedId.value) {
        selectedId.value = next;
    }
}

function select(id) {
    if (id === selectedId.value) return;
    selectedId.value = id;
    // `replace`, not `push`: moving between accounts on one screen is not a journey the back
    // button should have to walk back through one account at a time.
    router.replace({ query: { ...route.query, connection: String(id) } });
}

/*
 * Re-seed both drafts whenever the administered account changes. A half-typed URL left over
 * from the previous account is a URL about a different Odoo database, and saving it would
 * point this account at that one.
 */
function syncDrafts() {
    settingsErrors.value = {};
    nameError.value = '';

    settings.value = connection.value === null
        ? { base_url: '', database_name: '', timeout_seconds: 60, page_size: 200 }
        : {
            base_url: connection.value.base_url ?? '',
            database_name: connection.value.database_name ?? '',
            timeout_seconds: connection.value.transport?.timeout_seconds ?? 60,
            page_size: connection.value.transport?.page_size ?? 200,
        };

    nameDraft.value = connection.value?.name ?? '';
}

watch(selectedId, (id) => {
    syncDrafts();

    // Capabilities are read per account: which models are readable is a property of that
    // account's integration user, and showing the previous account's answer under this
    // account's name would be a claim about a database nobody asked about.
    capabilities.data.value = null;
    testFailure.value = null;
    if (id !== null) capabilities.load();

    /*
     * And the ladder, which is about this account and nobody else. Cleared first so there is no
     * frame in which the previous account's rungs sit under this one's name, then replaced by
     * whatever this account last verified — read from the server rather than remembered here,
     * because the stored one is the one the badge beside the account name is computed from.
     */
    ladder.value = null;
    ladderVerified.value = null;
    ladderFor.value = null;
    ladderCheckedAt.value = null;

    if (id !== null) loadStoredLadder(id);
});

// Every action on this page ends by loading the accounts again, and any of them may finish a step.
watch([selectedId, data], ([id]) => loadGuide(id));

/** The choice of a protocol clears what was verified over the old one, and a release decides about names. */
async function protocolSaved() {
    await load();
    loadStoredLadder(selectedId.value);
    capabilities.load();
}

/**
 * This account's last verified capabilities, as the server stored them.
 *
 * Failure is silent on purpose: the ladder is a detail panel, and a toast saying it could not be
 * loaded would push a reader towards the thing that is working least. The panel simply stays
 * empty, which reads as "not tested" — true, and the safe way round.
 *
 * @param {number} id
 */
async function loadStoredLadder(id) {
    try {
        const body = await admin.odooDiagnostics(id);

        // Checked again on arrival: the reader may have moved on while this was in flight, and a
        // late reply landing under another account's name is the very defect this guards.
        if (selectedId.value !== id) return;

        ladder.value = body?.data?.capabilities ?? null;
        ladderVerified.value = body?.data?.capabilities_verified ?? null;
        ladderCheckedAt.value = body?.data?.capabilities_checked_at ?? null;
        ladderFor.value = ladder.value ? id : null;
    } catch {
        if (selectedId.value !== id) return;

        ladder.value = null;
        ladderFor.value = null;
    }
}

/*
 * What is left before this account can be synchronised. Read again after every change on this page,
 * because each of them may finish a step or undo one.
 */
const guide = ref(null);
/** Why the last test signed nobody in. Shown until the next test, or until another account is chosen. */
const testFailure = ref(null);
let follow = null;

const shownGuide = computed(() => (guide.value?.data?.connection_id === selectedId.value ? guide.value : null));
const setupIsOpen = computed(() => shownGuide.value !== null
    && (testFailure.value !== null || !shownGuide.value.data.complete || Boolean(shownGuide.value.meta?.check?.says)));

async function loadGuide(id) {
    window.clearTimeout(follow);

    if (id === null) return;

    let read = null;

    try {
        read = await admin.odooSetup(id);
    } catch {
        // The rest of the page says what it knows about the account. A card that says nothing is
        // better than a step that is no longer the next one.
    }

    if (selectedId.value !== id) return;

    const wasReading = guide.value?.data?.connection_id === id && guide.value.meta?.check?.state === 'reading';
    guide.value = read;

    if (read?.meta?.check?.state === 'reading') {
        follow = window.setTimeout(() => loadGuide(id), 5000);
    } else if (wasReading) {
        // The companies and the models have just come in.
        await load();
        capabilities.load();
    }
}

onBeforeUnmount(() => window.clearTimeout(follow));

/** The field of this page in which something is still to be entered. */
function reach(id) {
    const field = document.getElementById(id);

    field?.scrollIntoView({ block: 'center' });
    field?.focus({ preventScroll: true });
}

/** What the button of the next step does. */
function actOn(step) {
    switch (step) {
        case 'host_authorized': return authoriseHost();
        case 'host_approved': return approveHost();
        case 'credential': keyOpen.value = true; return null;
        case 'protocol': return reach('odoo-protocol-login');
        case 'database_name': return reach('odoo-database-name');
        case 'companies_selected': return router.push({ path: '/admin/companies' });
        case 'activated':
            if (connection.value?.provider !== 'mock') return setActive(true);
            providerOpen.value = true;

            return null;
        case 'synchronised': return router.push({ path: '/admin/sync', query: { connection: String(selectedId.value) } });
        default: return testConnection();
    }
}

/** The list above holds the address as well, so it is drawn again once this account's is on it. */
const hostsDrawn = ref(0);

async function authoriseHost() {
    const host = connection.value?.host?.host;
    if (!host || busy.value || !window.confirm(t('admin.odoo.setup.authoriseConfirm', { host }))) return;

    busy.value = true;

    try {
        await admin.authorizeOdooHost({ host });
        hostsDrawn.value += 1;
        ui.toast(t('admin.odoo.hosts.authorized'), 'success');
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

function errorsFrom(cause) {
    if (cause instanceof ApiError && cause.errors) {
        return Object.fromEntries(Object.entries(cause.errors).map(([k, messages]) => [k, messages[0]]));
    }
    return { _: cause.message };
}

async function saveSettings() {
    settingsBusy.value = true;
    settingsErrors.value = {};
    try {
        await admin.updateOdoo(selectedId.value, {
            base_url: settings.value.base_url,
            database_name: settings.value.database_name || null,
            timeout_seconds: Number(settings.value.timeout_seconds),
            page_size: Number(settings.value.page_size),
        });
        ui.toast(t('app.saved'), 'success');
        await load();
        syncDrafts();
    } catch (cause) {
        settingsErrors.value = errorsFrom(cause);
    } finally {
        settingsBusy.value = false;
    }
}

async function saveName() {
    const name = nameDraft.value.trim();
    if (name === '' || name === connection.value?.name) return;

    nameBusy.value = true;
    nameError.value = '';
    try {
        await admin.updateOdoo(selectedId.value, { name });
        ui.toast(t('app.saved'), 'success');
        await load();
        syncDrafts();
    } catch (cause) {
        // The server refuses a name another account already uses, because the destructive
        // confirmations identify an account by the name typed back and two accounts called
        // the same thing would make that confirmation meaningless.
        nameError.value = (cause instanceof ApiError ? cause.fieldError('name') : null) ?? cause.message;
    } finally {
        nameBusy.value = false;
    }
}

async function setActive(isActive) {
    busy.value = true;
    try {
        await admin.updateOdoo(selectedId.value, { is_active: isActive });
        ui.toast(t('app.saved'), 'success');
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        // Reloaded either way: the switch shows the server's answer, not the click, so a
        // refused change cannot leave the control claiming an account is reading when it is
        // not.
        await load();
        busy.value = false;
    }
}

async function installKey() {
    keyBusy.value = true;
    keyErrors.value = {};
    try {
        await admin.installKey(selectedId.value, keyForm.value);
        // The plaintext never stays in memory longer than the request needs it.
        keyForm.value = { api_key: '', expires_at: '', current_password: '' };
        keyOpen.value = false;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        keyErrors.value = errorsFrom(cause);
    } finally {
        keyBusy.value = false;
    }
}

async function clearKey() {
    busy.value = true;
    try {
        await admin.clearKey(selectedId.value, { current_password: clearPassword.value });
        clearPassword.value = '';
        clearOpen.value = false;
        await load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

/** What the server says of a version nobody has tested, once it has asked for a second yes. */
const untested = ref(null);
const untestedAck = ref(false);

function closeProvider() {
    providerOpen.value = false;
    providerAck.value = false;
    untested.value = null;
    untestedAck.value = false;
}

async function switchProvider(provider) {
    busy.value = true;
    try {
        await admin.switchProvider(selectedId.value, {
            provider,
            ...(provider === 'json2' ? { acknowledge_demo_data_replaced: true } : {}),
            ...(untestedAck.value ? { acknowledge_unverified_version: true } : {}),
        });
        closeProvider();
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        if (cause?.error === 'version_not_verified') {
            untested.value = cause.payload?.meta?.says ?? null;
        } else {
            ui.toast(cause.message, 'danger');
        }
    } finally {
        busy.value = false;
    }
}

async function testConnection() {
    // The account is named in the question. With several connected, "test the connection" is
    // not a question anybody can answer.
    if (!window.confirm(t('admin.odoo.testConfirmFor', { name: connection.value?.name ?? '' }))) return;
    const asked = selectedId.value;
    busy.value = true;
    testFailure.value = null;
    try {
        const result = await admin.testOdoo(asked);
        const { meta } = result;
        keepLadder(asked, result);

        if (meta?.capabilities_verified === false) {
            // Signed in, and stopped before everything a synchronisation needs was shown to work. Where
            // Odoo refused nothing and simply showed nothing, the next step says so by itself.
            if (selectedId.value === asked) testFailure.value = meta.failure;
            ui.toast(t('admin.odoo.capabilityIncomplete', {
                step: t(`admin.odoo.capability.${meta.capabilities_failed_at}`, {}, meta.capabilities_failed_at ?? ''),
            }), 'warning');
        } else {
            ui.toast(meta?.warning ?? meta?.note ?? t('admin.odoo.testPassed'), meta?.warning ? 'warning' : 'success');
        }
    } catch (cause) {
        const failure = cause?.payload?.meta?.failure ?? null;

        if (failure !== null && selectedId.value === asked) {
            testFailure.value = failure;
            keepLadder(asked, cause.payload);
        }

        ui.toast(failure === null ? cause.message : failure.title[locale.value === 'ar' ? 'ar' : 'en'], 'danger');
    } finally {
        await load();
        busy.value = false;
    }
}

/*
 * What a test showed, rung by rung, under the account it was asked of. A reader who chose another
 * account while it ran is not shown this one's answer. The demo shows nothing about a server and sends
 * no rungs.
 */
function keepLadder(asked, result) {
    if (selectedId.value !== asked) return;

    ladder.value = result.meta?.capabilities ?? null;
    ladderVerified.value = result.meta?.capabilities_verified ?? null;
    ladderFor.value = ladder.value ? selectedId.value : null;
    ladderCheckedAt.value = result.meta?.capabilities_checked_at ?? null;
}

/** What the ladder amounts to, and when it was taken. A test from last month proves last month. */
const ladderSays = computed(() => {
    const when = ladderCheckedAt.value ? formatDateTime(ladderCheckedAt.value, locale.value) : null;
    const verdict = shownLadderVerified.value ? 'capabilityAllVerified' : 'capabilityNotVerified';

    return when === null ? t(`admin.odoo.${verdict}Undated`) : t(`admin.odoo.${verdict}`, { when });
});

/*
 * Approve this account's own host. The server takes the host typed back rather than inferring
 * it, so that approving is a deliberate act about a named destination — the screen reads it off
 * the connection the reader is looking at and the server refuses a mismatch, which is the same
 * contract from both ends.
 */
async function approveHost() {
    const host = connection.value?.host?.host;
    if (!host || busy.value) return;
    if (!window.confirm(t('admin.odoo.approval.confirm', { host, name: connection.value.name }))) return;

    busy.value = true;

    try {
        await admin.approveOdooHost(selectedId.value, { host });
        await load();
        ui.toast(t('admin.odoo.approval.approved'), 'success');
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

async function revokeHostApproval() {
    const host = connection.value?.host?.host;
    if (!host || busy.value) return;
    if (!window.confirm(t('admin.odoo.approval.revokeConfirm', { host, name: connection.value.name }))) return;

    busy.value = true;

    try {
        await admin.revokeOdooHostApproval(selectedId.value, { host });
        await load();
        ui.toast(t('admin.odoo.approval.revoked'), 'success');
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        busy.value = false;
    }
}

async function onAdded(id) {
    addOpen.value = false;
    await load();
    // Administer the account that was just added: its remaining setup steps all belong to it,
    // and leaving the screen on the previous account is how a key gets installed on the
    // wrong one.
    if (id !== null) select(id);
    syncDrafts();
    ui.toast(t('admin.odoo.accountAdded'), 'success');
}

async function onRemoved() {
    removeOpen.value = false;
    selectedId.value = null;
    await load();
    settleSelection();
    syncDrafts();
    ui.toast(t('admin.odoo.accountRemoved'), 'success');
}

/* A reminder's deep link can name an account while the reader is already on this screen. */
watch(() => route.query.connection, () => settleSelection());

onMounted(async () => {
    await load();
    settleSelection();
    syncDrafts();
    if (selectedId.value !== null) capabilities.load();
});
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('admin.odoo.title')"
            :subtitle="several ? tn('admin.odoo.accountCount', accounts.length) : null"
        />

        <AlertBanner tone="info" icon="i" :title="t('admin.odoo.title')" :body="t('admin.odoo.readOnlyNote')" />

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && accounts.length === 0" state="loading" :rows="4" />

        <template v-else>
            <!--
                One banner for every account whose key needs attention, naming the accounts.
                A count on its own — "two keys expiring" — would send the reader hunting down
                the list, which with several accounts connected is the very complaint this
                screen exists to answer.
            -->
            <AlertBanner
                v-if="expiring.length > 0"
                :tone="expiring.some((entry) => entry.expired) ? 'danger' : 'warning'"
                icon="!"
                :title="t('admin.odoo.keysAttentionTitle')"
                :body="isolateFigures(expiringNote)"
            />

            <!--
                Above the accounts, not inside one: authorising a host is a precondition for
                adding an account, not a property of an account that already exists. It is the
                first thing an owner needs and the last thing they could do.
            -->
            <AuthorizedHosts :key="hostsDrawn" />

            <UiCard :title="t('admin.odoo.accounts')" :subtitle="t('admin.odoo.accountsHint')">
                <ConnectionList
                    :accounts="accounts"
                    :selected-id="selectedId"
                    :busy="busy"
                    @select="select"
                    @add="addOpen = true"
                />
            </UiCard>

            <StateBlock
                v-if="accounts.length === 0"
                state="empty"
                :title="t('admin.odoo.noAccounts')"
                :body="t('admin.odoo.noAccountsBody')"
            />

            <template v-else-if="connection">
                <SetupGuide
                    v-if="setupIsOpen"
                    :guide="shownGuide"
                    :account="connection"
                    :failure="testFailure"
                    :busy="busy"
                    @act="actOn"
                />

                <UiCard :title="connection.name" :subtitle="several ? t('admin.odoo.administering') : null">
                    <template #actions>
                        <StatusChip
                            :tone="connection.is_demo ? 'warning' : 'positive'"
                            :label="connection.is_demo ? t('admin.odoo.providerMock') : t('admin.odoo.providerJson2')"
                        />
                        <StatusChip
                            :tone="HEALTH_TONES[health?.state] ?? 'neutral'"
                            :label="health?.state ? t(`admin.odoo.health.${health.state}`, {}, health.state) : '—'"
                        />
                        <StatusChip
                            v-if="connection.read_only_verified_at"
                            tone="positive"
                            :label="t('admin.odoo.readOnlyVerified')"
                        />
                    </template>

                    <AlertBanner
                        v-if="connection.is_demo"
                        tone="warning"
                        icon="D"
                        :title="t('freshness.demo')"
                        :body="t('admin.odoo.notAuthorised')"
                    />

                    <AccountHealth class="health" :health="health" evidence />

                    <div class="form">
                        <UiField :label="t('admin.odoo.baseUrl')" :error="settingsErrors.base_url" required>
                            <UiInput v-model="settings.base_url" type="url" />
                        </UiField>
                        <UiField :label="t('admin.odoo.database')" :error="settingsErrors.database_name" for-id="odoo-database-name">
                            <UiInput id="odoo-database-name" v-model="settings.database_name" />
                        </UiField>
                        <UiField :label="t('admin.odoo.timeout')" :error="settingsErrors.timeout_seconds">
                            <UiInput v-model="settings.timeout_seconds" inputmode="numeric" numeric />
                        </UiField>
                        <UiField :label="t('admin.odoo.pageSize')" :error="settingsErrors.page_size">
                            <UiInput v-model="settings.page_size" inputmode="numeric" numeric />
                        </UiField>
                        <div class="form__submit">
                            <UiButton variant="primary" :loading="settingsBusy" @click="saveSettings">{{ t('app.save') }}</UiButton>
                        </div>
                    </div>

                    <p v-if="settingsErrors._" class="t-body-sm error">{{ settingsErrors._ }}</p>

                    <div class="account">
                        <UiField
                            :label="t('admin.odoo.accountName')"
                            :hint="t('admin.odoo.accountNameHint')"
                            :error="nameError"
                            for-id="odoo-account-name"
                        >
                            <UiInput id="odoo-account-name" v-model="nameDraft" :invalid="!!nameError" />
                        </UiField>
                        <div class="account__submit">
                            <UiButton
                                size="sm"
                                :loading="nameBusy"
                                :disabled="!nameDraft.trim() || nameDraft.trim() === connection.name"
                                @click="saveName"
                            >{{ t('admin.odoo.renameAccount') }}</UiButton>
                        </div>
                        <div class="account__state">
                            <UiSwitch
                                :model-value="connection.is_active"
                                :label="t('admin.odoo.accountActive')"
                                :disabled="busy"
                                @update:model-value="setActive"
                            />
                            <p class="t-body-sm muted">{{ t('admin.odoo.accountActiveHint') }}</p>
                        </div>
                    </div>
                </UiCard>

                <ProtocolCard :key="connection.id" :account="connection" :choices="data?.meta?.choices" @saved="protocolSaved" />

                <ReleaseDifferences v-if="capabilities.data.value?.meta?.release" :release="capabilities.data.value.meta.release" />

                <!--
                    The account's companies, under the account. This is the "organised" half
                    of the request: a company read out of one Odoo database means nothing
                    without the account it came from, and two databases can hold companies
                    with the same name and the same internal id.
                -->
                <UiCard :title="t('admin.odoo.companies')" :subtitle="t('admin.odoo.companiesHint')">
                    <ConnectionCompanies :companies="companies" />
                </UiCard>

                <!--
                    The second host question, for this account alone. The server has recorded the
                    answer since V3 and `present()` has always sent it; nothing ever drew it, so
                    an account created from this screen was refused at its first live request with
                    no way to see why or to put it right. It sits above the key because it has to
                    be answered before a key is worth installing.
                -->
                <UiCard :title="t('admin.odoo.approval.title')" :subtitle="t('admin.odoo.approval.hint')">
                    <AlertBanner
                        :tone="connection.host?.approved ? (connection.host.approved_by_a_person ? 'positive' : 'warning') : 'warning'"
                        :icon="connection.host?.approved ? 'i' : '!'"
                        :title="connection.host?.host ?? t('admin.odoo.approval.noHost')"
                        :body="locale === 'ar' ? connection.host?.message_ar : connection.host?.message"
                    >
                        <!-- The other yes: whether this installation may reach the address at all, and who said so. -->
                        <p v-if="connection.host?.installation" class="t-body-sm approval__other">
                            {{ locale === 'ar' ? connection.host.installation.message_ar : connection.host.installation.message }}
                        </p>
                    </AlertBanner>

                    <div class="approval">
                        <UiButton
                            v-if="connection.host?.host && !connection.host?.approved_by_a_person"
                            :loading="busy"
                            @click="approveHost"
                        >
                            {{ t('admin.odoo.approval.approve') }}
                        </UiButton>
                        <UiButton
                            v-if="connection.host?.approved"
                            variant="ghost"
                            :disabled="busy"
                            @click="revokeHostApproval"
                        >
                            {{ t('admin.odoo.approval.revoke') }}
                        </UiButton>
                        <p v-if="connection.host?.approved_at" class="approval__when">
                            {{ t('admin.odoo.approval.approvedAt', { when: formatDate(connection.host.approved_at, locale) }) }}
                        </p>
                    </div>
                </UiCard>

                <UiCard :title="t('admin.odoo.apiKey')" :subtitle="t('admin.odoo.keyMaxLifetime')">
                    <div class="key">
                        <div class="key__status">
                            <StatusChip
                                v-if="key?.installed"
                                :tone="keyTone(key)"
                                :label="t('admin.odoo.keyInstalled', { last4: key.last_four })"
                            />
                            <StatusChip v-else tone="warning" :label="t('admin.odoo.keyMissing')" />
                            <p v-if="key?.installed && key.expires_at" class="t-body-sm muted figures">
                                {{ isolateFigures(tn('admin.odoo.keyExpires', key.days_remaining, { date: formatDate(key.expires_at, locale), days: key.days_remaining })) }}
                            </p>
                            <!-- Each account carries its own key with its own expiry, so the
                                 date above is about this account and nothing else. -->
                            <p v-if="several" class="t-body-sm muted">{{ t('admin.odoo.keyPerAccount') }}</p>
                        </div>

                        <div class="key__actions">
                            <UiButton variant="primary" size="sm" @click="keyOpen = true">
                                {{ key?.installed ? t('admin.odoo.replaceKey') : t('admin.odoo.installKey') }}
                            </UiButton>
                            <UiButton v-if="key?.installed" size="sm" variant="danger" @click="clearOpen = true">
                                {{ t('admin.odoo.clearKey') }}
                            </UiButton>
                            <UiButton size="sm" :loading="busy" @click="testConnection">{{ t('admin.odoo.testConnection') }}</UiButton>
                            <UiButton
                                size="sm"
                                :disabled="!key?.installed && connection.provider === 'mock'"
                                @click="connection.provider === 'mock' ? (providerOpen = true) : switchProvider('mock')"
                            >
                                {{ connection.provider === 'mock' ? t('admin.odoo.setup.act.goLive') : t('admin.odoo.setup.act.goBack') }}
                            </UiButton>
                        </div>
                    </div>

                </UiCard>

                <!-- What this connection was shown to be able to do, rung by rung. A green tick
                     over a connection whose field discovery fails is the thing this replaces, so
                     the rungs are drawn and never summarised into one word. -->
                <UiCard
                    v-if="shownLadder"
                    :title="t('admin.odoo.capabilityLadder')"
                    :subtitle="ladderSays"
                >
                    <ul class="ladder">
                        <li v-for="rung in shownLadder" :key="rung.capability">
                            <StatusChip
                                :tone="LADDER_TONES[rung.state] ?? 'neutral'"
                                :label="t(`admin.odoo.capabilityState.${rung.state}`, {}, rung.state)"
                            />
                            <span class="ladder__name">
                                <!--
                                    Through the dictionary, not through the row. The stored ladder
                                    is JSON on the connection, so a row written by an older
                                    version — or by a repair that filled the column directly —
                                    need not carry a `title`, and `rung.title.en` on one that does
                                    not takes the whole screen down. The server still sends the
                                    pair and it is preferred; this is the floor beneath it.
                                -->
                                {{ rungTitle(rung) }}
                                <small v-if="rung.required">{{ t('admin.odoo.capabilityRequired') }}</small>
                            </span>
                            <span v-if="rung.detail" class="ladder__detail">{{ locale === 'ar' ? rung.detail_ar : rung.detail }}</span>
                        </li>
                    </ul>
                </UiCard>

                <UiCard :title="t('admin.odoo.capabilities')" :subtitle="t('admin.odoo.capabilitiesHint')">
                    <StateBlock v-if="capabilities.isLoading.value" state="loading" :rows="3" />
                    <div v-else class="caps">
                        <StatusChip
                            v-for="model in capabilities.data.value?.data ?? []"
                            :key="model.model"
                            :tone="model.readable ? 'positive' : model.available && model.needed !== false ? 'warning' : 'neutral'"
                            :label="model.model"
                        />
                    </div>
                </UiCard>

                <UiCard :title="t('admin.odoo.retireAccount')" :subtitle="t('admin.odoo.retireHint')">
                    <div class="retire">
                        <p class="t-body-sm muted">{{ t('admin.odoo.retireBody') }}</p>
                        <UiButton size="sm" variant="danger" :disabled="busy" @click="removeOpen = true">
                            {{ t('admin.odoo.removeAccountAction') }}
                        </UiButton>
                    </div>
                </UiCard>
            </template>
        </template>

        <UiModal :open="keyOpen" :title="t('admin.odoo.installKey')" @close="keyOpen = false">
            <div class="form form--stack">
                <!-- Which account the key is being installed on. This is the one act on the
                     screen that hands a credential to a particular Odoo database, so the
                     account is named inside the dialog and not only behind it. -->
                <p class="t-body-sm muted">{{ t('admin.odoo.keyForAccount', { name: connection?.name ?? '' }) }}</p>
                <UiField :label="t('admin.odoo.keyValue')" :error="keyErrors.api_key" required>
                    <UiInput v-model="keyForm.api_key" type="password" autocomplete="off" />
                </UiField>
                <UiField
                    :label="t('admin.odoo.keyExpiry')"
                    :error="keyErrors.expires_at"
                    :hint="t('admin.odoo.keyMaxLifetime')"
                    required
                >
                    <UiInput v-model="keyForm.expires_at" type="date" :max="maxExpiry" />
                </UiField>
                <UiField
                    :label="t('admin.odoo.currentPassword')"
                    :error="keyErrors.current_password"
                    :hint="t('admin.odoo.currentPasswordHint')"
                    required
                >
                    <UiInput v-model="keyForm.current_password" type="password" autocomplete="current-password" />
                </UiField>
                <p v-if="keyErrors._" class="t-body-sm error">{{ keyErrors._ }}</p>
            </div>

            <template #footer>
                <UiButton variant="ghost" @click="keyOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="keyBusy" @click="installKey">{{ t('app.save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :open="clearOpen" :title="t('admin.odoo.clearKey')" size="sm" @close="clearOpen = false">
            <p class="t-body-sm muted">{{ t('admin.odoo.keyForAccount', { name: connection?.name ?? '' }) }}</p>
            <UiField :label="t('admin.odoo.currentPassword')" required>
                <UiInput v-model="clearPassword" type="password" autocomplete="current-password" />
            </UiField>
            <template #footer>
                <UiButton variant="ghost" @click="clearOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="danger" :loading="busy" @click="clearKey">{{ t('app.confirm') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :open="providerOpen" :title="t('admin.odoo.setup.act.goLive')" size="sm" @close="closeProvider">
            <AlertBanner tone="warning" icon="!" :title="t('freshness.demo')" :body="t('admin.odoo.setup.goLiveBody', { name: connection?.name ?? '' })" />
            <div class="ack">
                <UiSwitch v-model="providerAck" :label="t('admin.odoo.setup.goLiveAck')" />
            </div>
            <template v-if="untested">
                <AlertBanner class="ack" tone="warning" icon="!" :title="t('admin.odoo.setup.untested')" :body="locale === 'ar' ? untested.ar : untested.en" />
                <div class="ack">
                    <UiSwitch v-model="untestedAck" :label="t('admin.odoo.setup.untestedAck')" />
                </div>
            </template>
            <template #footer>
                <UiButton variant="ghost" @click="closeProvider">{{ t('app.cancel') }}</UiButton>
                <UiButton
                    variant="primary"
                    :disabled="!providerAck || (untested !== null && !untestedAck)"
                    :loading="busy"
                    @click="switchProvider('json2')"
                >{{ t('admin.odoo.setup.act.goLive') }}</UiButton>
            </template>
        </UiModal>

        <AddConnectionDialog :open="addOpen" @close="addOpen = false" @added="onAdded" />

        <RemoveConnectionDialog
            :open="removeOpen"
            :account="connection"
            @close="removeOpen = false"
            @removed="onRemoved"
        />
    </PageBody>
</template>

<style scoped>
.approval {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
    margin-top: 12px;
}
.approval__other { margin: 4px 0 0; }
.health { margin-block-end: 16px; }
.approval__when {
    margin: 0;
    font-size: 12.5px;
    color: var(--text-muted);
}

.form {
    display: grid;
    gap: 14px;
    grid-template-columns: 1fr;
    align-items: end;
}
@media (min-width: 900px) {
    .form { grid-template-columns: 2fr 1fr 1fr 1fr auto; }
}
.form--stack { display: flex; flex-direction: column; }
.form__submit { display: flex; }
.account {
    display: grid;
    gap: 14px;
    grid-template-columns: 1fr;
    align-items: end;
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid var(--border);
}
@media (min-width: 900px) {
    .account { grid-template-columns: 2fr auto 3fr; }
}
.account__submit { display: flex; }
.account__state { display: flex; flex-direction: column; gap: 6px; }
.key {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.key__status { display: flex; flex-direction: column; gap: 6px; align-items: flex-start; }
.key__actions { display: flex; gap: 8px; flex-wrap: wrap; }
.ladder {
    display: grid;
    gap: 10px;
    margin: 0;
    padding: 0;
    list-style: none;
}
.ladder li {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: 4px 10px;
    align-items: baseline;
}
.ladder__name {
    font-weight: 600;
}
.ladder__name small {
    margin-inline-start: 6px;
    font-weight: 400;
    color: var(--text-muted);
}
.ladder__detail {
    grid-column: 2;
    color: var(--text-muted);
    font-size: 12.5px;
}

.caps { display: flex; flex-wrap: wrap; gap: 6px; }
.retire { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
.muted { margin: 0; color: var(--text-muted); }
.error { color: var(--danger-text); margin: 10px 0 0; }
.ack { margin-top: 14px; }
</style>
