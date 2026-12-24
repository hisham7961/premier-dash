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
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart' show formatsOf;
import '../legal/compliance_pieces.dart' show RowTile;
import '../legal/market_pieces.dart' show openAndReturn;
import '../legal/paper_pieces.dart' show FoldedPart, RecordHead;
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
        rows: 6,
        regions: (context, answer) {
          final strings = Strings.of(context);
          final meta = mapOf(answer['meta']);
          final whole = mapOf(meta['line']);
          final sides = sidesOf(whole);

          return [
            RecordHead(
              title: inLanguage(strings, whole['label'], whole['label_ar']) ?? '',
              lines: [ofReport(context, meta['report'])],
            ),
            LeadFigure(
              label: asCell(strings, whole['section']),
              metric: Metric.from(whole['amount']),
              scope: [
                for (final (side, metric) in sides)
                  AmountRow(strings('consolidation.statement.$side'), metric),
              ],
            ),
            if (saidOf(Strings.of(context), mapOf(answer['meta'])['entries_need']) case final why?)
              SectionCard(
                title: Strings.of(context)('consolidation.line.entriesClosed'),
                child: ProseText(why, style: Theme.of(context).textTheme.bodySmall),
              ),
            _Parts(desk, report: report, line: line, first: answer),
          ];
        },
      ),
    ],
  );
}

/// A handful of parts is read faster than it is narrowed.
const _worthNarrowing = 6;

const _sides = ['companies', 'eliminations', 'adjustments'];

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

    return AsyncSection<Json>(
      key: ValueKey((_company, _side)),
      initial: _isWhole ? widget.first : null,
      load: _ask,
      rows: 4,
      builder: (context, answer) => PagedCard(
        title: strings.plural('consolidation.line.parts', count),
        head: [
          if (count > _worthNarrowing) ...[
            ChoiceMenu<String?>(
              label: word('company'),
              value: _company,
              choices: [
                (null, word('everyCompany')),
                for (final (id, name, _) in companyChoices(strings, widget.desk.companies))
                  (id, name),
              ],
              onChanged: (company) => setState(() => _company = company),
            ),
            ChoiceMenu<String?>(
              label: word('side'),
              value: _side,
              choices: [
                (null, word('everySide')),
                for (final side in _sides) (side, strings('consolidation.statement.$side')),
              ],
              onChanged: (side) => setState(() => _side = side),
            ),
          ],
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
        // Their sum stands under them where every one of them is there.
        foot: _isWhole && countOf(mapOf(answer['meta'])['last_page']) == 1
            ? Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
                child: FigureRow(
                  start: Text(word('total'), style: Theme.of(context).textTheme.titleMedium),
                  end: MetricText(Metric.from(line['amount']), strong: true),
                ),
              )
            : null,
      ),
    );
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
    final small = Theme.of(context).textTheme.bodySmall;
    String word(String key) => strings('consolidation.line.$key');

    final account = mapOrNull(part['account']);
    final (rate, basis, share) = (part['rate'], part['basis'], part['share']);
    final steps = rowsOf(part['steps']);
    final behind = _behind();

    Widget fact(String label, String value) => FigureRow(
      start: Text(word(label), style: small),
      end: ProseText(value, style: small),
    );
    // Taken whole and in the currency of the report, it is the amount beside its name already.
    final isPlain =
        basis == null && (share == null || Decimal.tryParse(share)?.toString() == '100');

    return RowTile(
      title: account == null ? said(strings, part['kind']) : accountIn(account),
      figure: MetricText(Metric.from(part['amount']), strong: true),
      lines: [
        together(strings, [
          if (part['company'] case final company?) companyIn(strings, company),
          if (codeOf(part['side']) != 'companies') said(strings, part['side']),
          if (account != null && codeOf(part['kind']) != 'account') said(strings, part['kind']),
          ?_days(context),
        ]),
      ],
      onTap: behind == null ? null : () => openAndReturn(context, behind),
      children: [
        if (!isPlain) ...[
          if (part['local'] case final local?)
            AmountRow(word('local'), Metric.from(local), small: true),
          if (basis != null)
            fact('rate', together(strings, [if (rate != null) rateIn(rate), said(strings, basis)])),
          if (share != null) fact('share', percentIn(share)),
        ],
        if (steps.length > 1 || steps.any((step) => step['of'] != null))
          FoldedPart(
            title: word('how'),
            inset: 0,
            children: [
              for (final step in steps)
                Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: ProseText(_stepSaid(strings, step), style: small),
                ),
            ],
          ),
      ],
    );
  }
}
