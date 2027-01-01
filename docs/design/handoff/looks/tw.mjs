// Supply rules of a company with three stores of two names, two of them alike: `look.mjs OUT 'sr|/enterprise/supply/rules?entity=1|en-light-1440,ar-light-390||tw.mjs?two'`.
const word = (value, text, text_ar) => ({ value, title: { key: `enterprise_supply.rules.states.${value}`, text, text_ar } });
export const answers = () => [[/\/supply-rules(\?|$)/, (url, answer) => {
    const { meta } = answer, kind = meta.kinds.find(({ value }) => value === 'store') ?? meta.kinds[0];
    const stores = [{ value: 'w1', title: 'Main Warehouse' }, { value: 'w2', title: 'Main Warehouse' }, { value: 'w3', title: 'Coast Store' }];
    const rule = (id, store, is) => ({ id, version: 1, state: word('holds', 'Holds', 'سارٍ'), kind, bill: null, consignment: null, by: null, shares: [], store, says: [{ ...meta.of_a_store[0], is }], why: 'Counted by hand in October.', approval_id: null, proposed_by: 'Sara Otaibi', proposed_at: '2026-11-02T08:00:00Z', decided_by: null, decided_at: null, ended_by: null, ended_at: null });
    return { data: [rule(1, stores[1], '1200'), rule(2, stores[2], '300'), { ...rule(3, stores[0], '900'), state: word('ended', 'Ended', 'انتهت'), ended_by: 'Sara Otaibi', ended_at: '2026-12-01T08:00:00Z' }], meta: { ...meta, stores } };
}]];
