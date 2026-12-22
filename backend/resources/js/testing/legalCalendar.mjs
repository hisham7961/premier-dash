/*
 * Answers of the calendar, as the server sends them. Every name and date is invented.
 */
import { place, worded } from './legalDuty.mjs';

const KINDS = { duty: ['Duty', 'التزام'], document: ['Document', 'وثيقة'], letter: ['Letter', 'خطاب'], task: ['Task', 'مهمة'], case: ['Case', 'قضية'] };
const DAYS = { working: ['Working day', 'يوم عمل'], weekend: ['Weekend', 'عطلة أسبوعية'], holiday: ['Official holiday', 'عطلة رسمية'] };
const words = (table, code) => worded(code, ...table[code]);

/** One record with a day on it, nine days off and worked out from a rule somebody checked. */
export const dated = ({ kind = 'duty', day = 'working', ...over } = {}) => ({
    key: `${kind}:${over.id ?? 13}:falls_due`, id: 13, kind: words(KINDS, kind), moment: worded('falls_due', 'Due', 'موعد الاستحقاق'),
    on: '2026-12-31', days_left: 9, is_missed: false,
    standing: worded('confirmed', 'Checked', 'مُراجَع'), because: worded('a_rule_somebody_checked', 'Worked out from an approved rule whose text a person checked.'),
    title: { en: 'Data register entry (example)', ar: 'قيد سجل البيانات (مثال)' }, is_title_withheld: false,
    entity: { id: 1, name: 'First Trading', name_ar: 'الأولى للتجارة' }, company: null, jurisdiction: place(), zone: null,
    day: { ...words(DAYS, day), holiday: null }, day_off: null, moved_from: null,
    link: '/legal/status/13?entity=1', holder: null, rule_version_id: 4711,
    is_settled: false, is_handed_in: false,
    ...over,
});

/** What a rule makes of a day off: it moved the date, or does not say and somebody has to look. */
export const movedOn = { ...worded('moved_on', 'It would have fallen on a day off there. The rule that dates it moves it to the next working day.', 'كان سيقع في يوم عطلة هناك، والقاعدة التي تحدد موعده تؤخّره إلى يوم العمل التالي.'), needs_a_look: false };
export const stays = { ...worded('stays', 'This is a day off there. The rule that dates it does not say whether the date moves, so it has not been moved.', 'هذا يوم عطلة هناك، ولا تقول القاعدة التي تحدد موعده هل يتغيّر، فبقي كما هو.'), needs_a_look: true };

export const notCertain = (over = {}) => dated({
    standing: worded('uncertain', 'Not certain', 'غير مؤكد'),
    because: worded('nobody_checked_its_text', 'Worked out from a rule whose text nobody has checked.', 'محسوب من قاعدة لم يراجع أحد نصها.'),
    ...over,
});

export const calendar = ({ missed = [], entries = [], undated = [], holidays = [], ...over } = {}) => ({
    data: { missed, entries, undated, holidays },
    meta: {
        from: '2026-12-22', to: '2027-03-22', today: '2026-12-22',
        counts: {
            missed: missed.length, entries: entries.length, undated: undated.length,
            uncertain: entries.filter(({ standing }) => standing.code === 'uncertain').length,
        },
        limit: 500,
        kinds: Object.keys(KINDS).map((code) => words(KINDS, code)),
        working_days: [
            { jurisdiction: place(), year: 2026, weekend: [5, 6], is_complete: true },
            { jurisdiction: place(), year: 2027, weekend: [5, 6], is_complete: null },
        ],
        ...over,
    },
});

export const holidayYear = (over = {}) => ({
    data: {
        jurisdiction: place({ level: 'country' }), year: 2026, is_complete: true, source_reference: 'Example cabinet notice',
        legal_source_version_id: null, recorded_by: 'Example owner', recorded_at: '2026-12-22T08:00:00+00:00',
        days: [{ on: '2026-12-31', name: 'Example holiday', name_ar: 'عطلة تجريبية', source_reference: 'Example cabinet notice' }],
        weekend: { days: [5, 6], source_reference: 'Example civil service notice' },
        ...over,
    },
    meta: { years: [2026] },
});
