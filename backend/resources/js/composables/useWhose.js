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
    /** What there is to choose from now, and whom a record is for already, whether or not it is among them. */
    const joined = (offered, own) => (own && !offered.some(({ value }) => value === own.value) ? [...offered, own] : offered);
    const named = (rows) => rows.map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) }));
    const roles = (rows) => rows.map(({ key, name }) => ({ value: key, label: name[locale.value] }));

    /**
     * @param {{department?: object, role?: object, employee?: object}} [its] for whom the record is that is changed
     * @returns {Promise<{choices: object, fields: object[]}>} the lists of the server, and the boxes that ask for whom
     */
    async function load(its = {}) {
        const [choices, staff, departments] = await Promise.all([
            office.get('/academy/choices'), office.get('/academy'),
            // Whoever may not read the departments is offered none, and the others stay. Where they could not be read just now, no form opens.
            office.get('/departments').catch((error) => { if (![403, 404].includes(error.status)) throw error; return { data: { departments: [] } }; }),
        ]);
        const offers = {
            department: joined(named(departments.data.departments.filter(({ closed_at: closed }) => !closed)), its.department && named([its.department])[0]),
            role: joined(roles(choices.data.roles.filter(Boolean)), its.role && roles([its.role])[0]),
            employee: joined(named(staff.data.map(({ employee }) => employee)), its.employee && named([its.employee])[0]),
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
