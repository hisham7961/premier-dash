/// The figures of one period as its books hold them: what the checks made of them, the bank and
/// cash accounts with the bank's own statement beside them, and the tax with the paper behind it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'closing_finding_screen.dart';
import 'filing_pieces.dart' show openReport;
import 'legal_modules.dart';
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart';

class ClosingFigures extends StatelessWidget {
  const ClosingFigures({super.key, required this.desk, required this.one, this.beside = const []});

  final Desk desk;
  final Json one;

  /// What the page knows of the period besides, last on a phone and beside the checks in a window.
  final List<Widget> beside;

  int get _id => idOf(one['id']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Sides([
      _Checks(desk: desk, one: one),
      AsyncSection<Json>(
        title: strings('legal.closing.bank.title'),
        load: () => desk.closing.bankAndCash(_id),
        builder: (context, answer) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            _BankAndCash(answer),
            if (mapOrNull(answer['statements']) case final statements?) _Statements(statements),
          ],
        ),
      ),
      Aside(
        AsyncSection<Json>(
          title: strings('legal.closing.tax.title'),
          load: () => desk.closing.tax(_id),
          builder: (context, answer) => _Tax(answer, desk: desk),
        ),
      ),
      Aside(
        AsyncSection<Json>(
          title: strings('legal.closing.paper.title'),
          load: () => desk.closing.taxWorkingPaper(_id),
          builder: (context, answer) => _WorkingPaper(answer, desk: desk, one: one),
        ),
      ),
      for (final piece in beside) Aside(piece),
    ]);
  }
}

/// A piece with nothing to draw: its name, and why.
class _Without extends StatelessWidget {
  const _Without(this.title, this.why);

  final String title;
  final String? why;

  @override
  Widget build(BuildContext context) => RowPanel(
    title: title,
    about: why ?? Strings.of(context)('metric.unavailable'),
    children: const [],
  );
}

Decimal? _amountOf(Metric metric) => metric.isAvailable ? Decimal.tryParse(metric.raw) : null;

double? _numberOf(Metric metric) => metric.isAvailable ? double.tryParse('${metric.raw}') : null;

double _lengthOf(Metric metric) => (_numberOf(metric) ?? 0).abs();

Measure _measureOf(Iterable<Metric> metrics) {
  final first = metrics.where((metric) => metric.isAvailable).firstOrNull;

  return Measure(currency: first?.currency, decimals: first?.decimals);
}

/// Why figures of a piece are missing, once for all of them.
List<String> _whyMissing(BuildContext context, List<(String, Metric)> figures) => [
  for (final note in figureNotes(figures, Strings.of(context))) note.said(Strings.of(context)),
];

/// What each check made of the period's books: every check beside the others, then what was found with who has answered for it. The
/// checks that found nothing are one row, opened by whoever wants their names.
class _Checks extends StatelessWidget {
  const _Checks({required this.desk, required this.one});

  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final ledger = mapOf(mapOf(one['readiness'])['reconciliation']);
    final findings = rowsOf(ledger['findings']);
    final notMade = rowsOf(ledger['not_checked']);
    final gaps = rowsOf(ledger['gaps']);
    final withheld = [
      for (final row in rowsOf(ledger['withheld']))
        ?inLanguage(strings, row['label'], row['label_ar']),
    ];
    String said(String key, [Json? args]) => strings('legal.closing.checks.$key', args);
    String? words(Json row, String key) => inLanguage(strings, row[key], row['${key}_ar']);
    String name(Json row) => words(row, 'label') ?? '';
    int count(Json row) => (row['affected'] as num?)?.toInt() ?? 0;

    final found = [...findings.where((row) => row['status'] != 'clean')]
      // What nobody has answered for comes first.
      ..sort(
        (a, b) => (a['explanation'] == null ? 0 : 1).compareTo(b['explanation'] == null ? 0 : 1),
      );
    final clean = findings.where((row) => row['status'] == 'clean').toList();
    final columns = [
      for (final row in found)
        CheckColumn(
          name(row),
          row['explanation'] == null ? CheckIs.notable : CheckIs.informational,
          strings.plural('legal.closing.checks.found', count(row)),
          found: count(row),
        ),
      for (final row in clean) CheckColumn(name(row), CheckIs.clean, said('clean')),
      for (final row in notMade)
        if (row['nothing_to_check'] == true)
          CheckColumn(name(row), CheckIs.nothing, said('nothing'))
        else
          CheckColumn(name(row), CheckIs.notMade, said('notChecked')),
    ];

    return RowPanel(
      title: said('title'),
      about: [
        if (ledger['read_at'] != null)
          said('readAt', {'date': isolated(formats.date(formats.dayOn('${ledger['read_at']}')))}),
        for (final gap in gaps) ?words(gap, 'reason'),
        if (withheld.isNotEmpty)
          said('withheld', {'names': formats.list(withheld)})
        else if (findings.isEmpty && notMade.isEmpty && gaps.isEmpty)
          ?words(ledger, 'reason'),
      ].join('\n'),
      children: [
        if (columns.length > 1)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: CheckSkyline(
              columns,
              says: said('title'),
              high: 64,
              names: {
                CheckIs.notable: said('unexplained'),
                CheckIs.informational: said('explained'),
                CheckIs.clean: said('clean'),
                CheckIs.nothing: said('nothing'),
                CheckIs.notMade: said('notChecked'),
              },
            ),
          ),
        for (final finding in found)
          _found(context, strings, finding, name(finding), count(finding)),
        // One that could not be made has not found nothing: it never joins the clean ones.
        for (final row in notMade)
          EntryRow(
            name: name(row),
            state: NewsMark(
              said(row['nothing_to_check'] == true ? 'nothing' : 'notChecked'),
              news: row['nothing_to_check'] == true || row['required'] == false
                  ? News.calm
                  : News.watch,
            ),
            about: [
              ?words(row, 'reason'),
              // One that needs what the business may not keep is said, and nobody has to wait for it.
              if (row['required'] == false && row['nothing_to_check'] != true) said('holdsNothing'),
            ].join(' '),
          ),
        if (clean.isNotEmpty)
          EntryRow(
            name: said(found.isEmpty && notMade.isEmpty ? 'every' : 'others'),
            about: said('clean'),
            figureText: strings.plural('legal.closing.checks.counted', clean.length),
            goesOn: true,
            onTap: () => _open(context, ClosingCleanChecksScreen(checks: clean)),
          ),
      ],
    );
  }

  Widget _found(BuildContext context, Strings strings, Json finding, String name, int count) {
    final amount = Decimal.tryParse(finding['amount']);
    final isWorth = amount != null && finding['currency'] != null;
    final written = strings.plural('legal.closing.checks.found', count);

    return EntryRow(
      name: name,
      about: together(strings, [
        if (isWorth) written,
        isWorth
            ? amidLine(findingAnswer(strings, formatsOf(context), finding))
            : findingAnswer(strings, formatsOf(context), finding),
      ]),
      figure: isWorth
          ? Measure(
              currency: '${finding['currency']}',
              decimals: (finding['decimals'] as num?)?.toInt(),
            ).digits(amount, size: FigureSize.row)
          : null,
      figureText: isWorth ? null : written,
      goesOn: true,
      onTap: () => _open(
        context,
        ClosingFindingScreen(desk: desk, period: idOf(one['id']), check: '${finding['key']}'),
      ),
    );
  }

  /// A finding is answered for on its own page, so the period is read again once that is closed.
  static Future<void> _open(BuildContext context, Widget page) async {
    final record = RecordPage.of(context);
    await openPage<void>(context, page);
    if (record.mounted) await record.again();
  }
}

/// What the books say of each bank and cash account: its balance on one scale with the others and what of it is not matched yet. What
/// it began with and what came in and went out opens under it. What the bank's own statement says stands in a piece of its own.
class _BankAndCash extends StatelessWidget {
  const _BankAndCash(this.answer);

  final Json answer;

  static const _moved = {'opening': 'opening', 'moneyIn': 'money_in', 'moneyOut': 'money_out'};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final accounts = rowsOf(answer['journals']);
    final about = mapOf(answer['what_this_is']);
    String said(String key) => strings('legal.closing.bank.$key');

    if (answer['state'] != 'ok' || accounts.isEmpty) {
      return _Without(
        said('title'),
        answer['state'] == 'ok'
            ? said('none')
            : inLanguage(strings, answer['reason'], answer['reason_ar']),
      );
    }

    final most = accounts
        .map((account) => _lengthOf(Metric.from(account['recorded_balance'])))
        .fold(0.0, math.max);

    return RowPanel(
      title: said('title'),
      // What every balance here is, and why one is missing, once for all of them.
      about: said('balance'),
      foot: ProseText(
        {
          ..._whyOf(context, strings, accounts),
          ?inLanguage(strings, about['en'], about['ar']),
        }.join('\n'),
        style: context.type.bodySmall,
      ),
      children: [
        for (final (at, account) in accounts.indexed)
          _account(context, strings, account, most: most, isFirst: at == 0),
      ],
    );
  }

  /// Why a figure of an account is missing, once for all accounts it is missing of, and with their names where others have it.
  List<String> _whyOf(BuildContext context, Strings strings, List<Json> accounts) {
    final formats = formatsOf(context);
    final whose = <String, List<String>>{};
    for (final account in accounts) {
      final whys = _whyMissing(context, [
        (strings('legal.closing.bank.balance'), Metric.from(account['recorded_balance'])),
        (strings('legal.closing.bank.unmatched'), Metric.from(account['not_matched_yet'])),
      ]);
      for (final why in whys) {
        (whose[why] ??= []).add(_nameOf(strings, account));
      }
    }

    return [
      for (final MapEntry(key: why, value: names) in whose.entries)
        names.length == accounts.length ? why : formats.facts([formats.list(names), amidLine(why)]),
    ];
  }

  static String _nameOf(Strings strings, Json account) => isolated(
    inLanguage(strings, account['name'], account['name_ar']) ?? '${account['code'] ?? ''}',
  );

  Widget _account(
    BuildContext context,
    Strings strings,
    Json account, {
    required double most,
    required bool isFirst,
  }) {
    String said(String key) => strings('legal.closing.bank.$key');
    final balance = Metric.from(account['recorded_balance']);
    final unmatched = Metric.from(account['not_matched_yet']);
    final moved = {
      for (final MapEntry(:key, :value) in _moved.entries) key: Metric.from(account[value]),
    };
    final whyToo = _whyMissing(context, [
      for (final MapEntry(:key, :value) in moved.entries) (said(key), value),
    ]);

    return FoldRow(
      name: _nameOf(strings, account),
      isOpen: isFirst,
      about: unmatched.isAvailable
          ? '${said('unmatched')}: ${_measureOf([unmatched]).write(_amountOf(unmatched))}'
          : null,
      figure: Figure(balance, size: FigureSize.head),
      beneath: most == 0
          ? null
          : InHue(
              (hues) => hues.sky,
              child: ExcludeSemantics(
                child: Bullet(value: _lengthOf(balance), of: most),
              ),
            ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          InHue(
            (hues) => hues.sky,
            child: Builder(
              builder: (context) => Bars([
                for (final MapEntry(:key, :value) in moved.entries)
                  Bar(
                    said(key),
                    _amountOf(value),
                    length: _lengthOf(value),
                    news: switch (key) {
                      'moneyIn' => context.hues.teal.hue,
                      'moneyOut' => context.hues.coral.hue,
                      _ => null,
                    },
                  ),
              ], measure: _measureOf(moved.values)),
            ),
          ),
          for (final words in whyToo) ProseText(words, style: context.type.bodySmall),
        ],
      ),
    );
  }
}

/// What the bank's own statement says each account held at the end of each month, drawn over what the books say on one scale, with what
/// lies between them. An account without a statement says so.
class _Statements extends StatelessWidget {
  const _Statements(this.answer);

  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer['rows']);
    final title = strings('legal.closing.statements.title');

    if (answer['state'] != 'ok' || rows.isEmpty) {
      return _Without(
        title,
        answer['state'] == 'ok'
            ? strings('legal.closing.bank.none')
            : inLanguage(strings, answer['reason'], answer['reason_ar']),
      );
    }

    return RowPanel(
      title: title,
      children: [for (final row in rows) _account(context, strings, row)],
    );
  }

  Widget _account(BuildContext context, Strings strings, Json row) {
    final (bank, books) = (Metric.from(row['bank']), Metric.from(row['books']));
    final difference = Metric.from(row['difference']);
    final isApart = _lengthOf(difference) > 0;
    // The same difference stands at every later month end, so what is new in this month is said apart.
    final arose =
        mapOrNull(row['arose']) != null &&
        mapOf(row['arose'])['value'] != mapOf(row['difference'])['value'];
    String said(String key) => strings('legal.closing.statements.$key');
    final sides = [if (bank.isAvailable) ('bank', bank), if (books.isAvailable) ('books', books)];
    final isDrawn = sides.length == 2 && sides.every((side) => (_numberOf(side.$2) ?? -1) >= 0);
    final most = math.max(_lengthOf(bank), _lengthOf(books));

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.three),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          EntryRow(
            name: isolated(
              inLanguage(strings, row['name'], row['name_ar']) ??
                  '${row['code'] ?? said('unnamed')}',
            ),
            about: '${said('day')} ${isolated(formatsOf(context).date('${row['on_date']}'))}',
            under: bank.isAvailable ? said('difference') : null,
            figure: bank.isAvailable
                ? Figure(difference, tone: isApart ? context.hues.amber.ink : null)
                : null,
          ),
          for (final (at, (name, metric)) in sides.indexed) ...[
            if (at > 0) const SizedBox(height: Space.one),
            NameAndFigure(
              least: 0,
              way: Directionality.of(context),
              children: [
                ProseText(said(name), style: context.type.bodyMedium),
                Figure(metric),
              ],
            ),
            if (isDrawn && most > 0)
              InHue(
                (hues) => hues.sky,
                child: ExcludeSemantics(
                  child: Bullet(
                    value: _lengthOf(metric),
                    of: most,
                    gapTo: isApart && _lengthOf(metric) < most ? most : null,
                  ),
                ),
              ),
          ],
          if (arose) EntryRow(name: said('arose'), figure: Figure(Metric.from(row['arose']))),
          for (final words in _whyMissing(context, [(said('bank'), bank), (said('books'), books)]))
            ProseText(words, style: context.type.bodySmall),
        ],
      ),
    );
  }
}

/// The tax the books recorded, one bar an amount, and how far that is from what approved rules give.
class _Tax extends StatelessWidget {
  const _Tax(this.answer, {required this.desk});

  final Json answer;
  final Desk desk;

  static const _recorded = ['charged', 'collected', 'recoverable', 'paid', 'outstanding'];

  /// Every figure missing for one reason, which is the reader's role or books that say nothing of tax:
  /// it is said once.
  static String? _shut(Strings strings, Iterable<Metric> figures) {
    final reasons = {
      for (final metric in figures)
        const ['not_permitted', 'not_said_by_own_entries'].contains(metric.reason)
            ? metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'))
            : null,
    };

    return reasons.length == 1 ? reasons.single : null;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.closing.tax.$key');
    final estimate = Metric.from(mapOf(answer['modelled'])['output_tax']);
    final recorded = {
      for (final key in _recorded) key: Metric.from(mapOf(answer['recorded'])[key]),
    };
    // A difference needs both sides, and says nothing where one of them is missing.
    final difference = estimate.isAvailable
        ? Metric.from(mapOf(answer['difference'])['output_tax'])
        : null;
    final entity = mapOf(answer['legal_entity'])['id'];
    final shut = _shut(strings, recorded.values);
    final shutToo = _shut(strings, [estimate, ?difference]);
    final more = entity != null && desk.auth.opens(LegalModule.taxPosition)
        ? WordLink(
            said('more'),
            onPressed: () {
              desk.filters.legal.chooseEntity(idOf(entity));
              openPage<void>(context, LegalModule.taxPosition.screen(desk.auth, desk.filters));
            },
          )
        : null;
    final why = [
      if (shut == null)
        for (final note in figureNotes(
          [for (final MapEntry(:key, :value) in recorded.entries) (said(key), value)],
          strings,
          basis: true,
        ))
          note.said(strings),
      if (shutToo == null)
        ..._whyMissing(context, [
          (said('estimate'), estimate),
          if (difference != null) (said('difference'), difference),
        ])
      else if (shutToo != shut)
        '${said('estimate')}: $shutToo',
    ];
    // What was recorded of each, and the estimate under it, on one scale.
    final most = [...recorded.values, estimate].map(_lengthOf).fold(0.0, math.max);

    return Tile(
      title: said('title'),
      about: shut,
      child: shut != null && shutToo != null && why.isEmpty && more == null
          ? const SizedBox.shrink()
          : InHue(
              (hues) => hues.sky,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (shut == null)
                    for (final MapEntry(:key, :value) in recorded.entries)
                      _amount(said(key), value, most),
                  if (shutToo == null) _amount(said('estimate'), estimate, most, isNotYet: true),
                  if (shutToo == null && difference != null)
                    EntryRow(name: said('difference'), figure: Figure(difference, signed: true)),
                  for (final words in why)
                    Padding(
                      padding: const EdgeInsets.only(top: Space.one),
                      child: ProseText(words, style: context.type.bodySmall),
                    ),
                  if (more != null) Align(alignment: AlignmentDirectional.centerStart, child: more),
                ],
              ),
            ),
    );
  }

  /// A bar where there is something to draw, else its line alone.
  static Widget _amount(String name, Metric metric, double most, {bool isNotYet = false}) =>
      _lengthOf(metric) == 0
      ? EntryRow(name: name, figure: Figure(metric))
      : Bars(
          [Bar(name, _amountOf(metric), length: _lengthOf(metric), isNotYet: isNotYet)],
          measure: _measureOf([metric]),
          most: most,
        );
}

/// Each tax the documents of the period carry, by the rate it was recorded under, and what they come to.
class _WorkingPaper extends StatelessWidget {
  const _WorkingPaper(this.answer, {required this.desk, required this.one});

  final Json answer;
  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final lines = rowsOf(answer['lines']);
    final register = mapOrNull(answer['register']);
    final total = Metric.from(mapOf(answer['totals'])['tax_net']);
    String said(String key) => strings('legal.closing.paper.$key');

    if (answer['state'] != 'ok' || lines.isEmpty) {
      return _Without(
        said('title'),
        answer['state'] == 'ok'
            ? said('none')
            : inLanguage(strings, answer['reason'], answer['reason_ar']),
      );
    }

    String about(Json line) {
      final base = Metric.from(line['base']);

      return together(strings, [
        said(line['direction'] == 'collected' ? 'collected' : 'paidOn'),
        if (line['recorded_rate'] case final rate?)
          '${amidLine(said('rate'))}: ${isolated('$rate')}',
        '${amidLine(said('base'))}: '
            '${base.isAvailable ? _measureOf([base]).write(_amountOf(base)) : strings('metric.unavailable')}',
        '${amidLine(said('records'))}: '
            '${isolated(formatsOf(context).count(line['postings'] as num?))}',
      ]);
    }

    return RowPanel(
      title: said('title'),
      foot: register != null && (desk.auth.user?.opens('reports') ?? false)
          ? Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink(
                said('register'),
                onPressed: () => openReport(
                  context,
                  desk,
                  '${register['report']}',
                  company: idOf(one['company_id']),
                  from: '${register['from']}',
                  to: '${register['to']}',
                ),
              ),
            )
          : null,
      children: [
        EntryRow(
          name: said('total'),
          about: _whyMissing(context, [(said('total'), total)]).join(' '),
          figure: Figure(total, size: FigureSize.head),
        ),
        if (answer['lines_agree_with_totals'] == false)
          SaidText((text: said('disagree'), tone: Urgency.danger)),
        for (final line in lines)
          EntryRow(
            name: isolated('${line['tax']}'),
            about: about(line),
            figure: Figure(Metric.from(line['amount'])),
          ),
      ],
    );
  }
}
