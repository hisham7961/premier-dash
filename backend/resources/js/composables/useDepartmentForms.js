/* Adding, changing, closing and opening a department again, each as a form of `useDialog`. */
import { asWritten, inLocale } from '../lib/bilingual.js';
import { isEmployee, numberOf } from '../lib/workforce/staff.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

/**
 * @param {() => {nodes: object[]}} tree the organisation of the office, for whom a department can be given to
 * @param {() => object[]} departments those there are, with `lock_version` and `may`
 * @param {() => unknown} after
 */
export function useDepartmentForms(tree, departments, after) {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    const dialog = useDialog(after);
    const word = (key, values) => t(`workforce.people.department.${key}`, values);
    const named = (list) => list.map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) }));
    const who = (test) => named(tree().nodes.filter((one) => one.reaches_the_office && test(one.id)));
    const open = (without = null) => named(departments().filter((one) => one.closed_at === null && one.id !== without));

    const fields = (without = null) => [
        { key: 'name', type: 'both', label: word('name'), required: true },
        { key: 'under', type: 'choice', label: word('under'), options: open(without) },
        { key: 'lead', type: 'choice', label: word('lead'), options: who(isEmployee) },
        { key: 'manager', type: 'choice', label: word('manager'), hint: word('managerHint'), options: who((id) => !isEmployee(id)) },
    ];
    /** The names of the form in those of the server. */
    const said = (body) => Object.fromEntries([['name', 'name_en'], ['name_ar', 'name_ar'], ['under', 'parent_id'], ['lead', 'lead_deployment_id'], ['manager', 'manager_user_id']]
        .filter(([key]) => key in body).map(([key, name]) => [name, ['lead', 'manager'].includes(key) ? numberOf(body[key]) : key === 'under' ? Number(body[key]) || null : body[key]]));

    const heldOf = (one) => ({ name: one.name, name_ar: one.name_ar, under: one.under, lead: one.lead && `d${one.lead.id}`, manager: one.manager && `u${one.manager.id}` });

    return {
        dialog,
        /** @param {object[]} known departments of the catalogue that are not open here, the ones that suit the company first */
        add: (known) => {
            const isOwn = ({ keys }) => (keys ?? []).length === 0;
            const [name, under] = fields();
            const kept = named([...known].sort((one, other) => (other.fits === true) - (one.fits === true)).map((one) => ({ ...one, id: one.key })));

            return dialog.ask({
                title: word('addTitle'), action: word('add'), said: word('saved'),
                fields: [...(kept.length > 0 ? [{ key: 'keys', type: 'several', label: word('known'), hint: word('knownHint'), options: kept }] : []), { ...name, when: isOwn }, { ...under, when: isOwn }],
                send: (body) => office.post('/departments', body.keys ? { keys: body.keys } : said(body)),
            });
        },
        change: (one) => dialog.ask({
            title: word('changeTitle', { name: asWritten(inLocale(one, 'name', locale.value)) }), action: word('save'), said: word('saved'), fields: fields(one.id),
            held: heldOf(one),
            send: (body) => office.put(`/departments/${one.id}`, { ...said(body), lock_version: one.lock_version }),
        }),
        /** Its lead alone, asked from the places nobody has; the rest of it goes back as it was read. */
        fill: (one) => dialog.ask({
            title: word('fillTitle', { name: asWritten(inLocale(one, 'name', locale.value)) }), action: t('workforce.people.organisation.fill'), said: word('saved'),
            fields: fields(one.id).filter(({ key }) => ['lead', 'manager'].includes(key)).map((field) => ({ ...field, required: field.key === 'lead', wide: true })),
            held: { lead: heldOf(one).lead, manager: heldOf(one).manager },
            send: (body) => office.put(`/departments/${one.id}`, { ...said({ ...heldOf(one), ...body }), lock_version: one.lock_version }),
        }),
        close: (one) => dialog.ask({
            title: word('closeTitle', { name: asWritten(inLocale(one, 'name', locale.value)) }), body: word('closeBody'), action: word('closeAct'), said: word('closed'), danger: true,
            fields: [{ key: 'to_department_id', type: 'choice', label: word('successor'), options: open(one.id), wide: true }],
            send: (body) => office.post(`/departments/${one.id}/close`, { ...body, lock_version: one.lock_version }),
        }),
        reopen: (one) => dialog.ask({
            title: word('reopen'), about: inLocale(one, 'name', locale.value), action: word('reopen'), said: word('reopened'), fields: [],
            send: () => office.post(`/departments/${one.id}/reopen`, { lock_version: one.lock_version }),
        }),
    };
}
