/*
 * The addresses at which providers leave messages, and what can be done with one: made, given its secret, paused, opened
 * again and closed. `made` is what is shown once and held nowhere: gone as soon as its window is closed.
 */
import { ref } from 'vue';
import { useDialog } from './useDialog.js';
import { useEnterpriseApi } from './useEnterpriseView.js';
import { useI18n } from '../i18n/index.js';

const HOW = { pause: 'paused', open: 'open', close: 'closed' };
const DONE = { pause: 'paused', open: 'opened', close: 'closed' };

export function useDoors(after) {
    const { t } = useI18n();
    const word = (key, values) => t(`enterprise.hub.messages.${key}`, values);
    const api = useEnterpriseApi();
    const dialog = useDialog(after);
    const made = ref(null);
    /** Whose address the window shows that opens after. */
    let name = null;
    const show = ({ data }) => { if (data.address || data.secret) made.value = { ...data, of: name }; after(); };

    const make = ({ source }) => { name = source.name; return dialog.ask({ title: word('makeTitle', { source: source.name }), action: word('make'), body: word('makeMeans'), said: null, send: () => api.post(`/sources/${source.id}/hook`), after: show }, `make-${source.id}`); };

    /** The first secret of an address and every later one: only a later one says what becomes of the one before. */
    const secret = ({ source, hook, secret_by: by }) => {
        const isFirst = hook.state.code === 'waits';
        name = source.name;

        return dialog.ask({
            title: word(isFirst ? 'secretFirstTitle' : 'secretTitle', { source: source.name }), action: word(isFirst ? 'secretFirst' : 'secret'), body: isFirst ? null : word('secretMeans'), said: word('secretDone'), held: { known: false },
            fields: [
                ...(by === 'theirs' ? [{ key: 'secret', type: 'password', autocomplete: 'off', required: true, label: word('secretGiven'), hint: word('secretGivenHint'), wide: true }] : []),
                ...(isFirst ? [] : [{ key: 'known', type: 'yes_no', required: true, label: word('known'), hint: word('knownHint') }]),
            ],
            send: (body) => api.put(`/hooks/${hook.id}/secret`, { secret: body.secret ?? null, is_known_to_others: [true, 'true', 'yes', 1, '1'].includes(body.known), lock_version: hook.lock_version }), after: show,
        });
    };

    const move = ({ source, hook }, act) => dialog.ask({
        title: `${word(act)}: ${source.name}`, action: word(act), body: act === 'open' ? null : word(`${act}Means`), danger: act === 'close', said: word(DONE[act]),
        send: () => api.put(`/hooks/${hook.id}/state`, { state: HOW[act], lock_version: hook.lock_version }),
    });

    /** What this reader can do with one, as the server allows it: the first stands in sight, the others behind More. */
    const actsOf = (door) => [
        ...(door.may.includes('make') ? [{ key: 'make', label: word('make'), title: word('makeTitle', { source: door.source.name }), run: () => make(door) }] : []),
        ...(door.hook?.may.includes('secret') ? [{ key: 'secret', label: word(door.hook.state.code === 'waits' ? 'secretFirst' : 'secret'), title: word(door.hook.state.code === 'waits' ? 'secretFirstTitle' : 'secretTitle', { source: door.source.name }), run: () => secret(door) }] : []),
        ...['open', 'pause', 'close'].filter((act) => door.hook?.may.includes(act)).map((act) => ({ key: act, label: word(act), title: `${word(act)}: ${door.source.name}`, run: () => move(door, act) })),
    ];

    return { dialog, made, actsOf };
}
