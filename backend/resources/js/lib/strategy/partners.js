/*
 * What the list of possible partners and the page of one of them read alike: what it could be for the company, how it stands on the way
 * from making a thing to selling it, and what may be decided about it.
 */
import { formatFacts, formatList } from '../format.js';
import { inLocale } from '../bilingual.js';
import { labelOf } from './markets.js';

/** From who makes a thing to who sells it, and last whoever does several of these with the company. */
const WAY = ['manufacturer', 'supplier', 'distributor', 'reseller', 'marketplace', 'partner'];

/** The roles by their place on the way. One the server adds comes after those that are known here. */
export const alongTheWay = (roles) => [...roles].sort((one, other) => (WAY.indexOf(one.value) + 1 || 99) - (WAY.indexOf(other.value) + 1 || 99));

/** What it could be. That it is a competitor as well is no role it could take, and is said apart. */
export const rolesOf = (one) => alongTheWay(one.roles.filter(({ value }) => value !== 'competitor'));

/** Still on the list: not left out, and not found to be somebody else. */
export const isStillMeant = ({ state }) => !['excluded', 'rejected'].includes(state.value);

/** What it could be and where it works, in one line. */
export const inShort = (one, locale) => formatFacts([
    formatList(rolesOf(one).map((role) => labelOf(role, locale)), locale),
    one.markets.length > 0 ? formatList(one.markets.map((place) => inLocale(place, 'name', locale)), locale) : null,
].filter(Boolean), locale);

/** What may be decided, as `DecisionBar` takes it. */
export function decisionsOn(one, { t, locale }) {
    const word = (key, values) => t(`strategy.markets.partner.${key}`, values);
    const name = inLocale(one, 'name', locale);

    return [
        ...(one.state.value !== 'confirmed' ? [{ key: 'confirm', label: word('confirm'), title: word('confirmTitle', { name }), body: word('confirmBody'), main: true, said: word('isConfirmed') }] : []),
        ...(one.state.value !== 'rejected' ? [{ key: 'reject', label: word('reject'), title: word('rejectTitle', { name }), reason: true, said: word('isRejected') }] : []),
        ...(one.state.value !== 'excluded' ? [{ key: 'exclude', label: word('exclude'), title: word('excludeTitle', { name }), body: word('excludeBody'), reason: true, danger: true, said: word('isExcluded') }] : []),
    ];
}

/** The body of a decision as the server takes it. */
export const decisionBody = (key, { reason } = {}) => ({ decision: key, ...(reason ? { because: reason } : {}) });
