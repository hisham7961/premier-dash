/* What a person decides about money that does not agree. Each is a form with a reason, and says what it does and what it does not. */
import { inOneLine } from '../lib/bilingual.js';
import { bothOf } from '../lib/enterprise/money.js';
import { sentenceOf } from '../lib/strategy/words.js';
import { useDialog } from './useDialog.js';
import { useEnterpriseApi } from './useEnterpriseView.js';
import { useI18n } from '../i18n/index.js';

export function useMoneyActs(after) {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.ties.${key}`, values);
    const api = useEnterpriseApi();
    const dialog = useDialog(after);
    const why = { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true };
    const ask = (key, address, body = {}, more = {}) => dialog.ask({ title: word(`${key}.title`), action: word(`${key}.act`), body: word(`${key}.means`), said: word('kept'), fields: [why], send: (typed) => api.post(address, { ...body, ...typed }), ...more });
    const end = ({ kind, origin, key }) => ({ kind: kind.key, origin, key });
    const answer = (request, key, how, field) => dialog.ask({
        title: word(`${key}.title`), action: word(`${key}.act`), body: word(`${key}.means`), said: word('kept'), about: inOneLine([request.what, request.about].filter(Boolean).map(({ title }) => sentenceOf(title, locale.value)), locale.value), fields: [field],
        send: ({ note }) => api.post(`/cases/requests/${request.id}/${how}`, { seen_digest: request.digest, ...(note ? { note } : {}) }),
    });

    return {
        dialog,
        accept: (one) => ask('accept', `/cases/${one.id}/accept`, { lock_version: one.lock_version }, { about: one.about.key ? bothOf([one.about], locale.value) : null }),
        confirm: (tie) => ask('confirm', `/money/ties/${tie.id}/confirm`, {}, { about: bothOf([tie.from, tie.to], locale.value) }),
        undo: (tie) => ask('undo', `/money/ties/${tie.id}/undo`, {}, { about: bothOf([tie.from, tie.to], locale.value) }),
        /** @param {{ end: 'from'|'to' }} choice the other side, and which end of the way it is */
        tie: (side, choice) => ask('tie', '/money/ties', choice.end === 'to' ? { from: end(side), to: end(choice) } : { from: end(choice), to: end(side) }, { about: bothOf([side, choice], locale.value) }),
        approve: (request) => answer(request, 'approve', 'approve', { key: 'note', type: 'long', label: word('note'), wide: true }),
        refuse: (request) => answer(request, 'refuse', 'refuse', { key: 'note', type: 'long', label: word('note'), required: true, wide: true }),
        propose: (rule) => dialog.ask({
            title: sentenceOf(rule.title, locale.value), action: word('propose.act'), body: word(rule.key === 'by_hand' ? 'propose.alone' : 'propose.means'), said: word('asked'),
            held: { amount: rule.now?.amount?.value ?? '', currency: rule.now?.amount?.currency ?? 'KWD', percent: rule.now?.percent ?? '' },
            fields: [{ key: 'amount', type: 'money', currency: 'currency', label: word('upTo'), required: true }, ...(rule.key === 'by_hand' ? [] : [{ key: 'percent', type: 'percent', label: word('orShare') }]), why],
            send: ({ percent, ...typed }) => api.post('/cases/tolerances', { ...typed, kind: rule.key, ...(percent ? { percent } : {}) }),
        }),
    };
}
