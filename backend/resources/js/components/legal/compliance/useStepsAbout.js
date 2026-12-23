/*
 * Steps begun about the entry or the requirement that is on the page: which workflow they come from
 * is asked, and what they are about is already known.
 */
import { ref } from 'vue';
import { compliance as api } from '../../../api/endpoints.js';
import { useI18n } from '../../../i18n/index.js';
import { beginFields } from '../../../lib/complianceForms.js';

/** @param {() => object} about `{ compliance_record_id }` or `{ compliance_requirement_id }` */
export function useStepsAbout(actions, entity, about) {
    const { t } = useI18n();
    /** The run whose steps are on screen: the one just begun, or the one somebody opened. */
    const shown = ref(null);

    const begin = () => actions.ask({
        title: t('legal.compliance.workflow.begin'),
        fields: beginFields(t),
        saveLabel: t('legal.compliance.workflow.start'),
        async save({ workflow, ...counted }) {
            const run = await api.startRun(entity.value, workflow, { ...counted, ...about() });
            shown.value = run.data.id;

            return run;
        },
        done: () => t('legal.compliance.workflow.started'),
    });

    return { shown, begin };
}
