/*
 * What a person can do on a compliance page: one form at a time, or one press that needs no form.
 *
 * Every write ends the same way. The page asks its questions again, a short line says it was done,
 * and a refusal is printed in the server's own sentences.
 */
import { computed, ref, shallowRef } from 'vue';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';
import { useAct } from './useAct.js';

const NOTHING = { open: false, title: '', fields: [], held: [], save: async () => {} };

/** @param {() => void} reload asks the page's questions again */
export function useComplianceActions(reload) {
    const { t } = useI18n();
    const press = useAct();
    const auth = useAuthStore();
    const ui = useUiStore();

    const asked = shallowRef(null);
    /** The name of the action that is on its way, so its own button can say so. */
    const busy = ref(null);

    return {
        busy,
        mayWrite: computed(() => auth.can('legal.manage_obligations')),
        /** What the page's one `DeclaredForm` draws. */
        form: computed(() => {
            if (!asked.value) return NOTHING;
            const { done, ...drawn } = asked.value;

            return { ...NOTHING, ...drawn, open: true };
        }),
        ask(form) { asked.value = form; },
        close() { asked.value = null; },
        /** `done` on the form says what came of it, where that is more than having been saved. */
        saved(answer) {
            ui.toast(asked.value?.done?.(answer) ?? t('legal.compliance.saved'), 'success');
            reload();
        },
        async act(name, work, done = 'legal.compliance.saved') {
            if (press.busy.value) return;

            busy.value = name;
            let answer = null;
            const did = await press.run(async () => { answer = await work(); });
            busy.value = null;

            if (!did) return ui.toast(press.refusals.value.join(' '), 'danger', 9000);
            ui.toast(typeof done === 'function' ? done(answer) : t(done), 'success');
            reload();
        },
    };
}
