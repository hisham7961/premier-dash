/* A piece of work of the adviser that asks first is answered with yes or no, wherever it stands on the page. */
import { ref } from 'vue';
import { useAct } from './useAct.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';
import { useUiStore } from '../stores/ui.js';

/** `done` runs once an answer has been taken. */
export function useStepAnswers(done) {
    const { t } = useI18n();
    const center = useStrategyApi();
    const { refusals, run } = useAct();
    const answering = ref(null);

    async function answer(step, yes) {
        answering.value = step.id;
        const taken = await run(() => center.post(`/officer/steps/${step.id}/answer`, { yes }));
        answering.value = null;
        if (!taken) return;

        useUiStore().toast(t(`strategy.cso.officer.day.${yes ? 'yesSaid' : 'noSaid'}`), 'success');
        done();
    }

    return { answering, refusals, answer };
}
