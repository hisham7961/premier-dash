/* A rule of an office is set and ended, and permissions are asked for, withdrawn and taken back. What can be named is the server's list. */
import { asWritten, inOneLine } from '../lib/bilingual.js';
import { formatList } from '../lib/format.js';
import { nameOf, namesOf } from '../lib/workforce/gov.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

const CLASSES = ['public', 'internal', 'confidential', 'restricted'];
/** Whether an employee spends is said here, how much by a budget. */
const SPEND = 'spend';

export function useGovernanceActs(after) {
    const { t, locale } = useI18n();
    const api = useWorkforceApi();
    const dialog = useDialog(after);
    const word = (key, values) => t(`workforce.gov.acts.${key}`, values);
    const offered = (many) => many.map((one) => ({ value: one.key ?? one.id, label: nameOf(one, locale.value) }));
    const because = { key: 'because', type: 'long', label: word('because'), hint: word('kept'), required: true, wide: true };
    const why = { ...because, key: 'why' };

    const setPolicy = () => dialog.ask(async () => {
        const { data } = await api.get('/governance/choices');

        return {
            title: word('policyTitle'), body: word('policyBody'), action: word('policyAct'), said: word('policySaid'), size: 'lg',
            fields: [
                { key: 'act', type: 'choice', label: word('act'), options: offered(data.acts), required: true },
                { key: 'rule', type: 'choice', label: word('rule'), options: (values) => offered(data.rules.filter(({ key }) => values.act !== SPEND || key === 'forbid')), required: true },
                because,
                // For which part of the office it holds waits behind one line: left empty it is all of it.
                { key: 'department', type: 'choice', rest: true, label: word('department'), hint: word('departmentHint'), options: offered(data.departments) },
                { key: 'brand', type: 'choice', rest: true, label: word('brand'), hint: word('brandHint'), options: offered(data.brands), when: () => data.brands.length > 0 },
                { key: 'activity', type: 'choice', rest: true, label: word('activity'), hint: word('activityHint'), options: offered(data.activities) },
                { key: 'data', type: 'choice', rest: true, label: word('data'), hint: word('dataHint'), options: CLASSES.map((key) => ({ value: key, label: t(`workforce.gov.classes.${key}`) })) },
            ],
            send: ({ department, brand, ...rest }) => api.post('/governance/policies', { ...rest, ...(department ? { department: Number(department) } : {}), ...(brand ? { brand: Number(brand) } : {}) }),
        };
    }, 'policy');

    const endPolicy = (policy) => dialog.ask({
        title: word('endTitle', { act: asWritten(nameOf(policy.act, locale.value)) }), about: nameOf(policy.rule, locale.value), note: policy.because, body: word('endBody'), action: word('end'), said: word('ended'), danger: true, fields: [why],
        send: (body) => api.post(`/governance/policies/${policy.id}/end`, body),
    });

    const askGrant = () => dialog.ask(async () => {
        const { data } = await api.get('/governance/choices');
        const workOf = (values) => data.work.filter((one) => String(one.employee) === String(values.employee)).map((one) => ({ value: one.id, label: one.title }));

        return {
            title: word('grantTitle'), body: word('grantBody'), action: word('grantAct'), said: word('grantSaid'), size: 'lg',
            fields: [
                { key: 'employee', type: 'choice', label: word('employee'), options: offered(data.employees), required: true },
                { key: 'permissions', type: 'several', label: word('permissions'), options: offered(data.permissions), required: true, wide: true },
                { key: 'purpose', type: 'text', label: word('purpose'), required: true, wide: true },
                { key: 'days', type: 'number', label: word('days'), hint: word('daysHint', { n: data.most_days }), required: true },
                because,
                // One task alone, or a part of what is lent, waits behind one line: left empty it is all of it.
                { key: 'order', type: 'choice', rest: true, label: word('order'), hint: word('orderHint'), options: workOf, when: (values) => workOf(values).length > 0 },
                { key: 'acts', type: 'several', rest: true, label: word('onlyFor'), hint: word('onlyForHint'), options: offered(data.acts.filter(({ key }) => key !== SPEND)), wide: true },
                { key: 'fields', type: 'several', rest: true, label: word('fields'), hint: word('fieldsHint'), options: offered(data.fields), wide: true },
            ],
            send: ({ employee, order, days, ...rest }) => api.post(`/governance/employees/${employee}/grants`, { ...rest, days: Number(days), ...(order ? { order: Number(order) } : {}) }),
        };
    }, 'grant');

    const withdraw = (grant) => dialog.ask({ title: word('withdrawTitle'), about: inOneLine([nameOf(grant.employee, locale.value), ...namesOf(grant.permissions, locale.value)], locale.value), body: word('withdrawBody'), action: word('withdraw'), said: word('withdrawn'), fields: [], send: () => api.post(`/governance/grants/${grant.id}/withdraw`) });
    const takeBack = (grant) => dialog.ask({
        title: word('takeBackTitle', { name: asWritten(nameOf(grant.employee, locale.value)) }), about: formatList(namesOf(grant.permissions, locale.value), locale.value), body: word('takeBackBody'), action: word('takeBack'), said: word('takenBack'), danger: true, fields: [why],
        send: (body) => api.post(`/governance/grants/${grant.id}/take-back`, body),
    });

    return { dialog, setPolicy, endPolicy, askGrant, withdraw, takeBack };
}
