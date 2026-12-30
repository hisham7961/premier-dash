/*
 * What the monitoring page says of a look, from what the server sends.
 */
import { asWritten } from './bilingual.js';
import { formatNumber } from './format.js';
import { said } from './legalDuty.js';

/** What the center does over and over that is not one of the subjects it watches. */
export const PASSES = ['re_evaluation', 'look_back', 'standing_task'];

export const LOOK_TONES = { running: 'info', finished: 'positive', failed: 'danger', refused: 'warning' };

/** Ended before it could answer for anything. */
export const isUnfinished = (look) => look !== null && ['failed', 'refused'].includes(look.state.code);

/** What a look had to leave out: companies it was not let into, and what could not be read in the rest. */
export const gapsOf = (look) => [...look.left_out, ...look.not_looked];

/** What the last looks came to. */
export function summed(rows) {
    const looks = rows.map(({ last }) => last).filter(Boolean);

    return {
        found: looks.filter(({ found }) => found > 0).length,
        unfinished: looks.filter(isUnfinished).length,
        blind: looks.filter((look) => !isUnfinished(look) && gapsOf(look).length > 0).length,
        never: rows.length - looks.length,
    };
}

/** Whether every finding of these looks was found for the first time: it is said once then, and not at the end of each line. */
export function allFresh(rows) {
    const findings = rows.flatMap(({ last }) => last?.findings ?? []);

    return findings.length > 2 && findings.every(({ how_many: n, how_many_new: fresh }) => n > 0 && fresh === n);
}

/** "Confirmed orders with no invoice: 145, 3 of them new". `freshSaid` where the page says of all of them that they are new. */
export function findingLine({ what, how_many: n, how_many_new: fresh }, { t, locale, freshSaid = false }) {
    const words = fresh === 0 || freshSaid ? 'finding' : fresh === n ? 'findingAllNew' : 'findingNew';

    return t(`legal.monitoring.${words}`, { what: said(what, locale), n: formatNumber(n, { locale }), new: formatNumber(fresh, { locale }) });
}

/** What is said of each record of a finding, where the server says more of one than that it was found. */
export const saidOfEach = (finding, locale) => (finding.said ?? []).map((one) => said(one, locale));

/** What was left out and why, with whose it was. */
export function gapLine({ why, company, is_company_withheld: hidden }, { t, locale }) {
    if (company === null && !hidden) return said(why, locale);

    return t('legal.monitoring.missedIn', { company: hidden ? t('legal.monitoring.hiddenCompany') : asWritten(company.name), why: said(why, locale) });
}

/** Whether what came of it is one sentence and not a list: it found nothing, or it is a look back. */
export const isOneSentence = (look) => look.state.code === 'finished' && (look.found === 0 || look.subject.code === 'look_back');

/** That sentence. */
export function emptyHanded(look, { t, tn }) {
    if (look.subject.code === 're_evaluation') {
        return look.touched.length > 0 ? tn('legal.monitoring.moved', look.touched.length) : t('legal.monitoring.nothingMoved');
    }

    if (look.subject.code === 'look_back') {
        return look.found > 0 ? tn('legal.monitoring.placed', look.found) : t('legal.monitoring.nothingPlaced');
    }

    return t('legal.monitoring.nothing');
}
