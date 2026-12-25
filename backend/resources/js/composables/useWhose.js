/*
 * For whom something of the academy is: the boxes of it in a form, and what they offer. A department, a role and an
 * employee are read when the form opens, so that nobody chooses one that has gone.
 */
import { inLocale } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

export function useWhose() {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    const word = (key) => t(`workforce.academy.whose.${key}`);
    const named = (rows) => rows.map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) }));

    /** @returns {Promise<{choices: object, fields: object[]}>} the lists of the server, and the boxes that ask for whom */
    async function load() {
        const [choices, staff, departments] = await Promise.all([
            office.get('/academy/choices'), office.get('/academy'),
            // Whoever may not read the departments is offered none, and the others stay.
            office.get('/departments').catch(() => ({ data: { departments: [] } })),
        ]);
        const offers = {
            department: named(departments.data.departments.filter(({ closed_at: closed }) => !closed)),
            role: choices.data.roles.filter(Boolean).map(({ key, name }) => ({ value: key, label: name[locale.value] })),
            employee: named(staff.data.map(({ employee }) => employee)),
        };
        const kinds = ['all', ...Object.keys(offers).filter((key) => offers[key].length > 0)];

        return {
            choices: choices.data,
            fields: [
                { key: 'whose', type: 'choice', label: word('label'), required: true, options: kinds.map((value) => ({ value, label: word(value) })) },
                { key: 'department_id', type: 'choice', label: word('department'), required: true, options: offers.department, when: ({ whose }) => whose === 'department' },
                { key: 'role', type: 'choice', label: word('role'), required: true, options: offers.role, when: ({ whose }) => whose === 'role' },
                { key: 'deployment_id', type: 'choice', label: word('employee'), required: true, options: offers.employee, when: ({ whose }) => whose === 'employee' },
            ],
        };
    }

    return { load };
}
