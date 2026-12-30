/* An amount as a person types it, from the least to the most, and as the server takes it. An empty cost stays unknown. */
import { useI18n } from '../../../i18n/index.js';

export function useWorth() {
    const { t } = useI18n();
    const word = (key) => t(`enterprise.assure.${key}`);

    /**
     * @param {string|null} currency the one of the company: it waits behind a line that names it, and nobody has to choose it
     * @param {(values: object) => boolean} [when] where the amount is asked for only sometimes
     */
    const fields = (currency, when) => [
        { key: 'worth.from', type: 'number', label: word('least'), hint: word('leastHint'), required: true, when }, { key: 'worth.to', type: 'number', label: word('most'), required: true, when },
        { key: 'worth.cost', type: 'number', label: word('cost'), hint: word('costHint'), when }, { key: 'worth.currency', type: 'text', label: word('currency'), required: true, rest: Boolean(currency), start: currency, when },
    ];
    /** What stood before is a beginning, and somebody changes it. */
    const held = (value, currency) => ({ 'worth.from': value?.from ?? '', 'worth.to': value?.to ?? '', 'worth.cost': value?.cost_said ?? '', 'worth.currency': currency });
    /** `worth.from` as `worth: { from }`, without a part that is empty. */
    const sent = (body) => {
        const [plain, worth] = [{}, {}];

        for (const [key, value] of Object.entries(body)) {
            if (key.startsWith('worth.')) worth[key.slice(6)] = value === '' ? null : value;
            else plain[key] = value;
        }

        return Object.keys(worth).length === 0 ? plain : { ...plain, worth };
    };

    return { fields, held, sent };
}
