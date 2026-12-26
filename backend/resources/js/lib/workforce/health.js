/*
 * What of the health of the running wants a look, in the order of what holds up most. What the server says in words
 * is told in them; the rest are the things that are so by its own marks: a look that is late, a run without its
 * worker, a skill left in peace. Nothing is measured here.
 */
import { asWritten, saidIn } from '../bilingual.js';
import { formatDateTime, formatNumber } from '../format.js';

/** @returns {{ key: string, text: string, to: string|null }[]} */
export function troubleIn(now, { t, tn }, locale) {
    const say = (key, words) => t(`workforce.ops.health.${key}`, words);
    const late = now.looks.filter((one) => one.late);
    const said = [];
    const add = (key, text, to = null) => said.push({ key, text, to });

    if (late.length > 0) {
        const last = late.map((one) => one.last).filter(Boolean).sort()[0];
        add('looks', last ? say('look.late', { when: formatDateTime(last, locale) }) : say('look.never'));
    }
    if (now.queue?.why) add('queue', say('queue'));
    if (now.runs.without_a_worker > 0) add('without', tn('workforce.ops.health.without', now.runs.without_a_worker));
    for (const one of now.alarms ?? []) add(`alarm ${one.key} ${one.of ?? ''}`, saidIn(one.words, locale), one.of ? `/workforce/employees/${one.of}` : null);
    // Where the office has said it as an alarm already, it is not told twice.
    if (now.models.state === 'open' && !(now.alarms ?? []).some(({ key }) => key === 'models')) add('models', say('model'));
    for (const one of now.left_in_peace) add(`rests ${one.skill}`, say('resting', { name: asWritten(saidIn(one.names, locale) ?? say('otherTool')), when: formatDateTime(one.until, locale) }));
    if (now.schedules.missed > 0) add('missed', tn('workforce.ops.health.missed', now.schedules.missed), now.offices ? null : '/workforce/tower/schedules.missed');

    return said;
}

/** So long, in the words of a person: seconds up to two minutes, minutes after that. */
export const soLong = (seconds, tn) => (seconds === 0 ? tn('workforce.ops.health.underASecond', 0) : seconds < 120 ? tn('workforce.ops.health.seconds', seconds) : tn('workforce.ops.health.minutes', Math.round(seconds / 60)));

/** What a use of a skill takes. */
export const tookSo = (ms, t, tn, locale) => (ms === null ? null : ms < 1000 ? t('workforce.ops.health.ms', { n: formatNumber(ms, { locale }) }) : soLong(Math.round(ms / 1000), tn));

/** Whether the AI models answer, in a sentence. */
export const modelSays = ({ state, failures }, t, tn) => (state === 'failing' ? tn('workforce.ops.tower.model.failing', failures) : t(`workforce.ops.tower.model.${['closed', 'open', 'off'].includes(state) ? state : 'unknown'}`));
