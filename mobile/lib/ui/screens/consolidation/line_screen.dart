/// What one line of a report was added up from: every account, dealing taken out and entry of the
/// group, with the rate and the share it was taken at. The parts come to the line exactly.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart' show formatsOf;
import '../legal/market_pieces.dart' show openAndReturn;
import 'group_pieces.dart';
import 'matches_screen.dart';
import 'paper_screen.dart';
import 'part_screen.dart';

class GroupLineScreen extends StatelessWidget {
  const GroupLineScreen({super.key, required this.desk, required this.report, required this.line});

  final GroupDesk desk;
  final int report;
  final int line;

  @override
  Widget build(BuildContext context) => GroupPage(
    desk: desk,
    title: Strings.of(context)('consolidation.line.title'),
    figures: true,
    regions: (context, desk) => [
      GroupRecord(
        load: () => desk.repository.partsOf(report, line, const {}),
        regions: (context, answer) {
          final strings = Strings.of(context);
          final meta = mapOf(answer['meta']);
          final whole = mapOf(meta['line']);
          final sides = sidesOf(whole);

          return [
            GroupLead(
              name: inLanguage(strings, whole['label'], whole['label_ar']) ?? '',
              about: together(strings, [
                asCell(strings, whole['section']),
                ofReport(context, meta['report']),
              ]),
              metric: Metric.from(whole['amount']),
              under: [if (sides.isNotEmpty) _madeOf(strings, sides)],
            ),
            if (saidOf(strings, meta['entries_need']) case final why?)
              StateLine([
                Caution(
                  title: strings('consolidation.line.entriesClosed'),
                  body: why,
                  news: News.calm,
                  sign: Signs.lock,
                ),
              ], inFull: true),
            Aside(_Parts(desk, report: report, line: line, first: answer)),
          ];
        },
      ),
    ],
  );

  /// The companies, what was taken out between them and what the group entered, against each other.
  static Widget _madeOf(Strings strings, List<(String, Metric)> sides) {
    final first = sides.first.$2;

    return Bars([
      for (final (side, metric) in sides)
        Bar(strings('consolidation.statement.$side'), metric.decimal),
    ], measure: Measure(currency: first.currency, decimals: first.displayDecimals));
  }
}

/// A handful of parts is read faster than it is narrowed.
const _worthNarrowing = 6;

class _Parts extends StatefulWidget {
  const _Parts(this.desk, {required this.report, required this.line, required this.first});

  final GroupDesk desk;
  final int report;
  final int line;

  /// All of them, as they came with the line.
  final Json first;

  @override
  State<_Parts> createState() => _PartsState();
}

class _PartsState extends State<_Parts> {
  String? _company;
  String? _side;

  bool get _isWhole => _company == null && _side == null;

  Future<Json> _ask([int page = 1]) => widget.desk.repository.partsOf(widget.report, widget.line, {
    'company_id': ?_company,
    'side': ?_side,
    'page': page,
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.line.$key');
    final line = mapOf(mapOf(widget.first['meta'])['line']);
    final count = countOf(line['part_count']);

    final companies = companyChoices(strings, widget.desk.companies);
    final chosen = [
      for (final (id, name, _) in companies)
        if (id == _company) name,
    ].firstOrNull;

    return AsyncSection<Json>(
      key: ValueKey((_company, _side)),
      initial: _isWhole ? widget.first : null,
      load: _ask,
      shape: Shape.rows(4),
      builder: (context, answer) => PagedCard(
        title: strings.plural('consolidation.line.parts', count),
        head: [
          if (count > _worthNarrowing)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: ScopeLine([
                ScopePick(
                  label: word('company'),
                  value: chosen ?? word('everyCompany'),
                  onTap: () => _choose<String?>(word('company'), _company, [
                    (null, word('everyCompany')),
                    for (final (id, name, _) in companies) (id, name),
                  ], (company) => _company = company),
                ),
                ScopePick(
                  label: word('side'),
                  value: _side == null
                      ? word('everySide')
                      : strings('consolidation.statement.$_side'),
                  onTap: () => _choose<String?>(word('side'), _side, [
                    (null, word('everySide')),
                    for (final side in madeOf) (side, strings('consolidation.statement.$side')),
                  ], (side) => _side = side),
                ),
              ]),
            ),
        ],
        first: answer,
        page: _ask,
        row: (part) => _Part(
          widget.desk,
          widget.report,
          part,
          period: mapOf(mapOf(mapOf(widget.first['meta'])['report'])['period']),
        ),
        empty: word('none'),
      ),
    );
  }

  Future<void> _choose<T>(
    String title,
    T value,
    List<(T, String)> choices,
    void Function(T chosen) take,
  ) async {
    final chosen = await openSheet<(T,)>(
      context,
      title: title,
      fits: true,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (one, words) in choices)
            ChoiceRow(words, isChosen: one == value, onTap: () => Navigator.of(sheet).pop((one,))),
        ],
      ),
    );
    if (chosen != null && mounted) setState(() => take(chosen.$1));
  }
}

class _Part extends StatelessWidget {
  const _Part(this.desk, this.report, this.part, {required this.period});

  final GroupDesk desk;
  final int report;
  final Json part;

  /// The days of the report.
  final Json period;

  /// What can be opened behind it: the entries of the account, the two documents, or the entry of
  /// the group.
  Widget? _behind() => switch (part) {
    {'has_entries': true} => GroupPartScreen(desk: desk, report: report, part: idOf(part['id'])),
    {'match_id': final Object match} => GroupMatchesScreen(desk: desk, match: idOf(match)),
    {'entry_id': final Object entry} when desk.holdsAll => PaperScreen(
      desk: desk,
      kind: GroupPart.entries,
      paper: idOf(entry),
    ),
    _ => null,
  };

  /// Which days it is of, where they are not the ones the page names over it.
  String? _days(BuildContext context) {
    final formats = formatsOf(context);

    return switch (ownDays(part, period)) {
      (from: final from?, :final to) => formats.range(from, to),
      (from: null, :final to) => Strings.of(context)('consolidation.part.upTo', {
        'on': isolated(formats.date(to)),
      }),
      null => null,
    };
  }

  /// One step of how it was worked out, in a sentence.
  static String _stepSaid(Strings strings, Json step) {
    String word(String key, Map<String, Object?> args) => strings('consolidation.line.$key', args);
    final amount = amountIn(strings, step['amount']);

    if (step['of'] case final what?) {
      return word('stepOf', {
        'what': said(strings, what),
        'closing': amountIn(strings, step['at_closing']),
        'taken': amountIn(strings, step['as_taken']),
        'amount': amount,
      });
    }

    return word(step['rate'] == null ? 'stepPlain' : 'step', {
      'period': isolated(stretchOf(strings, step['period'])),
      'local': amountIn(strings, step['local']),
      'rate': rateIn(step['rate']),
      'amount': amount,
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.line.$key');

    final account = mapOrNull(part['account']);
    final (rate, basis, share) = (part['rate'], part['basis'], part['share']);
    final steps = rowsOf(part['steps']);
    final behind = _behind();
    // Taken whole and in the currency of the report, it is the amount beside its name already.
    final isPlain =
        basis == null && (share == null || Decimal.tryParse(share)?.toString() == '100');
    final isWalked = steps.length > 1 || steps.any((step) => step['of'] != null);

    final name = account == null ? said(strings, part['kind']) : accountIn(account);
    final about = together(strings, [
      if (part['company'] case final company?) companyIn(strings, company),
      if (codeOf(part['side']) != 'companies') said(strings, part['side']),
      if (account != null && codeOf(part['kind']) != 'account') said(strings, part['kind']),
      ?_days(context),
    ]);
    final figure = Figure(
      Metric.from(part['amount']),
      marked: false,
      style: context.type.titleSmall,
    );
    VoidCallback? open;
    if (behind != null) open = () => openAndReturn(context, behind);
    if (isPlain && !isWalked) {
      return EntryRow(
        name: name,
        about: about,
        figure: figure,
        goesOn: behind != null,
        onTap: open,
      );
    }

    // Translated, or taken at a share: what it was before opens under it, with the way to its entries.
    return FoldRow(
      name: name,
      about: about,
      figure: figure,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (!isPlain)
            Pairs([
              if (part['local'] case final local?)
                (
                  word('local'),
                  Figure(Metric.from(local), marked: false, style: context.type.titleSmall),
                ),
              if (basis != null)
                (
                  word('rate'),
                  together(strings, [if (rate != null) rateIn(rate), said(strings, basis)]),
                ),
              if (share != null) (word('share'), percentIn(share)),
            ]),
          if (isWalked) ...[
            Text(word('how'), style: context.type.labelLarge),
            for (final step in steps)
              ProseText(_stepSaid(strings, step), style: context.type.bodySmall),
          ],
          if (open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(word('behind'), after: Signs.onward, onPressed: open),
            ),
        ],
      ),
    );
  }
}
