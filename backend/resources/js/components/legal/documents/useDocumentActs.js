/*
 * One act on one paper, from whichever part of the page asks for it.
 *
 * The server answers an act with the paper as it now stands, and the page draws that answer. An act
 * that answers with something else, such as the obligation it made, leaves the paper to be read again.
 */
import { computed } from 'vue';
import { legal as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';

/** @param {{document: object}} props  @param {(event: 'changed', paper: object|null) => void} emit */
export function useDocumentActs(props, emit) {
    const auth = useAuthStore();
    const { busy, refusals, error, run, forget } = useAct();

    const here = () => [props.document.legal_entity_id, props.document.id];
    const answered = ({ data }) => emit('changed', Array.isArray(data?.version_chain) ? data : null);

    return {
        busy,
        refusals,
        error,
        forget,
        act: (name, payload) => run(async () => answered(await api.actOnDocument(...here(), name, payload))),
        edit: (changes) => run(async () => answered(await api.editDocument(...here(), changes))),
        unlink: (link) => run(async () => answered(await api.unlinkDocument(...here(), link))),
        /** What this reader may do to a paper: file it, decide how long it stays, make a duty of it. */
        mayFile: computed(() => auth.can('legal.manage_documents')),
        mayKeep: computed(() => auth.can('legal.manage_settings')),
        mayOblige: computed(() => auth.can('legal.manage_obligations')),
    };
}
