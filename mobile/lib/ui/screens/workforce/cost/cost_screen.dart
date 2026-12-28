/// One month of what an office cost: what was charged, estimated and held apart, what waits for money, the
/// limits, what the month may come to, where it went, and what these figures leave out.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/cost_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/choice_menu.dart';
import '../../../widgets/figures.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText, shareDownload;
import '../../strategy/parts/words.dart' show countOf;
import '../closed_office.dart' show listOfActs;
import '../parts/amounts.dart';
import '../parts/asking.dart';
import '../parts/further_pages.dart';
import '../parts/moments.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'cost_parts.dart';
import 'cost_words.dart';

class CostScreen extends StatefulWidget {
  const CostScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// The month and the way a link named.
  final Map<String, String> start;

  @override
  State<CostScreen> createState() => _CostScreenState();
}

class _CostScreenState extends State<CostScreen> {
  late String? _month = widget.start['month'];
  late String _way = costWays.contains(widget.start['by']) ? widget.start['by']! : costWays.first;

  VoidCallback? _tap(BuildContext context, OfficeSubject office, String link) => workforceLink(
    context,
    '$link${link.contains('?') ? '&' : '?'}office=${office.desk.office}',
    auth: widget.auth,
    filters: widget.filters,
  );

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.costs',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final costs = CostRepository(office.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey(_month),
          rows: 7,
          panel: true,
          load: () => costs.month(_month),
          builder: (context, now) => _ofTheMonth(context, office, costs, now),
        ),
      ];
    },
  );

  Widget _ofTheMonth(BuildContext context, OfficeSubject office, CostRepository costs, Json now) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, key, args);
    final period = mapOf(now['period']);
    final isNow = period['month'] == period['now'];
    final may = listOfActs(now);
    final limits = rowsOf(now['limits']);
    final notes = [
      if (now['watching'] case final said?)
        inLanguage(strings, mapText(said, 'en'), mapText(said, 'ar')) ?? '',
      for (final key in const ['apart', 'late', 'ledger']) t('notes.$key'),
      for (final what in listOf(now['not_measured'])) t('notes.not_measured.$what'),
      t('notes.digits'),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (now['pays_for_something'] != true)
          NoteBox(
            title: t('off.title'),
            lines: [t('off.body')],
            action: switch (_tap(context, office, '/workforce/costs/budgets')) {
              final open? => TextButton(
                onPressed: open,
                child: Text(t(may.contains('ask') ? 'off.set' : 'off.see')),
              ),
              null => null,
            },
          ),
        ChoiceMenu<String>(
          label: t('month'),
          value: '${period['month']}',
          choices: [for (final month in monthsOf(period)) (month, monthSaid(context, month))],
          onChanged: (month) => setState(() => _month = month == period['now'] ? null : month),
        ),
        _Lead(now, month: monthSaid(context, period['month'])),
        if (may.contains('file'))
          Builder(
            builder: (context) => ActBar(first: _takeAFile(context, costs, now), firm: false),
          ),
        if (isNow) ...[
          WaitingForMoney(now, tap: (link) => _tap(context, office, link)),
          SectionCard(
            title: t('limits.title'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                if (limits.isEmpty) ProseText(t('limits.none')) else LimitLines(limits),
                QuietLine(t('limits.others')),
              ],
            ),
          ),
          _Outlook(mapOf(now['outlook'])),
        ],
        _WhereItWent(
          costs,
          month: _month,
          way: _way,
          onWay: (way) => setState(() => _way = way),
          tap: (link) => _tap(context, office, link),
        ),
        if (mapOrNull(now['division']) case final division?)
          _Division(division, costs: costs, office: office, mayDivide: may.contains('divide')),
        _Savings(mapOf(now['savings'])),
        FurtherPages(
          const ['workforce.costs.budgets', 'workforce.costs.lines', 'workforce.costs.load'],
          office: office,
          auth: widget.auth,
          filters: widget.filters,
          asking: {
            if (_month case final month?) 'workforce.costs.lines': {'month': month},
          },
        ),
        ExplainNotes(notes, title: t('notes.title')),
      ],
    );
  }

  /// The month of this page as a file, told apart in the way that is chosen on it.
  PageAct _takeAFile(BuildContext context, CostRepository costs, Json now) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'file.$key', args);
    final month = '${mapOf(now['period'])['month']}';

    return askAct(
      t('title'),
      body: t(mapOrNull(now['division']) == null ? 'body' : 'bodyOfGroup', {
        'month': monthSaid(context, month),
        'way': costSay(strings, 'ways.$_way'),
      }),
      action: t('make'),
      done: t('saved'),
      held: {'format': _formats.first},
      asks: () async =>
          (_) => [
            FormAsk.choice('format', t('format'), [
              for (final one in _formats) (one, t('formats.$one'), null),
            ], required: true),
          ],
      send: (answers) async {
        final format = '${answers['format']}';
        final file = await costs.file(format, by: _way, month: month);
        final token = Uri.tryParse('${file['download_url'] ?? ''}')?.pathSegments.lastOrNull ?? '';

        if (token.isNotEmpty && context.mounted) {
          await shareDownload(
            context,
            widget.auth,
            '/exports/download/$token',
            'costs-$month.$format',
          );
        }
      },
    );
  }
}

const _formats = ['pdf', 'xlsx', 'csv'];

/// What the month came to, in its three parts, and in the currency of the company beside it.
class _Lead extends StatelessWidget {
  const _Lead(this.now, {required this.month});

  final Json now;
  final String month;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'lead.$key', args);
    final spent = mapOf(now['spent']);
    final digits = digitsFor([for (final part in costParts) spent[part]]);
    final isSomething = sizeOf(spent['total']) > 0;
    final beside = mapOrNull(spent['beside']);
    final used = usedFacts(context, mapOf(now['used']));
    int many(String key) => spent[key] as int? ?? 0;

    return LeadFigure(
      label: t('spent', {'month': month}),
      statement: isSomething ? null : t('nothing'),
      metric: Metric.from({
        'state': 'ok',
        'value': spent['total'],
        'currency': now['currency'],
        'decimals': digits,
      }),
      answer: [
        if (isSomething && beside != null)
          ProseText(
            t('beside', {
              'amount': amountSaid(context, beside['amount'], beside['currency']),
              'day': dayOf(context, beside['rate_on']),
            }),
          ),
        if (isSomething) SpentParts({...spent}..remove('total'), decimals: digits),
        if (many('not_billed') case final n when n > 0)
          QuietLine(strings.plural('workforce.cost.lead.notBilled', n)),
        if (many('billed_late') case final n when n > 0)
          QuietLine(strings.plural('workforce.cost.lead.billedLate', n)),
      ],
      scope: used,
    );
  }
}

/// What the month may come to, by real use alone and with what it rests on. Too little use is said, and no
/// figure stands for it.
class _Outlook extends StatelessWidget {
  const _Outlook(this.outlook);

  final Json outlook;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'outlook.$key', args);
    final (basis, needs) = (mapOrNull(outlook['basis']), mapOrNull(outlook['needs']));
    final digits = digitsFor([outlook['amount'], outlook['low'], outlook['high']]);
    String money(Object? amount) => amountSaid(context, amount, 'USD', digits: digits);
    String count(Object? many) => countOf(context, many);
    // Days and calls in words, so that one day is no "1 days".
    Map<String, Object?> over(Json of) => {
      for (final (key, words) in const [('days', 'nDays'), ('calls', 'nCalls')])
        key: strings.plural('workforce.cost.outlook.$words', (of[key] as num? ?? 0).toInt()),
    };

    if (outlook['state'] != 'estimated') {
      return SectionCard(
        title: t('title'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 6,
          children: [
            ProseText(
              inLanguage(
                    strings,
                    mapText(outlook['said'], 'text'),
                    mapText(outlook['said'], 'text_ar'),
                  ) ??
                  notPriced(strings),
            ),
            if (needs != null) QuietLine(t('needs', over(needs))),
            if (basis != null) QuietLine(t('had', over(basis))),
          ],
        ),
      );
    }

    return SectionCard(
      title: t('title'),
      subtitle: t('about'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Wrap(
            spacing: 8,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              MoneyText(
                outlook['amount'],
                currency: 'USD',
                decimals: digits,
                style: Theme.of(context).textTheme.titleLarge,
              ),
              Text(
                costSay(strings, 'parts.estimated'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ],
          ),
          if (outlook['low'] != null && outlook['high'] != null)
            ProseText(t('range', {'low': money(outlook['low']), 'high': money(outlook['high'])})),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              FactRow(t('soFar'), value: money(outlook['so_far'])),
              FactRow(t('days'), value: count(outlook['days_left'])),
            ],
          ),
          if (basis != null)
            QuietLine(
              t('basis', {
                ...over(basis),
                'from': dayOf(context, basis['from']),
                'to': dayOf(context, basis['to']),
              }),
            ),
          for (final key in listOf(outlook['assumes'])) QuietLine(t('assumes.$key')),
        ],
      ),
    );
  }
}

/// The month told apart by one thing at a time, the dearest first, each with the way to its calls.
class _WhereItWent extends StatelessWidget {
  const _WhereItWent(
    this.costs, {
    required this.month,
    required this.way,
    required this.onWay,
    required this.tap,
  });

  final CostRepository costs;
  final String? month;
  final String way;
  final ValueChanged<String> onWay;
  final VoidCallback? Function(String link) tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => costSay(strings, 'by.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        ChoiceMenu<String>(
          label: t('choose'),
          value: way,
          choices: [for (final one in costWays) (one, costSay(strings, 'ways.$one'))],
          onChanged: (one) => onWay(one ?? way),
        ),
        AsyncSection<Json>(
          key: ValueKey(way),
          rows: 4,
          load: () => costs.by(way, month),
          builder: (context, answer) {
            final rows = rowsOf(answer['rows']);
            final all = [for (final row in rows) mapOf(row['spent'])];
            final digits = digitsFor([
              for (final spent in all)
                for (final part in costParts) spent[part],
            ]);
            final most = all.fold(0.0, (most, one) {
              final size = sizeOf(one['total']);

              return size > most ? size : most;
            });

            return RowsCard(
              title: t('title'),
              note: t('note'),
              empty: t('none'),
              head: [if (rows.isNotEmpty) const PartsKey()],
              most: 8,
              rows: [
                for (final row in rows)
                  _spentRow(context, row, digits, most, '${answer['by'] ?? way}'),
              ],
            );
          },
        ),
      ],
    );
  }

  Widget _spentRow(BuildContext context, Json row, int digits, double most, String by) {
    final strings = Strings.of(context);
    final spent = mapOf(row['spent']);

    return RowTile(
      title: costCalled(strings, by, row['of'], row),
      figure: DollarText(spent['total'], digits: digits),
      onTap: row['of'] == null
          ? null
          : tap(
              Uri(
                path: '/workforce/costs/lines',
                queryParameters: {'month': ?month, 'of_$by': '${row['of']}'},
              ).toString(),
            ),
      children: [
        PartsBar(spent, most: most),
        Text(
          together(strings, [
            for (final part in costParts)
              if (sizeOf(spent[part]) > 0)
                '${costSay(strings, 'parts.$part')}: ${amountSaid(context, spent[part], 'USD', digits: digits)}',
            '${costSay(strings, 'used.calls')}: ${isolated(countOf(context, row['calls']))}',
          ]),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }
}

/// How a group divides what its office spent among its companies: the rule of today, its parts, and what stays
/// undivided.
class _Division extends StatelessWidget {
  const _Division(
    this.division, {
    required this.costs,
    required this.office,
    required this.mayDivide,
  });

  final Json division;
  final CostRepository costs;
  final OfficeSubject office;
  final bool mayDivide;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'division.$key', args);
    final rule = mapOrNull(division['rule']);
    final parts = rule?['how'] == 'by_parts' ? mapOf(rule!['parts']) : const <String, dynamic>{};
    final shares = rowsOf(division['shares']);
    final digits = digitsFor([
      for (final one in shares) one['amount'],
      division['undivided'],
      division['total'],
    ]);

    return RowsCard(
      title: t('title'),
      note: rule == null
          ? t('noRule')
          : t('since', {'how': t('hows.${rule['how']}'), 'day': dayOf(context, rule['from_on'])}),
      head: [
        if (rule?['by'] case final by?) QuietLine(t('by', {'name': isolated('$by')})),
        if (rule?['because'] case final String because when because.isNotEmpty) QuoteText(because),
        for (final one in rowsOf(division['ahead']))
          QuietLine(
            t('ahead', {
              'how': amidLine(t('hows.${one['how']}')),
              'day': dayOf(context, one['from_on']),
            }),
          ),
      ],
      rows: [
        for (final one in shares)
          RowTile(
            title: isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
            figure: DollarText(one['amount'], digits: digits),
            lines: [
              if (parts['${one['company']}'] case final part?)
                '${t('part')}: ${isolated(countOf(context, part))}',
            ],
          ),
        if (sizeOf(division['undivided']) != 0)
          RowTile(
            title: t('undivided'),
            figure: DollarText(division['undivided'], digits: digits),
          ),
      ],
      foot: [
        FactRow(t('total'), child: DollarText(division['total'], digits: digits)),
        if (mayDivide) Builder(builder: (context) => ActBar(first: _change(context), firm: false)),
      ],
    );
  }

  PageAct _change(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'division.$key', args);
    final companies = rowsOf(office.office['companies']);

    return askAct(
      t('change'),
      body: t('changeBody'),
      action: t('changeAct'),
      done: t('done'),
      held: {'how': 'equal'},
      asks: () async {
        final today = DateTime.tryParse('${(await costs.choices())['today']}');

        return (answers) => [
          FormAsk.choice('how', t('how'), [
            for (final how in const ['equal', 'by_parts', 'undivided']) (how, t('hows.$how'), null),
          ], required: true),
          if (answers['how'] == 'by_parts')
            for (final one in companies)
              FormAsk.words(
                'part_${one['id']}',
                t('partOf', {
                  'name': isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
                }),
                required: true,
                number: true,
              ),
          FormAsk.day('from_on', t('from'), hint: t('fromHint'), required: true, from: today),
          noteAsk('because', costSay(strings, 'ask.because')),
        ];
      },
      send: (answers) => costs.divide({
        'how': answers['how'],
        'from_on': answers['from_on'],
        'because': '${answers['because']}'.trim(),
        if (answers['how'] == 'by_parts')
          'parts': {
            for (final one in companies)
              '${one['id']}': num.tryParse('${answers['part_${one['id']}']}'.trim()),
          },
      }),
    );
  }
}

/// What was done without paying, and a model that measured as well for less. It proposes; nothing is changed
/// here.
class _Savings extends StatelessWidget {
  const _Savings(this.savings);

  final Json savings;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => costSay(strings, 'savings.$key');
    final cheaper = rowsOf(savings['cheaper_models']);
    final again = mapOf(savings['not_paid_again']);
    final open = again['not_known'] as int? ?? 0;
    final digits = digitsFor([again['charged'], again['estimated']]);
    String amount(String key) => amountSaid(context, again[key], again['currency'], digits: digits);

    return RowsCard(
      title: t('title'),
      head: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final (key, label) in const [
              ('orders_done', 'done'),
              ('orders_without_a_model', 'without'),
              ('results_used_again', 'again'),
            ])
              FactRow(t(label), value: countOf(context, savings[key])),
          ],
        ),
        if ((again['of_uses'] as int? ?? 0) > 0)
          QuietLine(
            costSay(strings, 'savings.saved', {
              'charged': amount('charged'),
              'estimated': amount('estimated'),
            }),
          ),
        if (open > 0) QuietLine(strings.plural('workforce.cost.savings.notKnown', open)),
        if (cheaper.isEmpty)
          QuietLine(t('none'))
        else
          Text(t('cheaper'), style: Theme.of(context).textTheme.titleSmall),
      ],
      rows: [for (final one in cheaper) _proposal(context, one)],
      foot: [if (cheaper.isNotEmpty) QuietLine(t('change'))],
    );
  }

  Widget _proposal(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key) => costSay(strings, 'savings.$key');
    // Both prices are told in the same digits, so that they can be compared.
    String? price(Json model) => switch (model['cost_micros']) {
      final num micros => (micros / 1e6).toStringAsFixed(6),
      _ => null,
    };
    final sides = [
      for (final side in const ['now', 'proposed']) (side, mapOf(one[side])),
    ];
    final digits = digitsFor([for (final (_, model) in sides) price(model)]);
    String nameOf(Object? row) =>
        isolated(inLanguage(strings, mapOf(row)['name'], mapOf(row)['name_ar']) ?? '');

    return RowTile(
      title: nameOf(one['work']),
      lines: ['${t('answers')}: ${isolated(countOf(context, one['answers']))}'],
      children: [
        for (final (side, model) in sides)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                '${t(side)}: ${nameOf(model)}',
                style: Theme.of(context).textTheme.bodyMedium
                    ?.copyWith(fontWeight: FontWeight.w500),
              ),
              Text(
                together(strings, [
                  if (mapOf(model['quality'])['share'] case final share?)
                    '${t('quality')} ${isolated('$share%')}',
                  '${t('price')} ${amountSaid(context, price(model), 'USD', digits: digits)}',
                  if (model['measured_on'] case final on?) '${t('measured')} ${dayOf(context, on)}',
                ]),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ],
          ),
      ],
    );
  }
}
