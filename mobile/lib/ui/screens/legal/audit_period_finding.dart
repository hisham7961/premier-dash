/// What was found about one past period beside the law of its own time: how far apart its two amounts lie, what is to be
/// done or who has it in hand, and what the amounts were read from.
library;

import 'dart:math' show max;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'audit_finding_screen.dart';
import 'audit_pieces.dart';

/// The figures that are read beside each other, in a list of periods as on the page of one.
const comparedFigures = [
  ('tax_recorded', 'col.recorded'),
  ('tax_estimated', 'col.byRule'),
  ('difference', 'col.difference'),
  ('purchases_base', 'law.purchases'),
  ('purchases_without_a_country', 'law.purchasesWithoutACountry'),
];

/// What was found, in the few words its kind has.
String kindOfPeriodFinding(Strings strings, AuditRow finding) =>
    strings('legal.audit.law.type.${finding['finding_type']}');

/// What is on record and what the rule gives, for the columns of a drawing. Null where one of them is not known, or lies below
/// nought, where one scale holds no column for it.
(double recorded, double byRule)? apartOf(AuditRow finding) {
  final apart = _Apart(finding);
  if (!apart.sides.contains(_Apart._byRule)) return null;

  final (recorded, byRule) = (
    double.parse('${_valueOf(finding, 'tax_recorded') ?? 0}'),
    double.parse('${_valueOf(finding, 'tax_estimated')}'),
  );

  return recorded < 0 || byRule < 0 ? null : (recorded, byRule);
}

/// The amounts of a finding in words, or null where it has none.
String? amountsOf(Strings strings, Formats formats, AuditRow finding) {
  final said = [
    for (final (figure, label) in comparedFigures)
      if (_valueOf(finding, figure) case final amount?)
        '${strings('legal.audit.$label')} '
            '${isolated('${formats.money(amount, decimals: moneyDecimals([finding['currency_decimals']]))} ${finding['currency'] ?? ''}'.trim())}',
  ];

  return said.isEmpty ? null : said.join(strings.isArabic ? '، ' : ', ');
}

/// One period in a list: how far its two amounts lie apart, and both of them under its name.
class PeriodFindingRow extends StatelessWidget {
  const PeriodFindingRow(
    this.finding, {
    super.key,
    required this.name,
    required this.about,
    required this.onTap,
  });

  final AuditRow finding;
  final String name;
  final List<String> about;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final lead = _Apart(finding).lead;
    final others = [
      for (final one in comparedFigures)
        if (_valueOf(finding, one.$1) != null && one != lead) one,
    ];

    return EntryRow(
      name: name,
      figure: lead == null ? null : _amount(context, finding, lead.$1, FigureSize.row),
      beneath: about.isEmpty && others.isEmpty && lead == null
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final said in about) ProseText(said, style: context.type.bodySmall),
                // The figure at the end of the row is named here where it is not what lies between two amounts.
                Wrap(
                  spacing: Space.three,
                  children: [
                    if (lead != null && lead.$1 != 'difference')
                      Text(strings('legal.audit.${lead.$2}'), style: context.type.bodySmall),
                    for (final (figure, label) in others)
                      Wrap(
                        spacing: Space.one,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          Text(strings('legal.audit.$label'), style: context.type.bodySmall),
                          _amount(context, finding, figure, FigureSize.small),
                        ],
                      ),
                  ],
                ),
              ],
            ),
      goesOn: true,
      onTap: onTap,
    );
  }
}

/// The periods a finding is about, by their names.
String periodsOf(Formats formats, AuditRow finding, String Function(String key) name) =>
    formats.list([for (final key in listOf(finding['affected_periods'])) name('$key')]);

/// Opens a finding. Once somebody asked for it to be put right, or said that it was, its page is left
/// and the region around [context] is asked again: what stood there is no longer so.
Future<void> openPeriodFinding(
  BuildContext context, {
  required AuditBooks books,
  required AuditRow finding,
  required String Function(String key) name,
  required bool mayAsk,
}) {
  Future<void> done(BuildContext page, String words) async {
    sayDone(page, Strings.of(page)('legal.audit.finding.$words'));
    Navigator.of(page).pop();
    if (context.mounted) await askAgain(context);
  }

  Future<void> ask(BuildContext page) async {
    final asked = await showAct(
      page,
      CorrectionSheet(
        about: periodsOf(formatsOf(page), finding, name),
        ask: (payload) => books.calls.askAboutPeriod(countOf(finding['id']), payload),
      ),
    );
    if (asked && page.mounted) await done(page, 'asked');
  }

  return openPage<void>(
    context,
    _PeriodFindingScreen(
      books: books,
      finding: finding,
      name: name,
      onFinished: (page) => done(page, 'finished'),
      onAsk: mayAsk ? ask : null,
    ),
  );
}

class _PeriodFindingScreen extends StatelessWidget {
  const _PeriodFindingScreen({
    required this.books,
    required this.finding,
    required this.name,
    required this.onAsk,
    required this.onFinished,
  });

  final AuditBooks books;
  final AuditRow finding;

  /// What the periods of this comparison are called.
  final String Function(String key) name;

  /// The work of one of its requests was said to be done.
  final void Function(BuildContext page) onFinished;

  /// Null where this reader may not ask for anything.
  final void Function(BuildContext page)? onAsk;

  /// `Version 2025.01, 1 Jul 2025 – 30 Sep 2025`. One nothing has replaced yet says since when.
  static String _read(Strings strings, Formats formats, AuditRow rule) {
    final version = '${rule['version'] ?? ''}';
    final from = rule['from'];
    final days = switch ((from, rule['to'])) {
      (null, _) => null,
      (_, null) => strings('legal.audit.law.since', {'date': isolated(formats.date('$from'))}),
      (_, final to) => formats.range('$from', '$to'),
    };

    return [
      if (version.isNotEmpty) strings('legal.audit.law.version', {'version': isolated(version)}),
      ?days,
    ].join(strings('list.separator'));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final apart = _Apart(finding);
    final requests = rowsOf(finding['requests']);
    final asked = [for (final one in requests) ?mapOrNull(one['task'])];
    final isMine = asked.any((task) => task['may_finish'] == true);

    Widget toDo(Cuts? grip) => Tile(
      // Where it is in somebody's hands already, asking once more is no longer what the page waits for.
      rank: onAsk != null && requests.isEmpty ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.audit.finding.toDo'))),
            ProseText(
              wordsOf(strings, finding, 'remediation') ?? '',
              style: context.type.bodyLarge,
            ),
            if (onAsk case final ask?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: AuditButton(
                  strings('legal.audit.finding.ask'),
                  primary: requests.isEmpty,
                  onPressed: () => ask(context),
                ),
              ),
          ],
        ),
      ),
    );
    Widget inHand(Cuts? grip) => RequestList(
      requests,
      books: books,
      onFinished: () => onFinished(context),
      grip: grip,
      rank: isMine ? Rank.signal : Rank.usual,
    );
    final rules = rowsOf(finding['rules']);

    return AuditPage(
      title: periodsOf(formats, finding, name),
      about: strings('legal.audit.finding.one'),
      hasSides: true,
      child: Gripping(
        above: (grip) => _PeriodLead(finding, apart, grip: grip),
        below: requests.isEmpty ? toDo : inHand,
        beneath: [
          if (requests.isNotEmpty) toDo(null),
          RowPanel(
            title: strings('legal.audit.finding.how'),
            foot: const AuditStanding(),
            children: [
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: ProseText(
                  wordsOf(strings, finding, 'finding_type_description') ?? '',
                  style: context.type.bodyMedium,
                ),
              ),
              for (final (figure, label) in apart.rest)
                EntryRow(
                  name: strings('legal.audit.$label'),
                  figure: _amount(context, finding, figure, FigureSize.row),
                ),
              if (rules.isNotEmpty) ...[
                const SizedBox(height: Space.two),
                Text(strings('legal.audit.law.rules'), style: context.type.labelLarge),
                for (final rule in rules)
                  EntryRow(
                    name: wordsOf(strings, rule, 'title') ?? '—',
                    about: _read(strings, formats, rule),
                  ),
              ],
              EntryRow(
                name: strings('legal.audit.finding.confidence'),
                about: wordsOf(strings, finding, 'confidence_description'),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

Decimal? _valueOf(AuditRow finding, String figure) =>
    Decimal.tryParse(mapOf(finding['figures'])[figure]);

Widget _amount(BuildContext context, AuditRow finding, String figure, FigureSize size) => Digits(
  _valueOf(finding, figure)!,
  currency: finding['currency'] as String?,
  decimals: moneyDecimals([finding['currency_decimals']]),
  style: size.style(context),
);

/// Which of its figures a finding leads with, which two are drawn beside each other, and which are only told.
class _Apart {
  _Apart(AuditRow finding) {
    bool has(String figure) => _valueOf(finding, figure) != null;
    lead = _leads.where((one) => has(one.$1)).firstOrNull;
    isUnrecorded = finding['finding_type'] == 'nothing_on_record_of_a_tax';
    sides = switch (lead?.$1) {
      'difference' => const [_recorded, _byRule],
      'sales_base_without_a_decided_rate' => const [_withRate, _withoutRate],
      'tax_estimated' when isUnrecorded => const [_recorded, _byRule],
      _ => const <(String, String)>[],
    };
    if (lead?.$1 != 'tax_estimated' && !sides.every((side) => has(side.$1))) sides = const [];
    rest = [
      for (final one in _all)
        if (has(one.$1) && one != lead && !sides.contains(one)) one,
    ];
  }

  static const _recorded = ('tax_recorded', 'col.recorded');
  static const _byRule = ('tax_estimated', 'col.byRule');
  static const _withRate = ('sales_base_at_a_decided_rate', 'law.salesAtARate');
  static const _withoutRate = ('sales_base_without_a_decided_rate', 'law.salesWithoutARate');
  static const _unplaced = ('purchases_without_a_country', 'law.purchasesWithoutACountry');

  /// The first of these the finding has is what it is about.
  static const _leads = [
    ('difference', 'col.difference'),
    _withoutRate,
    _byRule,
    _unplaced,
    _recorded,
  ];

  static const _all = [...comparedFigures, ('sales_base', 'law.sales'), _withRate, _withoutRate];

  late final (String, String)? lead;
  late final bool isUnrecorded;
  late List<(String, String)> sides;
  late final List<(String, String)> rest;
}

/// How far apart the two amounts lie, and under it both on one scale: what is recorded whole, what a rule gives hatched, for
/// it was worked out, and in amber what lies between them. A finding without a figure says what it is in its place.
class _PeriodLead extends StatelessWidget {
  const _PeriodLead(this.finding, this.apart, {this.grip});

  final AuditRow finding;
  final _Apart apart;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final kind = kindOfPeriodFinding(strings, finding);
    final lead = apart.lead;
    final withheld = finding['figures_state'] == 'not_permitted'
        ? wordsOf(strings, finding, 'figures_reason')
        : null;

    return Tile(
      title: strings(lead == null ? 'legal.audit.found' : 'legal.audit.${lead.$2}'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (lead == null)
              Text(kind, style: FigureSize.high.words(context))
            else
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: _amount(context, finding, lead.$1, FigureSize.lead),
                ),
              ),
            if (lead != null && apart.sides.isNotEmpty) ..._sides(context, strings),
            AboveGrip(
              grip,
              child: lead != null
                  ? ProseText(kind, style: context.type.bodyMedium)
                  : withheld == null
                  ? null
                  : ProseText(withheld, style: context.type.bodyMedium),
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> _sides(BuildContext context, Strings strings) {
    final values = [
      for (final (figure, _) in apart.sides) double.parse('${_valueOf(finding, figure) ?? 0}'),
    ];
    // One scale holds no amount below nought: those are read and not drawn.
    final isDrawn = values.every((one) => one >= 0) && values.any((one) => one > 0);
    final most = values.fold<double>(0, max);

    return [
      for (final (at, (figure, label)) in apart.sides.indexed)
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            NameAndFigure(
              least: 0,
              way: Directionality.of(context),
              children: [
                Text(strings('legal.audit.$label'), style: context.type.bodyMedium),
                if (figure == apart.lead?.$1)
                  const SizedBox.shrink()
                else if (_valueOf(finding, figure) == null)
                  Text(
                    strings('legal.audit.law.stands.nothing_on_record'),
                    style: context.type.titleSmall,
                  )
                else
                  _amount(context, finding, figure, FigureSize.row),
              ],
            ),
            if (isDrawn)
              InHue(
                (hues) => figure == 'sales_base_without_a_decided_rate' ? hues.amber : hues.sky,
                child: Bullet(
                  value: values[at],
                  of: most,
                  high: 16,
                  isNotYet: figure == 'tax_estimated',
                  gapTo: apart.lead?.$1 == 'difference' ? most : null,
                ),
              ),
          ],
        ),
    ];
  }
}
