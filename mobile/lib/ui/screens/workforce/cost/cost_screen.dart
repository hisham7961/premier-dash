/// One month of what an office cost: what was charged, estimated and held apart, what waits for money, the
/// limits, what the month may come to, where it went, and what these figures leave out.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/cost_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/choice_menu.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show FoldedPart, QuoteText, shareDownload;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/led_list.dart' show LedPair;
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
    hasSides: true,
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
    final limits = isNow ? rowsOf(now['limits']) : const <Json>[];
    final waits = isNow && rowsOf(now['waits_for_a_budget']).isNotEmpty;
    final nearest = waits ? null : NearestLimit.of(limits);
    final toBudgets = _tap(context, office, '/workforce/costs/budgets');
    final others = [
      for (final one in limits)
        if (!identical(one, nearest)) one,
    ];
    final notes = [
      if (now['watching'] case final said?)
        inLanguage(strings, mapText(said, 'en'), mapText(said, 'ar')) ?? '',
      for (final key in const ['apart', 'late', 'ledger']) t('notes.$key'),
      for (final what in listOf(now['not_measured'])) t('notes.not_measured.$what'),
      t('notes.digits'),
    ];
    Widget lead(Cuts? grip) => _Lead(now, month: monthSaid(context, period['month']), grip: grip);
    final months = monthsOf(period);
    final hasLimits = others.isNotEmpty || isNow && limits.isEmpty;
    final nothingWaits = isNow && !waits
        ? [t('waits.none'), if (now['may_be_more'] == true) t('load.more')].join(' ')
        : null;
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    final Widget Function(Cuts? grip)? below = waits
        ? (grip) => WaitingForMoney(
            now,
            grip: grip,
            tap: (link) => _tap(context, office, link),
            onBudget: may.contains('ask') ? toBudgets : null,
          )
        : nearest == null
        ? null
        : (grip) => NearestLimit(nearest, grip: grip, onOpen: toBudgets);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ScopeLine([
          ScopePick(
            label: t('month'),
            value: monthSaid(context, period['month']),
            onTap: () async {
              final month = await showChoiceSheet<String>(
                context,
                title: t('month'),
                value: '${period['month']}',
                choices: [for (final one in months) (one, monthSaid(context, one), null)],
              );
              if (month != null && mounted) {
                setState(() => _month = month == period['now'] ? null : month);
              }
            },
          ),
        ]),
        if (now['pays_for_something'] != true)
          _NobodyIsPaid(says: t(may.contains('ask') ? 'off.set' : 'off.see'), onOpen: toBudgets),
        if (!isWide)
          if (below != null) LedPair(above: lead, below: below) else lead(null),
        Sides([
          // In two columns each goes on by itself, so that nothing stands empty under a low head.
          if (isWide) ...[lead(null), if (below != null) Aside(below(null))],
          if (hasLimits)
            Tile(
              title: t('limits.title'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.four,
                children: [
                  if (others.isEmpty) ProseText(t('limits.none')) else LimitLines(others),
                  if (nothingWaits case final said?) QuietLine(said),
                ],
              ),
            ),
          _WhereItWent(
            costs,
            month: _month,
            way: _way,
            onWay: (way) => setState(() => _way = way),
            tap: (link) => _tap(context, office, link),
            act: may.contains('file') ? _takeAFile(context, costs, now) : null,
            isNothing: sizeOf(mapOf(now['spent'])['total']) == 0,
          ),
          if (isNow) Aside(_Outlook(mapOf(now['outlook']), limits: limits)),
          if (mapOrNull(now['division']) case final division?)
            _Division(division, costs: costs, office: office, mayDivide: may.contains('divide')),
          Aside(_Savings(mapOf(now['savings']))),
          FurtherPages(
            const ['workforce.costs.budgets', 'workforce.costs.lines', 'workforce.costs.load'],
            office: office,
            auth: widget.auth,
            filters: widget.filters,
            asking: {
              if (_month case final month?) 'workforce.costs.lines': {'month': month},
            },
            // Where the limits have a piece of their own it stands there.
            foot: hasLimits ? null : nothingWaits,
          ),
          Aside(
            FoldedPart(
              title: t('notes.title'),
              children: [
                for (final note in [...notes, if (isNow) t('limits.others')])
                  if (note.isNotEmpty) QuietLine(note),
              ],
            ),
          ),
        ]),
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

/// That nobody may be paid here, before any figure, with the way to the first budget.
class _NobodyIsPaid extends StatelessWidget {
  const _NobodyIsPaid({required this.says, required this.onOpen});

  final String says;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            Headline(costSay(strings, 'off.title')),
            ProseText(costSay(strings, 'off.body'), style: context.type.bodyMedium),
            if (onOpen case final open?) Act(says, kind: ActKind.main, onPressed: open),
          ],
        ),
      ),
    );
  }
}

/// What the month came to on a band of its three parts, in the currency of the company beside it, and what it took beside
/// money.
class _Lead extends StatelessWidget {
  const _Lead(this.now, {required this.month, this.grip});

  final Json now;
  final String month;

  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'lead.$key', args);
        final spent = mapOf(now['spent']);
        final digits = digitsFor([for (final part in costParts) spent[part]]);
        final isSomething = sizeOf(spent['total']) > 0;
        final beside = mapOrNull(spent['beside']);
        final used = usedSaid(context, mapOf(now['used']));
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
        int many(String key) => spent[key] as int? ?? 0;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Headline(t('spent', {'month': month})),
                if (isSomething)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Digits(
                      Decimal.tryParse(spent['total']),
                      currency: 'USD',
                      decimals: digits,
                      style: FigureSize.lead.style(context),
                    ),
                  )
                else
                  Text(t('nothing'), style: FigureSize.high.words(context)),
                if (isSomething && beside != null)
                  ProseText(
                    t('beside', {
                      'amount': amountSaid(context, beside['amount'], beside['currency']),
                      'day': dayOf(context, beside['rate_on']),
                    }),
                    style: quiet,
                  ),
              ],
            ),
            if (isSomething) SpentParts(spent, decimals: digits, high: 40),
            if (many('not_billed') > 0 || many('billed_late') > 0)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (many('not_billed') case final n when n > 0)
                    ProseText(strings.plural('workforce.cost.lead.notBilled', n), style: quiet),
                  if (many('billed_late') case final n when n > 0)
                    ProseText(strings.plural('workforce.cost.lead.billedLate', n), style: quiet),
                ],
              ),
            // Beside the piece that grips into the foot these words keep to their side; where nothing was used the foot
            // keeps its room all the same, or that piece would lie over the first words of a month.
            if (used.isNotEmpty || grip != null)
              AboveGrip(grip, child: used.isEmpty ? null : Text(used, style: quiet)),
          ],
        );
      },
    ),
  );
}

/// What the month may come to, by real use alone and with what it rests on: the likely amount between the quieter and
/// the busier week, with what was spent so far on the same line. Too little use is said and drawn as the calls that are
/// there and those still wanted, and no figure stands for it.
class _Outlook extends StatelessWidget {
  const _Outlook(this.outlook, {required this.limits});

  final Json outlook;
  final List<Json> limits;

  /// Whole days and calls in words, so that one day is no "1 days".
  static Map<String, Object?> _over(Strings strings, Json of) => {
    for (final (key, words) in const [('days', 'nDays'), ('calls', 'nCalls')])
      key: strings.plural('workforce.cost.outlook.$words', (of[key] as num? ?? 0).toInt()),
  };

  @override
  Widget build(BuildContext context) => Tile(
    title: costSay(Strings.of(context), 'outlook.title'),
    child: Builder(
      builder: (context) =>
          outlook['state'] == 'estimated' ? _amount(context) : _tooLittle(context),
    ),
  );

  Widget _tooLittle(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'outlook.$key', args);
    final (basis, needs) = (mapOrNull(outlook['basis']), mapOrNull(outlook['needs']));
    final (had, wanted) = (
      (basis?['calls'] as num? ?? 0).toInt(),
      (needs?['calls'] as num? ?? 0).toInt(),
    );
    final said = inLanguage(
      strings,
      mapText(outlook['said'], 'text'),
      mapText(outlook['said'], 'text_ar'),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        ProseText(said ?? notPriced(strings), style: context.type.bodyMedium),
        if (wanted > 0 && wanted <= 40)
          ExcludeSemantics(
            child: Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (var n = 0; n < wanted; n++)
                  CountedDisc(context.hues.coral.hue, isWhole: n < had, size: 16),
              ],
            ),
          ),
        if (needs != null || basis != null)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (basis != null) QuietLine(t('had', _over(strings, basis))),
              if (needs != null) QuietLine(t('needs', _over(strings, needs))),
            ],
          ),
      ],
    );
  }

  Widget _amount(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'outlook.$key', args);
    final basis = mapOrNull(outlook['basis']);
    final digits = digitsFor([outlook['amount'], outlook['low'], outlook['high']]);
    String money(Object? amount) => amountSaid(context, amount, 'USD', digits: digits);
    final range = outlook['low'] != null && outlook['high'] != null
        ? t('range', {'low': money(outlook['low']), 'high': money(outlook['high'])})
        : null;
    final allowed = limits
        .where(
          (one) =>
              one['scope'] == 'office' &&
              one['window'] == 'month' &&
              (one['unit'] ?? 'money') == 'money' &&
              one['provider'] == null,
        )
        .firstOrNull;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Wrap(
          spacing: Space.two,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            DollarText(outlook['amount'], digits: digits, style: FigureSize.high.style(context)),
            EstimateMark(costSay(strings, 'parts.estimated')),
          ],
        ),
        if (range != null)
          ExcludeSemantics(
            child: Reach(
              low: Decimal.tryParse(outlook['low']) ?? Decimal.zero,
              high: Decimal.tryParse(outlook['high']) ?? Decimal.zero,
              likely: Decimal.tryParse(outlook['amount']),
              measure: Measure(currency: 'USD', decimals: digits),
            ),
          ),
        ProseText([t('about'), ?range].join('. '), style: context.type.bodyMedium),
        Pairs([
          (t('soFar'), money(outlook['so_far'])),
          (t('days'), countOf(context, outlook['days_left'])),
        ]),
        if (allowed != null)
          QuietLine(t('allowed', {'amount': limitSaid(context, allowed, allowed['limit'])})),
        if (basis != null || listOf(outlook['assumes']).isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (basis != null)
                QuietLine(
                  t('basis', {
                    ..._over(strings, basis),
                    'from': dayOf(context, basis['from']),
                    'to': dayOf(context, basis['to']),
                  }),
                ),
              for (final key in listOf(outlook['assumes'])) QuietLine(t('assumes.$key')),
            ],
          ),
      ],
    );
  }
}

/// The month told apart by one thing at a time, the dearest first, each with the way to its calls. The file of the month
/// is told apart in the same way, so it is taken from here.
class _WhereItWent extends StatelessWidget {
  const _WhereItWent(
    this.costs, {
    required this.month,
    required this.way,
    required this.onWay,
    required this.tap,
    required this.isNothing,
    this.act,
  });

  /// Nothing was spent in the month, which the lead of the page says: one low piece holds the two choices, and no line says
  /// it again.
  final bool isNothing;
  final CostRepository costs;
  final String? month;
  final String way;
  final ValueChanged<String> onWay;
  final VoidCallback? Function(String link) tap;
  final PageAct? act;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => costSay(strings, 'by.$key');
    final choose = ScopePick(
      label: t('choose'),
      value: costSay(strings, 'ways.$way'),
      onTap: () async {
        final one = await showChoiceSheet<String>(
          context,
          title: t('choose'),
          value: way,
          choices: [for (final one in costWays) (one, costSay(strings, 'ways.$one'), null)],
        );
        if (one != null) onWay(one);
      },
    );

    return AsyncSection<Json>(
      key: ValueKey(way),
      called: t('title'),
      rows: isNothing ? 1 : 4,
      load: () => costs.by(way, month),
      builder: (context, answer) {
        final rows = rowsOf(answer['rows']);
        final all = [for (final row in rows) mapOf(row['spent'])];
        final digits = digitsFor([
          for (final spent in all)
            for (final part in costParts) spent[part],
        ]);
        final most = all.fold(0.0, (most, one) => math.max(most, sizeOf(one['total'])));
        final kinds = {
          for (final part in costParts)
            if (all.any((one) => sizeOf(one[part]) > 0)) part: 1,
        };

        if (rows.isEmpty && isNothing) {
          return Tile(
            title: t('title'),
            child: Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                choose,
                if (act case final act?) IntrinsicWidth(child: ActBar(first: act, firm: false)),
              ],
            ),
          );
        }

        return RowPanel(
          title: t('title'),
          foot: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (rows.isNotEmpty) QuietLine(t('note')),
              if (act case final act?) ActBar(first: act, firm: false),
            ],
          ),
          children: [
            Padding(
              padding: const EdgeInsets.only(top: Space.three, bottom: Space.two),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.three,
                children: [
                  choose,
                  // With one kind in every row there is nothing to tell apart.
                  if (kinds.length > 1) PartsKey(kinds),
                ],
              ),
            ),
            if (rows.isEmpty)
              QuietLine(t('none'))
            else
              ShortList([
                for (final row in rows) _row(context, row, digits, most, '${answer['by'] ?? way}'),
              ], first: 8),
          ],
        );
      },
    );
  }

  Widget _row(BuildContext context, Json row, int digits, double most, String by) {
    final strings = Strings.of(context);
    final spent = mapOf(row['spent']);
    final parts = [
      for (final part in costParts)
        if (sizeOf(spent[part]) > 0) part,
    ];

    return EntryRow(
      name: costCalled(strings, by, row['of'], row),
      about: together(strings, [
        strings.plural('workforce.cost.outlook.nCalls', (row['calls'] as num? ?? 0).toInt()),
        // All of it charged is the usual case and has no word.
        if (parts.length > 1 || parts.any((part) => part != 'charged'))
          for (final part in parts)
            parts.length == 1
                ? amidLine(costSay(strings, 'parts.$part'))
                : '${amidLine(costSay(strings, 'parts.$part'))} '
                      '${amountSaid(context, spent[part], 'USD', digits: digits)}',
      ]),
      figure: DollarText(spent['total'], digits: digits),
      beneath: PartsBar(spent, most: most, high: 12),
      onTap: row['of'] == null
          ? null
          : tap(
              Uri(
                path: '/workforce/costs/lines',
                queryParameters: {'month': ?month, 'of_$by': '${row['of']}'},
              ).toString(),
            ),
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

    final undivided = sizeOf(division['undivided']);
    String nameOf(Json one) => isolated(inLanguage(strings, one['name'], one['name_ar']) ?? '');

    return RowPanel(
      title: t('title'),
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          EntryRow(
            name: t('total'),
            figure: DollarText(division['total'], digits: digits, style: context.type.titleMedium),
          ),
          if (rule?['because'] case final String because when because.isNotEmpty)
            QuoteText(because),
          if (rule?['by'] case final by?) QuietLine(t('by', {'name': isolated('$by')})),
          for (final one in rowsOf(division['ahead']))
            QuietLine(
              t('ahead', {
                'how': amidLine(t('hows.${one['how']}')),
                'day': dayOf(context, one['from_on']),
              }),
            ),
          if (mayDivide)
            Builder(builder: (context) => ActBar(first: _change(context), firm: false)),
        ],
      ),
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.three),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              ProseText(
                rule == null
                    ? t('noRule')
                    : t('since', {
                        'how': t('hows.${rule['how']}'),
                        'day': dayOf(context, rule['from_on']),
                      }),
                style: context.type.bodyMedium,
              ),
              if (sizeOf(division['total']) > 0)
                ExcludeSemantics(
                  child: InHue(
                    (hues) => hues.coral,
                    child: ShareBand(
                      [for (final one in shares) sizeOf(one['amount'])],
                      unknown: undivided,
                      high: 44,
                    ),
                  ),
                ),
            ],
          ),
        ),
        for (final one in shares)
          EntryRow(
            name: nameOf(one),
            about: switch (parts['${one['company']}']) {
              final part? => '${t('part')}: ${isolated(countOf(context, part))}',
              null => null,
            },
            figure: DollarText(one['amount'], digits: digits),
          ),
        if (undivided != 0)
          EntryRow(
            name: t('undivided'),
            figure: DollarText(division['undivided'], digits: digits),
          ),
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

    final (done, without) = (
      (savings['orders_done'] as num? ?? 0).toInt(),
      (savings['orders_without_a_model'] as num? ?? 0).toInt(),
    );

    return RowPanel(
      title: t('title'),
      children: [
        Padding(
          padding: const EdgeInsets.only(top: Space.three, bottom: Space.two),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              MergeSemantics(
                child: Wrap(
                  spacing: Space.two,
                  crossAxisAlignment: WrapCrossAlignment.end,
                  children: [
                    Digits(Decimal.tryParse('$without'), style: FigureSize.high.style(context)),
                    Text(t('without'), style: context.type.titleMedium),
                  ],
                ),
              ),
              if (done > 0 && done <= 240 && without <= done)
                CountDots([
                  (t('without'), without, (hues) => hues.teal),
                  if (done > without) (t('done'), done - without, (hues) => hues.mute),
                ], says: '${t('done')}: ${countOf(context, done)}'),
              QuietLine(
                together(strings, [
                  for (final (key, label) in const [
                    ('orders_done', 'done'),
                    ('results_used_again', 'again'),
                  ])
                    '${t(label)}: ${isolated(countOf(context, savings[key]))}',
                ]),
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
                Text(t('cheaper'), style: context.type.titleMedium),
            ],
          ),
        ),
        for (final one in cheaper) _proposal(context, one),
        if (cheaper.isNotEmpty) QuietLine(t('change')),
      ],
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

    return EntryRow(
      name: nameOf(one['work']),
      about: '${t('answers')}: ${isolated(countOf(context, one['answers']))}',
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final (side, model) in sides)
            EntryRow(
              name: '${t(side)}: ${nameOf(model)}',
              about: together(strings, [
                if (mapOf(model['quality'])['share'] case final share?)
                  '${t('quality')} ${isolated('$share%')}',
                '${t('price')} ${amountSaid(context, price(model), 'USD', digits: digits)}',
                if (model['measured_on'] case final on?) '${t('measured')} ${dayOf(context, on)}',
              ]),
            ),
        ],
      ),
    );
  }
}
