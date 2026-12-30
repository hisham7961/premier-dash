/*
 * What can be done with an account of a provider, each as the form it needs. Which of them are open now the server says
 * (`life.may`, `account.may`); every one sends the version of the account it was read with, so that of two people who
 * change it the second is told and nothing is written over.
 */
import { computed } from 'vue';
import { rightBody, rightFields, settingFields } from '../lib/enterprise/connecting.js';
import { formatNumber } from '../lib/format.js';
import { inLanguage } from '../lib/legalWords.js';
import { inOneLine } from '../lib/bilingual.js';
import { say } from '../lib/enterprise/hub.js';
import { useEnterpriseApi } from './useEnterpriseView.js';
import { useDownload } from './useDownload.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

/** What leads on stands as a button; the rest behind one. */
const ORDER = ['activate', 'resume', 'renew', 'allow_rights', 'move_version', 'test', 'change', 'rotate', 'find_sources', 'set_budget', 'stop', 'pause', 'back_version', 'take_back_secret', 'take_diagnosis', 'retire', 'disconnect'];

/**
 * @param {object} of
 * @param {import('vue').Ref<object|null>} of.account whole, as `accounts/{id}` has it
 * @param {import('vue').Ref<object|null>} of.life as `accounts/{id}/life` has it
 * @param {import('vue').Ref<object|null>} of.connector its provider, whole
 * @param {object} of.dialog of `useDialog`
 * @param {(answer: object) => unknown} of.done after anything was changed
 * @param {(page: object) => unknown} of.tried shows a page that was read to try the account
 */
export function useConnectedAccountActs({ account, life, connector, dialog, done, tried }) {
    const { t, tn, locale } = useI18n();
    const api = useEnterpriseApi();
    const ui = useUiStore();
    const { download } = useDownload();
    const word = (key, values) => t(`enterprise.center.${key}`, values);
    const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
    const at = (path = '') => `/accounts/${account.value.id}${path}`;
    const versioned = (body = {}) => ({ ...body, lock_version: account.value.lock_version });
    const name = computed(() => ({ name: account.value?.name ?? '' }));
    const why = () => ({ key: 'why', type: 'long', label: word('whyLabel'), hint: word('whyHint'), required: true, wide: true });
    const after = (answer) => { if (answer?.page) tried(answer); return done(answer); };

    const renewed = (answer) => {
        if (answer.stopped) ui.toast(word('right.stoppedStill'), 'warning');
        else ui.toast(word('right.renewed'), 'success');
    };
    const right = (kind) => ({
        title: word(`right.${kind}Title`, name.value), body: `${word('right.renewSays')} ${word('steps.rightOnce')}`, action: word(`account.act.${kind}`), after,
        fields: rightFields(connector.value, word, named),
        send: async (body) => { const answer = await (kind === 'renew' ? api.post(at('/right'), versioned(rightBody(body))) : api.put(at('/right'), versioned(rightBody(body)))); renewed(answer); return answer; },
    });
    /** Whoever gave consent gives it again on the page of the provider; nothing is typed here. */
    async function consent() {
        const { data, address } = await api.post(at('/consent'), versioned());
        window.location.assign(address ?? data.address);
    }

    const FORMS = {
        change: () => ({
            title: word('account.changeTitle'), action: word('steps.save'), said: word('account.changed'), after,
            fields: [{ key: 'name', type: 'text', label: word('provider.name'), required: true, wide: true }, ...settingFields(connector.value, named)],
            held: { name: account.value.name, ...account.value.settings },
            send: ({ name: called, ...settings }) => api.patch(at(), versioned({ name: called, settings: Object.fromEntries(Object.entries(settings).map(([key, value]) => [key, value ?? ''])) })),
        }),
        renew: () => (connector.value.has_consent ? null : right('renew')),
        rotate: () => right('rotate'),
        pause: () => ({ title: word('account.pauseTitle', name.value), body: word('account.pauseSays'), action: word('account.act.pause'), said: word('account.paused'), fields: [why()], after, send: (body) => api.post(at('/pause'), versioned(body)) }),
        resume: () => ({ title: word('account.resumeTitle', name.value), action: word('account.act.resume'), said: word('account.resumed'), after, fields: [], send: () => api.post(at('/resume'), versioned()) }),
        disconnect: () => ({
            title: word('account.leaveTitle', name.value), body: word('account.leaveSays'), about: named(account.value.provider), note: say(life.value?.at_the_provider, locale.value), action: word('account.act.disconnect'), said: word('account.left'), danger: true, fields: [why()], after,
            send: (body) => api.post(at('/disconnect'), versioned(body)),
        }),
        retire: async () => {
            const { data } = await api.get('/accounts');

            return {
                title: word('account.retireTitle', name.value), body: word('account.retireSays'), action: word('account.act.retire'), said: word('account.retired'), danger: true, after,
                fields: [{ key: 'goes_on_with', type: 'choice', label: word('account.with'), options: data.filter(({ id, state }) => id !== account.value.id && !['disconnected', 'retired'].includes(state)).map((one) => ({ value: String(one.id), label: one.name })) }],
                send: (body) => api.post(at('/retire'), versioned(body)),
            };
        },
        take_back_secret: () => ({ title: word('right.takeBackTitle'), about: account.value.name, note: inOneLine(account.value.secrets.filter(({ is_there: there }) => there).map(named), locale.value), body: word('right.takeBackSays'), action: word('account.act.take_back_secret'), said: word('right.takenBack'), danger: true, fields: [], after, send: () => api.delete(at('/secrets'), versioned()) }),
        allow_rights: () => ({ title: word('right.allowTitle'), about: life.value.rights_beyond, note: account.value.name, body: word('right.beyondSays'), action: word('account.act.allow_rights'), said: word('right.allowed'), fields: [], after, send: () => api.post(at('/rights'), versioned({ rights: life.value.rights_beyond })) }),
        set_budget: () => ({
            title: word('right.budgetTitle', name.value), action: word('account.act.set_budget'), said: word('right.asked'), after,
            fields: [{ key: 'amount', type: 'number', label: `${word('right.amount')} (${life.value.budget.price?.currency ?? life.value.budget.in_force?.currency ?? 'USD'})`, required: true }, why()],
            send: (body) => api.post(at('/budget'), body),
        }),
        move_version: async () => {
            const newer = life.value.version.newer;
            const { data } = await api.get(at(`/versions/${newer}`));
            const list = (all) => all.join(locale.value === 'ar' ? '، ' : ', ');
            const tells = [
                data.differs.length === 0 ? word('right.noDifference') : tn('enterprise.center.right.places', data.differs.length, { n: formatNumber(data.differs.length, { locale: locale.value }) }),
                data.rights_more.length === 0 ? null : word('right.moreRights', { rights: list(data.rights_more) }),
                data.gone.length === 0 ? null : word('right.goes', { what: list(data.gone.map((key) => named(connector.value.datasets.find((one) => one.key === key) ?? { name: key }))) }),
            ].filter(Boolean);
            // One that would not read is said before anybody presses anything.
            if (!data.may_move) return { title: word('right.moveTitle', { n: newer }), tells: [...tells, word('right.cannotMove')] };

            return {
                title: word('right.moveTitle', { n: newer }), body: [word('right.moveSays'), ...tells].join(' '), action: word('account.act.move_version'), said: word('right.movedTo'), fields: [], after,
                send: () => api.put(at('/version'), versioned({ version: newer, digest: data.digest })),
            };
        },
        back_version: () => ({ title: word('right.backTitle'), about: account.value.name, note: life.value.version.before ? word('right.versionIs', { n: formatNumber(life.value.version.before, { locale: locale.value }) }) : null, action: word('account.act.back_version'), said: word('right.back'), fields: [], after, send: () => api.delete(at('/version'), versioned()) }),
        find_sources: () => ({ title: word('account.act.find_sources'), about: account.value.name, body: word('steps.looking'), action: word('steps.look'), fields: [], after, send: () => api.post(at('/sources')) }),
        activate: () => ({ title: word('steps.on'), about: account.value.name, body: word('steps.onSays'), action: word('steps.on'), said: word('steps.onDone'), fields: [], after, send: () => api.post(at('/activate'), versioned()) }),
        test: () => ({
            title: word('steps.tryIt'), body: word('steps.trying'), action: word('steps.tryIt'), said: t('enterprise.builder.preview.askedAccount'), after,
            fields: [
                ...((account.value.sources ?? []).filter(({ state }) => state === 'given').length > 1 ? [{ key: 'source_id', type: 'choice', label: word('steps.whichSource'), required: true, options: account.value.sources.filter(({ state }) => state === 'given').map((one) => ({ value: String(one.id), label: one.name })) }] : []),
                ...(connector.value.datasets.length > 1 ? [{ key: 'dataset', type: 'choice', label: word('steps.which'), options: connector.value.datasets.map((one) => ({ value: one.key, label: named(one) })) }] : []),
            ],
            held: { dataset: connector.value.datasets[0]?.key },
            send: (body) => api.post(at('/test'), body),
        }),
        stop: () => ({
            title: word('stops.stopTitle'), about: account.value.name, note: named(account.value.provider), body: word('stops.confirm'), action: word('stops.stop'), said: word('stops.stopped'), danger: true, after, fields: [why()],
            send: (body) => api.post('/reading-stops', { ...body, scope: 'account', account_id: account.value.id }),
        }),
    };
    const open = {
        take_diagnosis: () => download(async () => new Response(JSON.stringify(await api.post(at('/diagnosis/file'), { format: 'json' }), null, 2), { headers: { 'content-type': 'application/json' } }), `connector-${account.value.provider.key}-${account.value.id}.json`),
        renew: () => (connector.value.has_consent ? consent() : dialog.ask(FORMS.renew)),
    };

    const isOver = computed(() => ['disconnected', 'retired'].includes(account.value?.state));
    const may = computed(() => (account.value === null || life.value === null || connector.value === null ? [] : ORDER.filter((key) => (
        key === 'stop' ? account.value.state === 'active' && (account.value.may ?? []).includes('change') : key === 'renew' && connector.value.has_consent ? (account.value.may ?? []).includes('consent') && life.value.may.includes('renew')
            : (account.value.may ?? []).includes(key) || life.value.may.includes(key)
    ))));
    const acts = computed(() => may.value.map((key) => ({ key, label: key === 'activate' ? word('steps.on') : word(`account.act.${key}`), run: () => (open[key] ?? (() => dialog.ask(FORMS[key], key)))() })));

    return { acts, may, isOver, act: (key) => acts.value.find((one) => one.key === key)?.run() };
}
