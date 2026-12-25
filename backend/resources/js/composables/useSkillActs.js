/*
 * What whoever governs does with a skill: putting versions on once they were read, and turning one off.
 * Both hold for every office, so both are said to do so before they are done.
 */
import { asWritten, inLocale } from '../lib/bilingual.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

/** @param {() => unknown} after reads what stands again */
export function useSkillActs(after) {
    const { t, tn, locale } = useI18n();
    const center = useWorkforceApi('center');
    const dialog = useDialog(after);
    const word = (key, values) => t(`workforce.skills.acts.${key}`, values);
    const nameOf = (skill) => asWritten(inLocale(skill, 'name', locale.value));

    /** @param {object[]} skills each in the version and the state that were read: another one that came meanwhile is refused */
    const putOn = (skills) => dialog.ask({
        title: skills.length === 1 ? word('putOnOne', { skill: nameOf(skills[0]) }) : tn('workforce.skills.acts.putOnSeveral', skills.length),
        body: word('putOnBody'), action: word('putOn'), said: word('isOn'),
        fields: [{ key: 'note', type: 'long', label: word('note'), hint: word('noteHint'), required: true }],
        send: async ({ note }) => {
            try {
                return await center.post('/skills/reviews', { skills: skills.map(({ key, version, seen }) => ({ key, version, ...(seen ? { seen } : {}) })), note });
            } catch (error) {
                // Another version, or what somebody decided meanwhile, is another thing to read: the list behind the form shows it.
                if ((error.payload?.problems ?? []).some((one) => /^another_(version|state)/.test(one))) after();
                throw error;
            }
        },
    });

    const turnOff = (skill) => dialog.ask({
        title: word('turnOffOne', { skill: nameOf(skill) }), body: word('turnOffBody'), action: word('turnOff'), danger: true, said: word('isOff'),
        fields: [{ key: 'reason', type: 'long', label: word('reason'), hint: word('reasonHint'), required: true }],
        send: ({ reason }) => center.post(`/skills/${skill.key}/off`, { reason }),
    });

    return { dialog, putOn, turnOff };
}
