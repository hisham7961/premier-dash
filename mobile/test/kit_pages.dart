/// Whole pages out of the kit with invented figures: how its parts are put together, and what `kit_page_test.dart`
/// presses. `kit_pictures.dart` draws them.
library;

import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/money.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';

Decimal _d(num value) => Decimal.tryParse(value.toStringAsFixed(3))!;

Metric _m(num value, {bool isGuess = false}) => Metric(
  state: isGuess ? MetricState.estimated : MetricState.ok,
  raw: value.toStringAsFixed(3),
  currency: 'KWD',
  decimals: 3,
);

final wholePages = <String, Widget Function(bool ar)>{
  'home': home,
  'statement': statement,
  'record': record,
  'form': form,
  'register': register,
};

Widget home(bool ar) => PageFrame(
  title: ar ? 'الرئيسية' : 'Home',
  actions: [
    RoundAct(Signs.search, says: 'Search', onPressed: () {}),
    RoundAct(Signs.bell, says: 'Notices', count: 3, onPressed: () {}),
  ],
  cautions: [
    Caution(
      title: ar ? 'البيانات أقدم من المتوقع' : 'Data is older than expected',
      body: ar ? 'آخر تحديث قبل ساعتين.' : 'Last brought two hours ago.',
    ),
  ],
  pieces: [
    LeadTile(
      name: ar ? 'صافي المبيعات' : 'Net sales',
      metric: _m(964402.889),
      onOpen: (_) {},
      openSays: 'Open',
      moved: Delta(
        '+12.4%',
        moved: 'up',
        good: true,
        since: ar ? 'عن الفترة السابقة' : 'on the period before',
      ),
      beside: Segments<int>(
        choices: [(7, ar ? '7 أيام' : '7 days'), (30, ar ? '30 يوماً' : '30 days')],
        chosen: 30,
        onChoose: (_) {},
      ),
      plots: [
        for (var day = 1; day <= 30; day++)
          Plot(
            '$day',
            _d(((day * 7919) % 97 + 20) * 210),
            whole: ar ? '$day ديسمبر' : '$day December',
          ),
      ],
    ),
    Matters(
      title: ar ? 'ينتظر قرارك' : 'Waits for you',
      emptySays: ar ? 'لا شيء بانتظارك' : 'Nothing waits for you',
      onAll: () {},
      allSays: ar ? 'الكل' : 'All',
      [
        for (final (key, what, en) in const [
          (1, 'اعتماد طلب شراء أجهزة التعقيم', 'Approve the order for sterilisers'),
          (2, 'تمديد عقد التوزيع في عُمان', 'Extend the distribution contract in Oman'),
          (3, 'خصم فوق الحد لعميل واحد', 'A discount above the limit for one customer'),
        ])
          Matter(
            key: key,
            what: ar ? what : en,
            kind: ar ? 'مشتريات' : 'Buying',
            due: ar ? 'حتى 30 ديسمبر' : 'until 30 December',
            why: ar
                ? 'أعلى من حد المدير بـ 1,200 دينار.'
                : '1,200 KWD above what a manager may approve.',
            figure: Figure(_m(18450), size: FigureSize.head),
            yes: Answer(ar ? 'اعتماد' : 'Approve', Signs.check, () async => true),
            no: Answer(ar ? 'إعادة' : 'Send back', Signs.goBack, () async => false, harms: true),
          ),
      ],
    ),
    Bento([
      Span(
        Wide.small,
        child: Tile(
          title: ar ? 'النقد يكفي' : 'Cash lasts',
          child: Text(ar ? '47 يوماً' : '47 days'),
        ),
      ),
      Span(
        Wide.small,
        child: Tile(
          title: ar ? 'مستحق اليوم' : 'Due today',
          child: Figure(_m(8120), size: FigureSize.head),
        ),
      ),
      Span(
        Wide.half,
        child: RowSheet(
          title: ar ? 'أعلى العملاء' : 'Largest customers',
          children: [
            for (final (name, amount) in const [
              ('Al Rimal Trading Co.', '48,120.000'),
              ('شركة الأفق الطبية', '9,475.250'),
            ])
              EntryRow(name: name, figureText: amount, goesOn: true, onTap: () {}),
          ],
        ),
      ),
      Span(
        Wide.half,
        child: Tile(
          title: ar ? 'أعمار الذمم' : 'What is owed, by age',
          child: Parts(
            [
              (ar ? 'حتى 30' : 'to 30', _d(42000), null),
              (ar ? '31 إلى 60' : '31 to 60', _d(18000), null),
              (ar ? 'أكثر' : 'more', _d(9000), null),
            ],
            says: 'Owed',
            measure: const Measure(currency: 'KWD', decimals: 3),
          ),
        ),
      ),
    ]),
  ],
);

Widget statement(bool ar) => PageFrame(
  title: ar ? 'قائمة الدخل' : 'Income statement',
  pieces: [
    Statement(
      title: ar ? 'ربحت 74,204 ديناراً في ديسمبر' : 'December made 74,204 dinars',
      currency: 'KWD',
      periods: ar ? ['ديسمبر', 'نوفمبر'] : ['December', 'November'],
      lines: [
        StatementLine(ar ? 'الإيرادات' : 'Income', kind: LineKind.head),
        StatementLine(
          ar ? 'المبيعات' : 'Sales',
          figures: [_m(280400), _m(261000.5)],
          depth: 1,
          parts: [
            StatementLine(ar ? 'أجهزة' : 'Devices', figures: [_m(190400), _m(171000)], depth: 2),
            StatementLine(
              ar ? 'مستهلكات' : 'Consumables',
              figures: [_m(90000), _m(90000.5)],
              depth: 2,
            ),
          ],
        ),
        StatementLine(
          ar ? 'مردودات وخصومات' : 'Returns and discounts',
          figures: [_m(-10008.905), _m(-7200)],
          depth: 1,
        ),
        StatementLine(
          ar ? 'صافي الإيراد' : 'Net income',
          figures: [_m(270391.095), _m(253800.5)],
          kind: LineKind.sum,
        ),
        StatementLine(ar ? 'التكاليف' : 'Costs', kind: LineKind.head),
        StatementLine(
          ar ? 'تكلفة المبيعات' : 'Cost of sales',
          figures: [_m(-118478.176, isGuess: true), _m(-109000)],
          about: ar ? 'نوع قيدين غير معروف بعد.' : 'The kind of two postings is not known yet.',
          depth: 1,
        ),
        StatementLine(
          ar ? 'مصروفات التشغيل' : 'Operating expenses',
          figures: [_m(-77708.619), Metric.missing],
          depth: 1,
        ),
        StatementLine(
          ar ? 'صافي الربح' : 'Net profit',
          figures: [_m(74204.3), _m(69100)],
          kind: LineKind.total,
        ),
      ],
    ),
  ],
);

Widget record(bool ar) => PageFrame(
  title: ar ? 'عقد' : 'Contract',
  actions: [RoundAct(Signs.share, says: 'Share', onPressed: () {})],
  doings: [
    Doing(ar ? 'اعتماد العقد' : 'Approve the contract', Signs.check, () {}),
    Doing(ar ? 'إضافة ورقة' : 'Add a paper', Signs.add, () {}),
    Doing(ar ? 'نسخة' : 'Copy', Signs.copy, () {}),
    Doing(
      ar ? 'إنهاء' : 'End it',
      Signs.close,
      null,
      harms: true,
      about: ar ? 'بعد التوقيع فقط' : 'Only after it is signed',
    ),
  ],
  isMain: true,
  pieces: [
    SubjectHead(
      ar ? 'توزيع أجهزة التعقيم في عُمان' : 'Distribution of sterilisers in Oman',
      kind: ar ? 'عقد توزيع  ·  C-2026-014' : 'Distribution contract  ·  C-2026-014',
      states: [NewsMark(ar ? 'بانتظار الاعتماد' : 'Waits for approval', news: News.watch)],
      about: ar ? 'حتى 31 ديسمبر 2027' : 'until 31 December 2027',
      figure: Figure(_m(148000), size: FigureSize.high),
    ),
    Section(
      ar ? 'المعروف' : 'Known',
      isNamed: false,
      Tile(
        title: ar ? 'ما نعرفه عنه' : 'What is known',
        child: Pairs([
          (ar ? 'الطرف' : 'With', 'Rimal Medical Distribution L.L.C.'),
          (ar ? 'النوع' : 'Kind', ar ? 'حصري' : 'Exclusive'),
          (ar ? 'المدة' : 'Runs for', ar ? 'سنة واحدة' : 'One year'),
          (ar ? 'القانون' : 'Under the law of', ar ? 'سلطنة عُمان' : 'Oman'),
          (
            ar ? 'الإنهاء' : 'Ends with',
            ar
                ? 'إشعار مكتوب قبل تسعين يوماً، ويتجدد من تلقاء نفسه إن لم يرسل أحد إشعاراً.'
                : 'Ninety days of written notice, and it renews itself where nobody sends one.',
          ),
        ]),
      ),
    ),
    Section(
      ar ? 'المسار' : 'Course',
      isNamed: false,
      Tile(
        title: ar ? 'ما حدث وما سيحدث' : 'What happened, and what will',
        child: TimeLine([
          Happening(ar ? '3 نوفمبر' : '3 November', ar ? 'كُتبت المسودة' : 'The draft was written'),
          Happening(
            ar ? '19 نوفمبر' : '19 November',
            ar ? 'أعادها المستشار بملاحظتين' : 'The adviser sent it back with two notes',
            about: ar ? 'الحصرية ومدة الإشعار' : 'Exclusivity and the notice',
          ),
          Happening(
            ar ? '30 ديسمبر' : '30 December',
            ar ? 'آخر يوم للاعتماد' : 'Last day to approve it',
            isNotYet: true,
          ),
          Happening(ar ? '1 يناير' : '1 January', ar ? 'يبدأ العقد' : 'It begins', isNotYet: true),
        ]),
      ),
    ),
    Section(
      ar ? 'الأوراق' : 'Papers',
      isNamed: false,
      RowSheet(
        title: ar ? 'الأوراق' : 'Papers',
        about: '9',
        children: [
          for (var at = 1; at <= 9; at++)
            EntryRow(
              name: ar ? 'ورقة $at' : 'Paper $at',
              about: ar ? 'وُقّعت' : 'signed',
              goesOn: true,
              onTap: () {},
            ),
        ],
      ),
    ),
  ],
);

Widget form(bool ar) => _Asking(ar);

class _Asking extends StatefulWidget {
  const _Asking(this.ar);

  final bool ar;

  @override
  State<_Asking> createState() => _AskingState();
}

class _AskingState extends State<_Asking> {
  final _name = TextEditingController();
  String? _kind;

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ar = widget.ar;

    return StepForm(
      title: ar ? 'عقد جديد' : 'New contract',
      isChanged: _kind != null || _name.text.isNotEmpty,
      sends: ar ? 'سجّل العقد' : 'Record the contract',
      onSend: () async => _name.text == 'no' ? 'It was refused' : null,
      steps: [
        FormStep(
          ar ? 'ما نوع العقد؟' : 'What kind of contract is it?',
          about: ar
              ? 'يحدد من يعتمده ومتى يُنبَّه إليه.'
              : 'It decides who approves it and when you are told.',
          wrong: () => _kind == null ? (ar ? 'اختر نوعاً' : 'Choose a kind') : null,
          said: () => [(ar ? 'النوع' : 'Kind', _kind ?? '')],
          builder: (_) => Choices<String>(
            choices: [
              for (final (kind, about)
                  in ar
                      ? const [
                          ('توزيع', 'يبيع غيرنا بضاعتنا'),
                          ('توريد', 'نشتري من غيرنا'),
                          ('إيجار', null),
                        ]
                      : const [
                          ('Distribution', 'Others sell our goods'),
                          ('Supply', 'We buy from others'),
                          ('Lease', null),
                        ])
                (kind, kind, about),
            ],
            chosen: _kind,
            onChoose: (kind) => setState(() => _kind = kind),
          ),
        ),
        FormStep(
          ar ? 'مع من؟' : 'With whom?',
          wrong: () => _name.text.isEmpty ? (ar ? 'اكتب الاسم' : 'Write the name') : null,
          said: () => [(ar ? 'الطرف' : 'With', _name.text)],
          builder: (_) => Tile(
            child: TextField(controller: _name, onChanged: (_) => setState(() {})),
          ),
        ),
      ],
    );
  }
}

Widget register(bool ar) => PageFrame(
  title: ar ? 'الفواتير' : 'Invoices',
  scope: ScopeLine([
    ScopePick(label: 'Company', value: ar ? 'كل الشركات' : 'All companies', onTap: () {}),
    ScopePick(label: 'State', value: ar ? 'متأخرة' : 'Late', onTap: () {}, onClear: () {}),
  ]),
  pieces: [
    FindField(says: ar ? 'ابحث برقم أو اسم' : 'Find by number or name', onChanged: (_) {}),
    RowSheet(
      title: ar ? '214 فاتورة' : '214 invoices',
      children: [
        for (var at = 0; at < 24; at++)
          Swipe(
            key: ValueKey(at),
            onward: Answer(ar ? 'ذكّر' : 'Remind', Signs.send, () async => false),
            child: EntryRow(
              name: at.isEven ? 'Al Rimal Trading Co.' : 'شركة الأفق الطبية',
              about: 'INV/2026/${1200 - at}',
              state: at % 3 == 0 ? NewsMark(ar ? 'متأخرة' : 'Late', news: News.watch) : null,
              figureText: '${(at * 379) % 900 + 12}.250',
              onTap: () {},
            ),
          ),
      ],
    ),
  ],
);
