/*
 * What can be chosen when an employee is written down in this office: the words of the server, its departments,
 * who can be named and which skills there are. One answer, so that a step opens with all of it.
 */
import { computed } from 'vue';
import { useWorkforceResource } from './useWorkforceView.js';

/**
 * @param {object} [options]
 * @param {() => boolean} [options.writes] whoever only reads is told no names to choose from
 * @param {() => boolean} [options.ready]
 */
export function useStudioWords({ writes = () => true, ready = () => true } = {}) {
    const resource = useWorkforceResource(async (ask) => {
        const [choices, people, employees, skills] = await Promise.all([
            ask('/studio/choices'),
            ...(writes() ? [ask('/people/candidates'), ask('/employees', { per_page: 100 }), ask('/skills')] : []),
        ]);

        return {
            choices: choices.data,
            office: {
                departments: choices.data.departments.filter((one) => one.open).map((one) => ({ ...one, value: one.id })), people: people?.data ?? [], employees: employees?.data ?? [], skills: skills?.data.skills ?? [],
            },
        };
    }, { ready });

    return { words: resource, choices: computed(() => resource.data.value?.choices ?? null), office: computed(() => resource.data.value?.office ?? null) };
}
