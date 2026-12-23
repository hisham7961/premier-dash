/*
 * One act on one letter, from whichever part of the page asks for it.
 *
 * Nearly every act answers with a letter as it now stands: this one, or the reply the act opened.
 * One that answers with something else leaves the letter to be read again.
 */
import { computed } from 'vue';
import { legal as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';

/** @param {{letter: object}} props  @param {(event: 'changed', letter: object|null) => void} emit */
export function useLetterActs(props, emit) {
    const auth = useAuthStore();
    const { busy, refusals, error, run, forget } = useAct();

    const here = () => [props.letter.legal_entity_id, props.letter.id];
    const answered = (answer) => emit('changed', Array.isArray(answer?.data?.timeline) ? answer.data : null);
    const doing = (request) => run(async () => answered(await request()));

    return {
        busy,
        refusals,
        error,
        forget,
        here,
        answered,
        run: doing,
        act: (name, payload) => doing(() => api.actOnLetter(...here(), name, payload)),
        /** What this reader may do to a letter: work on its file, or give somebody work about it. */
        mayFile: computed(() => auth.can('legal.manage_documents') && props.letter.may_be_written !== false),
        mayOblige: computed(() => auth.can('legal.manage_obligations')),
    };
}
