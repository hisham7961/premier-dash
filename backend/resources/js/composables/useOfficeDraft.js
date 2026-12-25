/*
 * The draft of whoever arranges an office, kept by itself: a moment after the last change the whole layout goes to the
 * server, one after the other, and what comes back holds. What the server would not take, or did not hear, is said and is
 * still there; nothing of it is lost by a page that says it was kept.
 */
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { NOT_KEPT, asSent } from '../lib/workforce/arrange.js';
import { refusalsOf } from '../lib/refusals.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

const REST = 700;

/** @param {(layout: object) => void} onKept the layout as the server holds it, where nothing was changed meanwhile */
export function useOfficeDraft(onKept = () => {}) {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    /** As the server told it last: `{ layout, lock_version, from, problems, would, published_since, updated_at }`. */
    const draft = shallowRef(null);
    /** `none | kept | changed | saving | offline | refused | elsewhere | gone | closed`. */
    const state = ref('none');
    const refusals = ref([]);
    let waiting = null;
    let under = null;
    let timer = null;
    let isGone = false;

    const holds = (answer) => { draft.value = answer; state.value = 'kept'; refusals.value = []; };

    /** The draft is not the one that stands here: nothing more is written into it until it is loaded again. */
    function isOver(error) {
        const problems = error?.payload?.problems ?? [];
        const now = problems.includes('changed_meanwhile') ? 'elsewhere' : problems.includes('draft_is_gone') ? 'gone' : [403, 404].includes(error?.status) ? 'closed' : null;
        if (now !== null) state.value = now;

        return now !== null;
    }
    const orOver = (error) => { isOver(error); throw error; };

    async function send() {
        clearTimeout(timer);
        if (waiting === null) return;
        const layout = waiting;
        waiting = null;
        state.value = 'saving';
        try {
            const { data } = await office.put('/layout/draft', { lock_version: draft.value.lock_version, layout: asSent(layout) });
            draft.value = data;
            refusals.value = [];
            if (waiting !== null) return void await send();
            state.value = 'kept';
            if (!isGone) onKept(data.layout);
        } catch (error) {
            refusals.value = refusalsOf(error, t, locale.value);
            if (isOver(error)) waiting = null;
            else if (error?.status === 422) state.value = 'refused';
            else { waiting ??= layout; state.value = 'offline'; }
        }
    }
    /** Everything that was changed is on its way or there. One request at a time, so that none overtakes another. */
    const flush = () => (under ??= send().finally(() => { under = null; }));

    function changed(layout) {
        if (['elsewhere', 'gone', 'closed', 'none'].includes(state.value)) return;
        waiting = layout;
        if (under === null) state.value = 'changed';
        clearTimeout(timer);
        timer = setTimeout(async () => { await under; await flush(); }, REST);
        timer?.unref?.();
    }

    const read = async () => { waiting = null; const { data } = await office.get('/layout/draft'); if (!isGone) holds(data); return data; };
    const begin = async (from = null) => { const { data } = await office.post('/layout/draft', from === null ? {} : { from }); if (!isGone) holds(data); return data; };
    async function drop() {
        clearTimeout(timer);
        await under;
        const answer = await office.delete('/layout/draft', { lock_version: draft.value.lock_version }).catch((error) => {
            // It is still there, and so is what was not kept of it.
            if (!isOver(error) && waiting !== null) changed(waiting);
            throw error;
        });
        waiting = null;
        state.value = 'none';

        return answer;
    }

    /** `seen`: the newest version whoever publishes has looked at. */
    async function publish({ seen, note }) {
        await under;
        await flush();
        const { data } = await office.post('/layout/draft/publish', { lock_version: draft.value.lock_version, seen, note: note || null }).catch(orOver);
        state.value = 'none';

        return data;
    }

    const again = () => { if (waiting !== null) flush(); };
    onMounted(() => window.addEventListener('online', again));
    onBeforeUnmount(() => {
        window.removeEventListener('online', again);
        // What was changed in the last moment is still sent, after what is under way: the page is gone, the draft is not.
        isGone = true;
        clearTimeout(timer);
        flush();
    });

    return { draft, state, refusals, isUnkept: computed(() => NOT_KEPT.includes(state.value)), hold: holds, changed, flush: async () => { await under; await flush(); }, again, read, begin, drop, publish };
}
