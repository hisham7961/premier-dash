/*
 * What the control tower counted in the registers, worded a row each: open work, open cases, the
 * papers that run out and the changes in official texts.
 */
import { asWritten, inLocale, saidIn } from './bilingual.js';
import { formatDate, formatList } from './format.js';
import { howFar, inOneLine, said } from './legalDuty.js';
import { howItDiffers } from './legalSources.js';

const named = (thing, locale) => asWritten(inLocale(thing, 'name', locale) ?? '');

export const workRows = (rows, { t, locale }) => (rows ?? []).map((task) => ({
    key: task.id,
    name: task.is_title_withheld ? t('legal.calendar.withheld') : said(task.title, locale),
    to: task.link,
    about: [
        inOneLine([said(task.what, locale), named(task.company, locale)], locale),
        inOneLine([
            task.holder ? asWritten(task.holder) : t('legal.tower.nobodyDoesIt'),
            task.on && t('legal.tower.wantedBy', { date: formatDate(task.on, locale) }),
        ], locale),
    ],
    // Why it is stopped, in the words of whoever stopped it.
    quote: task.because,
    state: said(task.state, locale),
    tone: task.state.code === 'blocked' ? 'warning' : 'neutral',
}));

export const caseRows = (rows, { t, locale }) => (rows ?? []).map((one) => ({
    key: one.id,
    name: `${t(`legal.risk.caseType.${one.type}`)}: ${t(`legal.risk.caseStage.${one.stage}`)}`,
    to: one.link,
    about: [
        inOneLine([named(one.company, locale), named(one.place, locale)], locale),
        one.next_on === null
            ? t('legal.tower.noNextDate')
            : { text: t(one.next_is === 'hearing' ? 'legal.tower.nextHearing' : 'legal.tower.nextAnswer', { date: formatDate(one.next_on, locale) }), tone: one.is_late ? 'danger' : undefined },
    ],
    amounts: one.exposure ?? [],
}));

const ENDS = { expired: 'ranOutOn', due: 'runsOutOn', later: 'runsOutOn' };

export const paperRows = (rows, { t, tn, locale }) => (rows ?? []).map((paper) => ({
    key: `${paper.kind}-${paper.id}`,
    name: inLocale(paper, 'label', locale) ?? t(`legal.tower.paperKind.${paper.kind}`),
    to: paper.link,
    about: [
        inOneLine([named(paper.company, locale), named(paper.authority, locale), named(paper.place, locale), paper.number && asWritten(paper.number)], locale),
        paper.expires_on === null ? t('legal.tower.noEndDate') : {
            text: inOneLine([t(`legal.tower.${ENDS[paper.state]}`, { date: formatDate(paper.expires_on, locale) }), howFar(paper.days_left, { t, tn })], locale),
            tone: paper.state === 'expired' ? 'danger' : undefined,
        },
        // Whether a paper backs it is itself withheld from whoever may not read papers.
        saidIn(paper.withheld_because, locale),
        paper.evidence.state === 'none' && t('legal.tower.noPaper'),
        paper.evidence.state === 'withheld' && inLocale(paper.evidence, 'note', locale),
    ],
    paper: paper.evidence.link ?? null,
}));

export const changeRows = (rows, { t, tn, locale }) => (rows ?? []).map((change) => ({
    key: change.id,
    name: inLocale(change.source, 'name', locale),
    to: change.link,
    about: [
        inOneLine([
            t('legal.tower.changeFound', { date: formatDate(change.found_on, locale) }),
            change.difference && howItDiffers(change.difference, { t, tn, locale }),
            change.takes_effect_on && t('legal.tower.changeTakesEffect', { date: formatDate(change.takes_effect_on, locale) }),
        ], locale),
        said(change.kind, locale),
        said(change.impact, locale),
        change.companies.length > 0 && t('legal.tower.changeConcerns', { names: formatList(change.companies.map((company) => named(company, locale)), locale) }),
    ],
    source: change.source_link,
}));
