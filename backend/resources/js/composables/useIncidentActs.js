/*
 * What somebody can do with an incident now: the steps that move it on (`main`), and the quiet ones beside its name. Which of them are theirs is
 * the server's answer.
 */
import { computed } from 'vue';
import { useGuardAct, usePeople } from './useGuardAct.js';
import { useI18n } from '../i18n/index.js';
import { VERDICTS } from '../lib/strategy/guard.js';
import { isLive } from '../lib/strategy/incidents.js';
import { sentenceOf } from '../lib/strategy/words.js';

/** `incident`: `() => the incident, or null while it is on its way`. */
export function useIncidentActs(incident) {
    const { t, locale } = useI18n();
    const { center, mayPrepare } = useGuardAct();
    const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
    const way = (key, values) => t(`strategy.guard.ways.${key}`, values);
    const people = usePeople(() => `/guard/incidents/${incident()?.id}/people`, () => mayPrepare.value && incident() !== null);
    const note = (required) => ({ key: 'note', type: 'long', label: word('note'), required });
    const verdict = computed(() => ({ key: 'verdict', type: 'choice', label: word('verdictField'), hint: word('verdictHint'), required: true, options: VERDICTS.map((value) => ({ value, label: t(`strategy.guard.verdicts.${value}`) })) }));

    const acts = computed(() => {
        const one = incident();
        if (!mayPrepare.value || !one) return [];
        const live = isLive(one);

        return [
            one.state === 'open' && { key: 'take', label: word('take'), main: true, said: word('taken') },
            live && { key: 'give', label: word('give'), said: word('given'), fields: [{ key: 'holder_id', type: 'choice', label: word('giveField'), hint: word('giveHint'), required: true, options: people.value }] },
            live && { key: 'snooze', label: word('snooze'), said: word('snoozed'), fields: [{ key: 'until', type: 'date', label: word('until'), hint: word('untilHint'), required: true }, note(false)] },
            live && { key: 'mute', label: word('mute'), body: word('muteBody'), said: word('muted'), fields: [note(true)] },
            !live && { key: 'wake', label: word('wake'), said: word('woken') },
            one.state !== 'closed' && { key: 'close', label: word('close'), said: word('closed'), fields: [verdict.value, note(true)] },
            !live && !one.verdict && { key: 'judge', label: word('judge'), main: true, said: word('judged'), fields: [verdict.value, note(false)] },
        ].filter(Boolean);
    });
    const act = (key, body) => center.post(`/guard/incidents/${incident().id}/${key === 'give' ? 'take' : key}`, body);

    /** A way that was not chosen yet: choosing it, or leaving the matter as it is. */
    const mayChoose = computed(() => mayPrepare.value && incident()?.state !== 'closed');
    function choosing(one) {
        if (!mayChoose.value || one.state !== 'offered') return [];
        const because = { key: 'because', type: 'long', label: way('because'), required: true };
        if (one.weight === 'nothing') return [{ key: 'choose', label: way('leave'), body: way('leaveBody'), said: way('left'), fields: [because] }];

        return [{
            key: 'choose', label: way('choose'), title: way('chooseTitle', { name: sentenceOf(one.name, locale.value) }), body: way(one.needs_approval ? 'chooseMaterial' : 'chooseLight'), action: way('choose'), said: way('chosen'),
            fields: [because, { key: 'holder_id', type: 'choice', label: way('holder'), hint: way('holderHint'), options: people.value }, { key: 'due_on', type: 'date', label: way('due'), hint: way('dueHint') }],
        }];
    }
    const choose = (one) => (key, body) => center.post(`/guard/remedies/${one.id}/${key}`, body);

    return { acts, act, choosing, choose, mayChoose, mayPrepare, center };
}
