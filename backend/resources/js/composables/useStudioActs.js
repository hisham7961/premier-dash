/*
 * What moves a version or its employee on: handed in for its tests, to the review, approved, put to work, refused,
 * dropped. Each says first what follows from it. The server decides again, with the rights of now.
 */
import { asWritten, inLocale } from '../lib/bilingual.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

/** @param {() => unknown} after reads what stands again, also where somebody else moved it first */
export function useStudioActs(after) {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    const dialog = useDialog(after);
    const word = (key, values) => t(`workforce.studio.acts.${key}`, values);
    const nameOf = (employee) => asWritten(inLocale(employee, 'name', locale.value));

    /** What was read is no more what stands: it is read again behind the dialog. */
    const reading = (send) => async (body) => {
        try {
            return await send(body);
        } catch (error) {
            if ((error.payload?.problems ?? []).some((one) => ['changed_meanwhile', 'no_such_move', 'version_is_another'].includes(one))) after();
            throw error;
        }
    };

    /**
     * @param {{to: string, of: string}} next `next` of a builder or of a row of the studio, or another move
     * @param {{employee: object, version: object}} whose
     */
    function move({ to, of }, { employee, version }) {
        const seen = { lock_version: employee.lock_version };
        const send = {
            employee: (body) => office.post(`/deployments/${employee.id}/moves`, { to, ...seen, ...body }),
            version: (body) => (to === 'approved'
                ? office.post(`/versions/${version.id}/approve`, { digest: version.digest, ...seen })
                : office.post(`/versions/${version.id}/moves`, { to, ...seen, ...body })),
        }[of];
        const name = nameOf(employee);

        return dialog.ask({
            title: word(`${to}.title`, { name }), body: word(`${to}.body`), action: word(`${to}.act`), said: word(`${to}.done`, { name }), danger: to === 'refused',
            fields: to === 'refused' ? [{ key: 'reason', type: 'long', label: word('reason'), hint: word('reasonHint'), required: true }] : [],
            send: reading(send),
        }, `${to} ${employee.id}`);
    }

    /** A later version that was only begun. The first goes with its employee. */
    const discard = ({ employee, version }, gone) => dialog.ask({
        title: word('discard.title', { n: version.number }), body: word('discard.body'), action: word('discard.act'), said: word('discard.done'), danger: true,
        send: reading(() => office.delete(`/versions/${version.id}`, { lock_version: employee.lock_version })), after: gone,
    }, 'discard');

    /** What was refused is mended in the version after it, which begins with the same words. */
    const goOnFrom = ({ employee, version }, made) => dialog.ask({
        title: word('next_version.title', { name: nameOf(employee) }), body: word('next_version.body', { n: version.number }), action: word('next_version.act'), said: word('next_version.done'),
        send: reading(() => office.post(`/deployments/${employee.id}/versions`, { lock_version: employee.lock_version, terms: {} })), after: made,
    }, 'next_version');

    return { dialog, move, discard, goOnFrom };
}
