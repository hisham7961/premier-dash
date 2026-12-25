/*
 * An office where Reem is being written, Dana has only a name, and Bilal waits for an approval, as the addresses of the
 * studio answer. The records were made by the server out of an invented company, with their names exchanged and their
 * long lists cut. `studioRecord(name)` gives a copy of one, which a test may change.
 */
import records from './workforceStudio.json' with { type: 'json' };

export const STUDIO_PAGES = ['workforce.studio', 'workforce.studio.new', 'workforce.studio.templates', 'workforce.studio.template', 'workforce.studio.version', 'workforce.studio.preview', 'workforce.studio.compare'];
export const HERE = '/workforce/offices/21';
/** What `docs/openapi.json` does not name yet of the studio. It goes once that is written again. */
export const STUDIO_NOT_THERE_YET = /^\/workforce\/offices\/\d+\/(studio(\/.*)?|versions\/\d+\/(builder|preview|compare)|deployments\/\d+\/history)$/;
/** The numbers of the versions: Reem, who can be handed in, Bilal in review, and Dana, who lacks nearly everything. */
export const REEM = records.builder.version.id;
export const BILAL = records.reviewed.version.id;
export const DANA = records.bare.version.id;
export const LATER = records.compare.version.id;
export const TEMPLATE = records.template.id;

export const studioRecord = (name) => structuredClone(records[name]);

/** The library, where the tax position cannot be used yet. */
const SKILLS = [...new Map([...records.builder.names.skills, ...records.reviewed.names.skills].map((one) => [one.key, one])).values()]
    .map((one) => ({ ...one, purpose: null, purpose_ar: null, ready: one.key !== 'tax_position', why: one.key === 'tax_position' ? 'something_is_missing' : null, said: null }));

/** One employee as the list of them has it. */
export const employed = (id, name, name_ar, more = {}) => ({
    ...studioRecord('studio').stages[0].employees[0].employee, id, employee_id: id + 100, name, name_ar, state: 'active', kind: 'dedicated', lock_version: 4, may: [], ...more,
});

export const proposalOf = (more = {}) => ({
    key: 'appoint:receivables_analyst', kind: { key: 'appoint', name: 'Take in an employee', name_ar: 'تعيين موظف' }, weight: 60,
    role: { key: 'receivables_analyst', name: 'Receivables Analyst', name_ar: 'محلل الذمم المدينة', about: 'Follows what customers owe.', about_ar: 'يتابع ما على العملاء.' },
    skill: null, employees: [],
    reasons: [{ key: 'overdue_receivables', name: '14 invoices are overdue by more than 30 days', name_ar: '14 فاتورة تأخر سدادها أكثر من 30 يوماً', count: 14, as_of: '2026-12-22' }],
    skills: [{ key: 'receivables_review', name: 'Receivables review', name_ar: 'مراجعة الذمم المدينة', ready: true }], level: 2, risk: { key: 'medium', name: 'Medium', name_ar: 'متوسطة' },
    cost: { state: 'estimated', usual: '3.200', most: '9.500', currency: 'KWD', said: null, said_ar: null }, instead: { here: [], shared: [] }, may: ['begin', 'put_aside'], ...more,
});

/** What the pages of the studio are answered. `more` takes the place of single addresses. */
export function studioAnswers(more = {}) {
    const { builder, bare, reviewed, preview, compare } = records;
    const versionOf = (one) => ({ [`${HERE}/versions/${one.version.id}/builder`]: { data: one }, [`${HERE}/versions/${one.version.id}/preview`]: { data: { ...preview, employee: one.employee, version: one.version } } });

    return structuredClone({
        [`${HERE}/studio`]: { data: records.studio }, [`${HERE}/studio/choices`]: { data: records.choices }, [`${HERE}/studio/roles`]: { data: records.roles }, [`${HERE}/studio/beginning`]: { data: records.beginning },
        [`${HERE}/studio/templates`]: { data: records.templates }, [`${HERE}/studio/templates/${TEMPLATE}`]: { data: records.template }, [`${HERE}/studio/approvers`]: { data: records.approvers },
        [`${HERE}/studio/approvers/candidates`]: { data: [{ kind: 'person', id: 294, name: 'Omar Nasser', name_ar: 'عمر ناصر', title: null, title_ar: null }] },
        [`${HERE}/studio/proposals`]: { data: { as_of: '2026-12-22', proposals: [proposalOf()], more: 0, put_aside: [] } },
        [`${HERE}/skills`]: { data: { skills: SKILLS } }, [`${HERE}/employees/pool`]: { data: [] },
        [`${HERE}/people/candidates`]: { data: [{ id: 294, name: 'Omar Nasser', may_review: true }, { id: 295, name: 'Huda Salem', may_review: true }] },
        [`${HERE}/employees`]: { data: [employed(12, 'Mariam', 'مريم'), employed(13, 'Salem', 'سالم')], meta: { total: 2, current_page: 1, per_page: 100, last_page: 1 } },
        ...versionOf(builder), ...versionOf(bare), ...versionOf(reviewed),
        [`${HERE}/versions/${LATER}/compare`]: { data: compare }, [`${HERE}/versions/${REEM}/compare`]: { data: { ...compare, version: builder.version, employee: builder.employee, with: null } },
        ...Object.fromEntries([compare.employee.id, builder.employee.id].flatMap((id) => [[`${HERE}/deployments/${id}/versions`, { data: records.versions }], [`${HERE}/deployments/${id}/history`, { data: records.history }]])),
        ...more,
    });
}
