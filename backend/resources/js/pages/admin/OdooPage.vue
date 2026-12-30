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
 * So the screen is all of the accounts with one of them open under them, and EVERY call
 * carries that account's id — settings, name, enabling, key, provider, test, capabilities,
 * inventory, removal. No figure on this screen is combined across accounts: two Odoo
 * databases are two sets of books, and combining them is an accounting decision rather than a
 * layout one. Which account is being administered is also kept in the address bar, so the
 * key-expiry reminder can link to the account whose key is expiring rather than to whichever
 * one happens to sort first.
 *
 * What leads is how many of the accounts answered the last time they were asked, each at the end of its own stream, and the
 * one step to take next stands in its shoulder. The end that is pressed is the account that is open: whether it answers and
 * the test first, and what is set once and read for years folded by its matter, each part with what it stands at, open by
 * itself where it needs somebody. An act that others feel is asked about
 * once, with what follows from it beside its button.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import AuthorizedHosts from '../../components/odoo/AuthorizedHosts.vue';
import UiIcon from '../../components/UiIcon.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import StatusChip from '../../components/StatusChip.vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AskOnce from '../../components/legal/AskOnce.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import ConnectionCompanies from '../../components/odoo/ConnectionCompanies.vue';
import AddConnectionDialog from '../../components/odoo/AddConnectionDialog.vue';
import RemoveConnectionDialog from '../../components/odoo/RemoveConnectionDialog.vue';
import AccountHealth from '../../components/odoo/AccountHealth.vue';
import SetupGuide from '../../components/odoo/SetupGuide.vue';
import ProtocolCard from '../../components/odoo/ProtocolCard.vue';
import KeyDialog from '../../components/odoo/KeyDialog.vue';
import PrivateDestination from '../../components/odoo/PrivateDestination.vue';
import ReleaseDifferences from '../../components/odoo/ReleaseDifferences.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Outlets from '../../components/access/Outlets.vue';
import DotCount from '../../components/layout/DotCount.vue';
import Tile from '../../components/layout/Tile.vue';
import { HEALTH_TONES, hostWithPort, keyTone, keysNeedingAttention, parseConnectionId, resolveSelection } from '../../components/odoo/connections.js';
import { admin } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateTime, formatNumber } from '../../lib/format.js';
import { saidIn } from '../../lib/bilingual.js';
import { ApiError } from '../../api/client.js';
import { isolateFigures } from '../../components/figureText.js';

const ui = useUiStore();
const route = useRoute();
const router = useRouter();
const { t, tn, locale } = useI18n();
const { asked, ask, answer } = useAsk();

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

/** On a day, never, or nobody has recorded it, which is not the same as never. */
const keyEnds = computed(() => {
    const { ends, expired, expires_at: on, days_remaining: days } = key.value ?? {};
    if (ends === 'never') return t('admin.odoo.keyNeverEnds');
    if (!on) return t('admin.odoo.keyEndNotRecorded');

    const date = formatDate(on, locale.value);

    return isolateFigures(expired ? t('admin.odoo.keyEndedOn', { date }) : tn('admin.odoo.keyExpires', days, { date, days }));
});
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

const expiring = computed(() => keysNeedingAttention(accounts.value));

/**
 * What is not ordinary about an account, in its row: that it is not read, that it shows invented figures, that it does not
 * answer, that its key needs somebody, that readings of it failed. One that is read and answers says nothing.
 */
/** Which accounts are read, and how each stands: one that is switched off is held back, and one nobody has asked yet is unknown. */
/** Whether an account is read is a choice, and says nothing of whether it answers: this counts the answers alone. */
const answering = computed(() => accounts.value.filter((account) => account.is_active && account.health?.state === 'healthy'));
const unasked = computed(() => accounts.value.filter((account) => account.is_active && !STANDS[account.health?.state]).length);
const answeringSays = computed(() => (unasked.value === accounts.value.length
    ? t('admin.odoo.noneAsked')
    : unasked.value > 0 ? tn('admin.odoo.someNotAsked', unasked.value) : t('admin.odoo.allAsked')));
const STANDS = { healthy: 'on', degraded: 'wrong', failing: 'wrong' };
const ends = computed(() => accounts.value.map((account) => ({
    key: account.id, name: account.name, state: account.is_active ? STANDS[account.health?.state] ?? 'unknown' : 'off',
    says: account.is_active ? t(`admin.odoo.health.${account.health?.state ?? 'unknown'}`, {}, account.health?.state ?? '') : t('admin.odoo.accountDisabled'),
    lines: [...attentionOf(account), tn('admin.odoo.companyCount', account.companies?.length ?? 0)],
})));

/** What wants somebody in an account, beside whether it answers. */
function attentionOf(account) {
    const held = account.api_key;
    const attention = expiring.value.find((entry) => entry.id === account.id);

    return [
        account.is_demo ? t('admin.odoo.providerMock') : null,
        !held?.installed && !account.is_demo ? t('admin.odoo.keyMissing') : null,
        attention ? (attention.expired
            ? t('admin.odoo.keyExpiredFor', { name: account.name })
            : tn('admin.odoo.keyExpiringFor', attention.days_remaining, { name: account.name, days: attention.days_remaining })) : null,
        account.unresolved_errors > 0 ? tn('admin.odoo.errorsOutstanding', account.unresolved_errors) : null,
    ].filter(Boolean);
}

const record = ref(null);

/** Where the record stands under the drawing and out of the window, the choice brings it in. */
async function choose(id) {
    await select(id);
    await nextTick();
    const at = record.value?.$el;
    if (at?.getBoundingClientRect && at.getBoundingClientRect().top > window.innerHeight * 0.8) at.scrollIntoView({ block: 'start', behavior: 'smooth' });
}

const models = computed(() => capabilities.data.value?.data ?? []);
const readable = computed(() => models.value.filter((one) => one.readable).length);
/** How many can be read stands large over the page; the line of the tables says how many of them are closed to this user. */
const closed = computed(() => models.value.filter((one) => !one.readable && one.available && one.needed !== false).length);
const modelsSay = computed(() => (closed.value > 0 ? tn('admin.odoo.modelsClosed', closed.value) : ''));
/** The models by how each stands: read today, closed to this user, not there or not needed. */
const modelGroups = computed(() => [
    { key: 'readable', models: models.value.filter((one) => one.readable) },
    { key: 'closed', models: models.value.filter((one) => !one.readable && one.available && one.needed !== false) },
    { key: 'absent', models: models.value.filter((one) => !one.readable && !(one.available && one.needed !== false)) },
].filter((group) => group.models.length > 0));

const settings = ref({ base_url: '', database_name: '', timeout_seconds: 60, page_size: 200 });
const settingsBusy = ref(false);
const settingsErrors = ref({});

/* The owner's own label for the account, kept as its own draft beside its own Save: it is
   not a transport setting, and it is what every destructive confirmation asks to be typed
   back, so saving it by accident with a half-typed URL would be the wrong kind of cheap. */
const nameDraft = ref('');
const nameBusy = ref(false);
const nameError = ref('');

/** `key` for a new key, `end` for the end date of the one that is installed, null while nothing is open. */
const keyDialog = ref(null);
const keyBusy = ref(false);
const keyErrors = ref({});

const clearOpen = ref(false);
const clearPassword = ref('');

const providerOpen = ref(false);
const providerAck = ref(false);
const addOpen = ref(false);
const removeOpen = ref(false);
const busy = ref(false);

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
    // What is settled is folded, and what has to be filled in may lie in such a part.
    field?.closest('details')?.setAttribute('open', '');

    field?.scrollIntoView({ block: 'center' });
    field?.focus({ preventScroll: true });
}

/** What the button of the next step does. */
function actOn(step) {
    switch (step) {
        case 'inside': return reach('odoo-inside');
        case 'host_authorized': return authoriseHost();
        case 'host_approved': return approveHost();
        case 'credential': openKey('key'); return null;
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
    const { host, port } = connection.value?.host ?? {};
    const named = hostWithPort(connection.value?.host);
    if (!host || busy.value) return;
    if (!await ask({ title: t('admin.odoo.setup.act.authorise'), body: t('admin.odoo.setup.authoriseConfirm', { host: named }), action: t('admin.odoo.hosts.authorize') })) return;

    busy.value = true;

    try {
        // The port of the account's address with it: without that its first request would be refused.
        await admin.authorizeOdooHost({ host, port });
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

function openKey(mode) {
    keyErrors.value = {};
    keyDialog.value = mode;
}

async function installKey(payload) {
    keyBusy.value = true;
    keyErrors.value = {};
    try {
        await admin.installKey(selectedId.value, payload);
        keyDialog.value = null;
        ui.toast(t('app.saved'), 'success');
        await load();
    } catch (cause) {
        keyErrors.value = errorsFrom(cause);
    } finally {
        keyBusy.value = false;
    }
}

/** What is shown instead of its books is invented, and everybody sees it. */
async function goBack() {
    if (await ask({ title: t('admin.odoo.setup.act.goBack'), body: t('admin.odoo.setup.goBackBody', { name: connection.value.name }), action: t('admin.odoo.setup.goBackNow'), danger: true })) switchProvider('mock');
}

const clearRefusals = ref([]);

function askToClear() {
    clearPassword.value = '';
    clearRefusals.value = [];
    clearOpen.value = true;
}

async function clearKey() {
    busy.value = true;
    try {
        await admin.clearKey(selectedId.value, { current_password: clearPassword.value });
        clearPassword.value = '';
        clearOpen.value = false;
        await load();
    } catch (cause) {
        clearRefusals.value = [cause.message];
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
    const asked = selectedId.value;
    if (!await ask({ title: t('admin.odoo.testConnection'), body: t('admin.odoo.testConfirmFor', { name: connection.value?.name ?? '' }), action: t('admin.odoo.testNow') })) return;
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
    if (!await ask({ title: t('admin.odoo.approval.approve'), body: t('admin.odoo.approval.confirm', { host, name: connection.value.name }), action: t('admin.odoo.approval.approveNow') })) return;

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
    if (!await ask({ title: t('admin.odoo.approval.revoke'), body: t('admin.odoo.approval.revokeConfirm', { host, name: connection.value.name }), action: t('admin.odoo.approval.revokeNow'), danger: true })) return;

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
        <PageHeader :title="t('admin.odoo.title')" :purpose="[t('admin.odoo.readOnlyNote'), t('admin.odoo.accountsHint')]" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />

        <template v-else>
            <StateBlock v-if="!data" state="loading" :rows="4" />
            <StateBlock v-else-if="accounts.length === 0" state="empty" page :title="t('admin.odoo.noAccounts')" :body="t('admin.odoo.noAccountsBody')" :retryable="false">
                <UiButton variant="signal" :disabled="busy" @click="addOpen = true">{{ t('admin.odoo.addAccount') }}</UiButton>
            </StateBlock>
            <template v-else>
                <Gripping form="step">
                    <template #lead="{ grips }">
                        <Tile rank="lead" :title="t('admin.odoo.answering')" :wide="12" :grips="grips">
                            <div class="comes">
                                <div class="comes__says">
                                    <p class="comes__many"><bdi>{{ formatNumber(answering.length, { locale }) }}</bdi><span>{{ t('admin.sync.ofAll', { total: formatNumber(accounts.length, { locale }) }) }}</span></p>
                                    <p>{{ answeringSays }}</p>
                                </div>
                                <Outlets :services="ends" :chosen="selectedId" :label="t('admin.odoo.accounts')" :row="accounts.length > 4 ? 72 : 118" @update:chosen="choose">
                                    <template #end="{ service }"><span v-for="line in service.lines" :key="line" class="comes__line">{{ line }}</span></template>
                                </Outlets>
                                <UiButton class="comes__add" icon="plus" :disabled="busy" @click="addOpen = true">{{ t('admin.odoo.addAccount') }}</UiButton>
                            </div>
                        </Tile>
                    </template>
                    <template #beside="{ grips }">
                        <Tile v-if="setupIsOpen" rank="signal" :title="t('admin.odoo.setup.nextStep')" :period="connection.name" :wide="12" :grips="grips">
                            <SetupGuide part="next" :guide="shownGuide" :account="connection" :failure="testFailure" :busy="busy" @act="actOn" />
                        </Tile>
                        <Tile v-else-if="connection" hue="teal" :title="connection.name" :wide="12" :grips="grips">
                            <p class="stands">{{ t(`admin.odoo.health.${health?.state ?? 'unknown'}`, {}, health?.state ?? '') }}</p>
                            <AccountHealth :health="health" />
                        </Tile>
                    </template>
                    <Tile v-if="connection" hue="petrol" :title="t('admin.odoo.whatIsRead')" :period="connection.name" :wide="12">
                        <div class="read">
                            <div v-if="models.length" class="read__models">
                                <p class="read__many"><bdi>{{ formatNumber(readable, { locale }) }}</bdi><span>{{ t('admin.odoo.modelsOf', { total: formatNumber(models.length, { locale }) }) }}</span></p>
                                <DotCount class="read__dots" :count="readable" :of="models.length" :lines="3" />
                            </div>
                            <div class="acts">
                                <UiButton :loading="busy" @click="testConnection">{{ t('admin.odoo.testConnection') }}</UiButton>
                                <UiButton
                                    :disabled="busy || (!key?.installed && connection.provider === 'mock')"
                                    @click="connection.provider === 'mock' ? (providerOpen = true) : goBack()"
                                >{{ connection.provider === 'mock' ? t('admin.odoo.setup.act.goLive') : t('admin.odoo.setup.act.goBack') }}</UiButton>
                                <UiSwitch :model-value="connection.is_active" :label="t('admin.odoo.accountActive')" :disabled="busy" @update:model-value="setActive" />
                            </div>
                            <p class="read__says">{{ !key?.installed && connection.provider === 'mock' ? t('admin.odoo.goLiveNeedsKey') : t('admin.odoo.accountActiveHint') }}</p>
                        </div>
                    </Tile>
                </Gripping>

                <Tile v-if="connection" ref="record" :title="connection.name" :period="connection.is_demo ? t('admin.odoo.providerMock') : t('admin.odoo.providerJson2')" :wide="12">
                    <template #acts><StatusChip :tone="HEALTH_TONES[health?.state] ?? 'neutral'" :label="t(`admin.odoo.health.${health?.state ?? 'unknown'}`, {}, health?.state ?? '')" /></template>
                    <div class="account">
                            <div v-if="connection.is_demo || health?.last_error || setupIsOpen" class="account__says">
                                <p v-if="connection.is_demo" class="quiet">{{ t('freshness.demo') }}. {{ t('admin.odoo.notAuthorised') }}</p>
                                <AccountHealth v-if="setupIsOpen || health?.last_error" :health="health" evidence />
                                <SetupGuide v-if="setupIsOpen" part="rest" :guide="shownGuide" :account="connection" />
                            </div>

                            <!-- What is settled once: each part says what it stands at, and opens by itself where it needs somebody. -->
                            <div class="matters">
                            <section class="matter">
                                <h3 class="matter__name"><UiIcon name="recover" :size="18" />{{ t('admin.odoo.wayIn') }}</h3>
                                <div class="parts">
                                <FoldedPart
                                    :label="t('admin.odoo.apiKey')"
                                    :says="key?.installed ? `${t('admin.odoo.keyInstalled', { last4: key.last_four })}. ${keyEnds}` : t('admin.odoo.keyMissing')"
                                    :open="keyTone(key) !== 'positive' && !connection.is_demo"
                                >
                                    <p v-if="key?.asks?.says" class="quiet">{{ saidIn(key.asks.says, locale) }}</p>
                                    <p class="quiet">{{ t('admin.odoo.keyPerAccount') }}</p>
                                    <div class="acts">
                                        <UiButton size="sm" @click="openKey('key')">{{ key?.installed ? t('admin.odoo.replaceKey') : t('admin.odoo.installKey') }}</UiButton>
                                        <!-- Odoo shows a key once, so its end can be put right without it. -->
                                        <UiButton v-if="key?.installed && key.asks?.have_an_end !== false" size="sm" variant="ghost" @click="openKey('end')">{{ t('admin.odoo.keyCorrectEnd') }}</UiButton>
                                        <UiButton v-if="key?.installed" size="sm" variant="danger-quiet" @click="askToClear">{{ t('admin.odoo.clearKey') }}</UiButton>
                                    </div>
                                </FoldedPart>

                                <!-- The second host question, for this account alone. It has to be answered before a key is worth installing. -->
                                <FoldedPart
                                    :label="t('admin.odoo.approval.title')"
                                    :says="hostWithPort(connection.host) ?? t('admin.odoo.approval.noHost')"
                                    :open="!connection.host?.approved && !connection.is_demo"
                                >
                                    <p>{{ locale === 'ar' ? connection.host?.message_ar : connection.host?.message }}</p>
                                    <!-- The other yes: whether this installation may reach the address at all, and who said so. -->
                                    <p v-if="connection.host?.installation">{{ locale === 'ar' ? connection.host.installation.message_ar : connection.host.installation.message }}</p>
                                    <p class="quiet">{{ t('admin.odoo.approval.hint') }}</p>
                                    <p v-if="connection.host?.approved_at" class="quiet">{{ t('admin.odoo.approval.approvedAt', { when: formatDate(connection.host.approved_at, locale) }) }}</p>
                                    <div class="acts">
                                        <UiButton v-if="connection.host?.host && !connection.host?.approved_by_a_person" size="sm" :loading="busy" @click="approveHost">{{ t('admin.odoo.approval.approve') }}</UiButton>
                                        <UiButton v-if="connection.host?.approved" size="sm" variant="danger-quiet" :disabled="busy" @click="revokeHostApproval">{{ t('admin.odoo.approval.revoke') }}</UiButton>
                                    </div>
                                </FoldedPart>

                                <FoldedPart :label="t('admin.odoo.address')" :says="connection.database_name || connection.base_url" :open="Object.keys(settingsErrors).length > 0">
                                    <form class="form" @submit.prevent="saveSettings">
                                        <UiField class="form__wide" :label="t('admin.odoo.baseUrl')" :error="settingsErrors.base_url" required>
                                            <UiInput v-model="settings.base_url" type="url" />
                                        </UiField>
                                        <UiField class="form__wide" :label="t('admin.odoo.database')" :error="settingsErrors.database_name" for-id="odoo-database-name">
                                            <UiInput id="odoo-database-name" v-model="settings.database_name" />
                                        </UiField>
                                        <UiField :label="t('admin.odoo.timeout')" :error="settingsErrors.timeout_seconds">
                                            <UiInput v-model="settings.timeout_seconds" inputmode="numeric" numeric />
                                        </UiField>
                                        <UiField :label="t('admin.odoo.pageSize')" :error="settingsErrors.page_size">
                                            <UiInput v-model="settings.page_size" inputmode="numeric" numeric />
                                        </UiField>
                                        <p v-if="settingsErrors._" class="error form__wide" role="alert">{{ settingsErrors._ }}</p>
                                        <div class="form__wide"><UiButton type="submit" size="sm" :loading="settingsBusy" @click.prevent="saveSettings">{{ t('app.save') }}</UiButton></div>
                                    </form>
                                </FoldedPart>

                                <ProtocolCard :key="connection.id" :account="connection" :choices="data?.meta?.choices" @saved="protocolSaved" />
                                <PrivateDestination :connection-id="connection.id" :name="connection.name" @changed="load" />

                                </div>
                            </section>
                            <section class="matter">
                                <h3 class="matter__name"><UiIcon name="sync" :size="18" />{{ t('admin.odoo.companiesAndTables') }}</h3>
                                <div class="parts">
                                <!-- The account's companies, under the account: two databases can hold companies with the same name and number. -->
                                <FoldedPart :label="t('admin.odoo.companies')" :says="tn('admin.odoo.companyCount', companies.length)">
                                    <p class="quiet">{{ t('admin.odoo.companiesHint') }}</p>
                                    <ConnectionCompanies :companies="companies" />
                                </FoldedPart>

                                <!-- What this connection was shown to be able to do, rung by rung, and never summarised into one word. -->
                                <FoldedPart v-if="shownLadder" :label="t('admin.odoo.capabilityLadder')" :says="ladderSays">
                                    <ul class="ladder">
                                        <li v-for="rung in shownLadder" :key="rung.capability">
                                            <!--
                                                Through the dictionary, not through the row: a ladder written by an older version need not
                                                carry a `title`, and reaching into one that is not there takes the whole screen down.
                                            -->
                                            <span class="ladder__name">{{ rungTitle(rung) }}<small v-if="rung.required">{{ t('admin.odoo.capabilityRequired') }}</small></span>
                                            <StatusChip :tone="LADDER_TONES[rung.state] ?? 'neutral'" :label="t(`admin.odoo.capabilityState.${rung.state}`, {}, rung.state)" />
                                            <span v-if="rung.detail" class="ladder__detail">{{ locale === 'ar' ? rung.detail_ar : rung.detail }}</span>
                                        </li>
                                    </ul>
                                </FoldedPart>

                                <FoldedPart :label="t('admin.odoo.capabilities')" :says="modelsSay">
                                    <StateBlock v-if="capabilities.isLoading.value" state="loading" :rows="3" />
                                    <!-- The names Odoo gives its own tables, which is how whoever set the access knows them. -->
                                    <section v-for="group in modelGroups" v-else :key="group.key" class="models" data-code>
                                        <h3>{{ t(`admin.odoo.models.${group.key}`) }}</h3>
                                        <p dir="ltr">{{ group.models.map((one) => one.model).join(', ') }}</p>
                                    </section>
                                </FoldedPart>

                                <ReleaseDifferences v-if="capabilities.data.value?.meta?.release" :release="capabilities.data.value.meta.release" />
                                </div>
                                <h3 class="matter__name"><UiIcon name="nameTag" :size="18" />{{ t('admin.odoo.theAccount') }}</h3>
                                <div class="parts">
                                <FoldedPart :label="t('admin.odoo.nameAndEnd')" :says="connection.name" :open="nameError !== ''">
                                    <form class="form" @submit.prevent="saveName">
                                        <UiField class="form__wide" :label="t('admin.odoo.accountName')" :hint="t('admin.odoo.accountNameHint')" :error="nameError" for-id="odoo-account-rename">
                                            <UiInput id="odoo-account-rename" v-model="nameDraft" :invalid="!!nameError" />
                                        </UiField>
                                        <div class="form__wide">
                                            <UiButton size="sm" type="submit" :loading="nameBusy" :disabled="!nameDraft.trim() || nameDraft.trim() === connection.name" @click.prevent="saveName">{{ t('admin.odoo.renameAccount') }}</UiButton>
                                        </div>
                                    </form>
                                    <div class="retire">
                                        <h3>{{ t('admin.odoo.retireAccount') }}</h3>
                                        <p class="quiet">{{ t('admin.odoo.retireBody') }}</p>
                                        <UiButton size="sm" variant="danger-quiet" :disabled="busy" @click="removeOpen = true">{{ t('admin.odoo.removeAccountAction') }}</UiButton>
                                    </div>
                                </FoldedPart>
                                </div>
                            </section>
                            </div>
                    </div>
                </Tile>
            </template>

            <!--
                Not inside an account: authorising a host is a precondition for adding one, not a property of an account that
                already exists.
            -->
            <AuthorizedHosts :key="hostsDrawn" />
        </template>

        <KeyDialog :mode="keyDialog" :account="connection" :busy="keyBusy" :errors="keyErrors" @close="keyDialog = null" @save="installKey" />

        <ActDialog
            :open="clearOpen"
            size="sm"
            danger
            :title="`${t('admin.odoo.clearKey')}: ${connection?.name ?? ''}`"
            :body="t('admin.odoo.clearKeyBody')"
            :action="t('admin.odoo.clearKey')"
            :busy="busy"
            :refusals="clearRefusals"
            :disabled="clearPassword === ''"
            @close="clearOpen = false"
            @done="clearKey"
        >
            <UiField :label="t('admin.odoo.currentPassword')" :hint="t('admin.odoo.currentPasswordHint')" for-id="odoo-clear-password" required>
                <UiInput id="odoo-clear-password" v-model="clearPassword" type="password" autocomplete="current-password" />
            </UiField>
        </ActDialog>

        <ActDialog
            :open="providerOpen"
            size="sm"
            :title="t('admin.odoo.setup.act.goLive')"
            :body="t('admin.odoo.setup.goLiveBody', { name: connection?.name ?? '' })"
            :action="t('admin.odoo.setup.act.goLive')"
            :busy="busy"
            :disabled="!providerAck || (untested !== null && !untestedAck)"
            @close="closeProvider"
            @done="switchProvider('json2')"
        >
            <UiSwitch v-model="providerAck" :label="t('admin.odoo.setup.goLiveAck')" />
            <div v-if="untested" class="untested" role="status">
                <h3>{{ t('admin.odoo.setup.untested') }}</h3>
                <p>{{ locale === 'ar' ? untested.ar : untested.en }}</p>
                <UiSwitch v-model="untestedAck" :label="t('admin.odoo.setup.untestedAck')" />
            </div>
        </ActDialog>

        <AddConnectionDialog :open="addOpen" @close="addOpen = false" @added="onAdded" />
        <RemoveConnectionDialog :open="removeOpen" :account="connection" @close="removeOpen = false" @removed="onRemoved" />
        <AskOnce :asked="asked" @answer="answer" />
    </PageBody>
</template>

<style scoped>
.account { display: grid; gap: var(--space-5); }
.account h3, .untested h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; }
.account p, .untested p { margin: 0; max-width: 46rem; line-height: var(--leading-body); }
.account p + p { margin-block-start: var(--space-2); }
.quiet { font-size: var(--type-1); color: var(--text-3); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.parts .acts { margin-block-start: var(--space-3); }
/* Each matter is a line: its name, what it stands at, and it opens. No box to a line. */
.parts { container-type: inline-size; --table-ground: transparent; --table-inset: 0px; }
.parts :deep(.fold--part) { border-radius: 0; border-block-start: 1px solid var(--line); }
.parts :deep(.fold--part summary) { min-height: 52px; padding-block: var(--space-2); }
.parts :deep(.fold--part[open] .fold__within) { padding-inline-start: var(--space-5); }
@container (min-width: 480px) {
    .parts :deep(.fold--part summary) { grid-template-columns: auto minmax(0, 5fr) minmax(0, 6fr); gap: 0 var(--space-3); }
    .parts :deep(.fold--part summary::before) { grid-row: 1; }
    .parts :deep(.fold--part .fold__says) { grid-column: 3; color: var(--text-2); }
}
.account__says { display: grid; gap: var(--space-3); min-width: 0; }
.account p + p { margin-block-start: 0; }
.matters { display: grid; gap: var(--space-5); align-items: start; }
.matter { display: grid; gap: var(--space-2); min-width: 0; }
.account .matter__name { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.matter .parts + .matter__name { margin-block-start: var(--space-4); }
@media (min-width: 1080px) { .matters { gap: var(--space-7); grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.read { display: grid; flex: 1; gap: var(--space-3); align-content: space-between; }
.read p { margin: 0; }
.read .acts { align-items: center; gap: var(--space-2) var(--space-3); }
.read__models { display: grid; gap: var(--space-2); }
.read__many { display: flex; align-items: baseline; gap: var(--space-2); font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.read__many span { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.read .read__says { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.comes__add { justify-self: start; }
.stands { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.form { display: grid; gap: var(--space-4); align-items: start; max-width: 40rem; }
@media (min-width: 640px) { .form { grid-template-columns: repeat(2, minmax(0, 1fr)); } .form__wide { grid-column: 1 / -1; } }
.ladder { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.ladder li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-3); align-items: baseline; }
.ladder__name small { margin-inline-start: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.ladder__detail { grid-column: 1 / -1; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.models + .models { margin-block-start: var(--space-4); }
.models p { font-family: var(--font-mono, ui-monospace, monospace); font-size: var(--type-0); color: var(--text-2); overflow-wrap: anywhere; text-align: start; }
.retire { display: grid; justify-items: start; gap: var(--space-2); margin-block-start: var(--space-6); }
.untested { margin-block-start: var(--space-4); }
.error { color: var(--critical); }
.comes { display: grid; gap: var(--space-4); flex: 1; align-content: space-between; }
.comes__says { display: grid; gap: var(--space-1); }
.comes__says p { margin: 0; color: var(--text-2); }
.comes .comes__many { display: flex; align-items: baseline; gap: var(--space-2); color: var(--text); font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.comes__many span { color: var(--text-3); font-size: var(--type-4); font-weight: var(--weight-text); }
.comes__line { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
