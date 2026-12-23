/*
 * Asking for a report on a group: what kind, of which companies, over which days. It is worked out in
 * the background, so the reader is taken to its page, which says how far it is.
 */
import { useRouter } from 'vue-router';
import { consolidation as api } from '../api/endpoints.js';
import { accountsBehind, choicesOf, companyOptions, monthsThatAreOver } from '../lib/consolidation.js';
import { useDialog } from './useDialog.js';
import { useGroup } from './useGroup.js';
import { useI18n } from '../i18n/index.js';

/** Each reach that is of something less than the whole group, and the box that says of what. */
const NAMED = { company: 'one_company', companies: 'some_companies', connection: 'one_account', connections: 'some_accounts' };

export function useReportAsking() {
    const { t, locale } = useI18n();
    const { id, group, reload } = useGroup();
    const router = useRouter();
    const dialog = useDialog();
    const word = (key) => t(`consolidation.ask.${key}`);

    async function describe() {
        const { data: options } = await api.options();
        const { companies, holds_all: holdsAll, can_be_asked: canBeAsked } = group.value;
        const accounts = accountsBehind(companies);
        const several = companies.length > 1;
        const reaches = [
            ...(holdsAll ? ['group'] : []),
            'company',
            ...(several ? ['companies'] : []),
            ...(accounts.length > 1 ? ['connection'] : []),
            ...(accounts.length > 2 ? ['connections'] : []),
        ];
        const isFormalReady = Boolean(canBeAsked.formal?.ready);
        const isCombined = ({ kind }) => kind !== 'formal';
        const asks = (reach) => (values) => isCombined(values) && values.reach === reach;
        const company = companyOptions(companies, t);

        return {
            title: word('title'),
            action: word('action'),
            body: isFormalReady ? word('body') : word('bodyCombined'),
            held: { kind: 'combined', reach: holdsAll ? 'group' : several ? 'companies' : 'company', some_companies: holdsAll ? [] : companies.map((one) => one.id), ...monthsThatAreOver() },
            fields: [
                ...(isFormalReady ? [{ key: 'kind', type: 'choice', label: word('kind'), required: true, options: choicesOf(options.kinds, locale.value) }] : []),
                { key: 'reach', type: 'choice', label: word('reach'), required: true, options: choicesOf(options.reaches.filter(({ code }) => reaches.includes(code)), locale.value), when: isCombined },
                { key: 'one_company', type: 'choice', label: word('company'), required: true, options: company, when: asks('company') },
                { key: 'some_companies', type: 'several', label: word('companies'), required: true, options: company, when: asks('companies') },
                { key: 'one_account', type: 'choice', label: word('account'), required: true, options: accounts, when: asks('connection') },
                { key: 'some_accounts', type: 'several', label: word('accounts'), required: true, options: accounts, when: asks('connections') },
                { key: 'from', type: 'date', label: word('from'), required: true },
                { key: 'to', type: 'date', label: word('to'), required: true, hint: word('toHint') },
            ],
            said: word('said'),
            send({ kind = 'combined', reach = 'group', from, to, ...chosen }) {
                const picked = chosen[NAMED[reach]];

                return api.ask(id.value, {
                    kind, from, to,
                    reach: kind === 'formal' ? 'group' : reach,
                    ...(kind !== 'formal' && picked !== undefined ? { ids: [picked].flat().map(Number) } : {}),
                });
            },
            after({ data }) {
                reload();
                router.push({ name: 'consolidation.report', params: { group: id.value, report: data.id } });
            },
        };
    }

    return { dialog, askForReport: () => dialog.ask(describe, 'report') };
}
