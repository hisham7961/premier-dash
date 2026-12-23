#!/usr/bin/env python3
"""Makes docs/v4/FINAL_OWNER_REPORT_AR.md out of its draft and the figures of the last round.

    python3 tools/v4/lead/report.py            writes the report
    python3 tools/v4/lead/report.py --missing  says which places still wait for a figure, and writes nothing

The draft is docs/v4/handoff/owner-report-draft.md. A place for a figure is written {{NAME}}. The two tables of
requirements are counted here from the matrix, so nobody copies a number. Everything else comes from
docs/v4/handoff/owner-report.json, where a value is a text or a list of lines. A place without a value stops it: a report
with an open place in it is not written.
"""

import collections
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parents[3]
DRAFT = ROOT / 'docs/v4/handoff/owner-report-draft.md'
VALUES = ROOT / 'docs/v4/handoff/owner-report.json'
REPORT = ROOT / 'docs/v4/FINAL_OWNER_REPORT_AR.md'
MATRIX = ROOT / 'docs/v4/REQUIREMENT_COMPLETION_MATRIX.md'

STATES = [
    ('verified', 'متحقَّق منه'), ('tested', 'مُختبَر'), ('implemented', 'منفَّذ'), ('partial', 'جزئي'),
    ('planned', 'لم يُنفَّذ'), ('externally blocked', 'محجوب خارجيًا'),
]

SECTIONS = [
    'الرؤية والنطاق', 'القرارات المعمارية المعتمدة', 'مستويات استقلالية المسؤول القانوني', 'برج التحكم القانوني',
    'إضافة شركة والتوأم القانوني', 'بناء الدول', 'محرك الذكاء القانوني', 'متابعة تغيّر القوانين', 'اكتشاف الالتزامات',
    'مركز الامتثال الضريبي', 'التدقيق المالي المستمر', 'الجاهزية الضريبية والإقفال', 'الإقرارات والتقارير الحكومية',
    'عبر الحدود وبين الشركات', 'ملفات الأنشطة', 'الذكاء التنظيمي للمنتجات', 'الامتثال الرقمي والتقني', 'الحوكمة ودورة حياة الشركة',
    'مستشار التوسّع', 'المحاكاة القانونية والضريبية', 'المخاطر والغرامات', 'مركز المستندات', 'مراسلات الجهات الحكومية',
    'مجالات امتثال إضافية', 'التقويم والمتابعة', 'حالة الالتزام والأدلة', 'مساحة العمل القانونية والذاكرة',
    'بوابة المستشارين وغرف البيانات', 'محرك الضوابط', 'تعاون المساعدين التنفيذيين', 'التكامل مع المنصة', 'الأمان وعزل الشركات',
    'الموثوقية والاختبار والمتابعة', 'متطلبات التنفيذ', 'المركز الموحَّد: الواجهة والتنقل', 'القرار 1: التوحيد المالي',
    'القرار 2: استعادة الحساب', 'القرار 3: صلاحيات الضرائب', 'القرار 4: تفويض الإقفال', 'القرار 5: بقاء الالتزامات الضريبية',
]


def rows():
    """Every requirement of the matrix: its section and its state."""
    found = {}
    for line in MATRIX.read_text(encoding='utf-8').splitlines():
        hit = re.match(r'^\|\s*(?:\*\*|`)?R(\d+)\.(\d+)(?:\*\*|`)?\s*\|', line)
        if not hit:
            continue
        # `tested` may stand there with an arrow behind it: that one moved since the matrix was drawn up.
        state = next((s for s, _ in STATES if re.search(r'\|\s*`' + re.escape(s) + r'`[^|]*\|', line)), None)
        if state is not None:
            found[(int(hit[1]), int(hit[2]))] = state
    return found


def table(head, body):
    return '\n'.join(['| ' + ' | '.join(head) + ' |', '|' + '|'.join(['---'] + ['---:'] * (len(head) - 1)) + '|']
                     + ['| ' + ' | '.join(str(cell) for cell in line) + ' |' for line in body])


def counted():
    found = rows()
    if len(found) != 935:
        sys.exit(f'{len(found)} requirements were read out of the matrix, and there are 935')
    total = collections.Counter(found.values())
    totals = [[word, total[state]] for state, word in STATES if total[state] or state in ('partial', 'planned')]
    totals.append(['**المجموع**', f'**{len(found)}**'])

    shown = [(state, word) for state, word in STATES if total[state]]
    body = []
    for number, name in enumerate(SECTIONS, 1):
        mine = collections.Counter(state for (section, _), state in found.items() if section == number)
        body.append([f'{number}. {name}'] + [mine[state] or '' for state, _ in shown] + [sum(mine.values())])
    return {
        'TOTALS_TABLE': table(['الحالة', 'العدد'], totals),
        'SECTIONS_TABLE': table(['القسم'] + [word for _, word in shown] + ['المجموع'], body),
    }


def main():
    values = {}
    if VALUES.exists():
        values = {k: '\n'.join(v) if isinstance(v, list) else v for k, v in json.loads(VALUES.read_text(encoding='utf-8')).items()}
    values |= counted()

    text = DRAFT.read_text(encoding='utf-8')
    # The remark at the head is for whoever fills the draft in.
    text = re.sub(r'\A<!--.*?-->\s*', '', text, flags=re.S)
    places = list(dict.fromkeys(re.findall(r'\{\{([A-Z0-9_]+)\}\}', text)))
    missing = [name for name in places if not str(values.get(name, '')).strip()]
    unused = [name for name in values if name not in places]

    if '--missing' in sys.argv:
        print(f'{len(places)} places, {len(missing)} of them open:', ' '.join(missing) or 'none')
        if unused:
            print('with a value and no place:', ' '.join(unused))
        return
    if missing or unused:
        sys.exit('open places: ' + (' '.join(missing) or 'none') + '; values without a place: ' + (' '.join(unused) or 'none'))

    for name in places:
        text = text.replace('{{' + name + '}}', str(values[name]))
    REPORT.write_text(text.rstrip() + '\n', encoding='utf-8')
    print(REPORT.relative_to(ROOT), len(text.splitlines()), 'lines')


if __name__ == '__main__':
    main()
