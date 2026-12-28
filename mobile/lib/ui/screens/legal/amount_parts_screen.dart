/// What one company's amount of the control tower is made of: every part that was added, and beneath
/// each the rules, duties, papers, lines and places it rests on, each leading to the page it is read on.
///
/// It is asked for when somebody opens the amount. A record this reader may open and not read the name
/// of keeps its link and says that the name is withheld; one that was left out is counted.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tower.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf;
import 'compliance_pieces.dart' show FootButton, LinkLine;
import 'legal_links.dart';
import 'market_pieces.dart' show NothingYet;
import 'paper_pieces.dart';

/// What stands behind a part, in the order somebody checks it.
const _behind = <(String key, String label)>[
  ('rule_versions', 'rules'),
  ('obligations', 'duties'),
  ('evidence', 'papers'),
  ('transactions', 'lines'),
  ('jurisdictions', 'places'),
];

class AmountPartsScreen extends StatelessWidget {
  const AmountPartsScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.company,
    required this.amount,
    this.view = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// The company's line of the tower.
  final Json company;
  final TowerFigure amount;

  /// What the tower is narrowed to, as the parameters of its own question.
  final Map<String, String> view;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(openingWords(Strings.of(context), amount))),
    body: SectionedPage(
      child: AsyncSection<Json>(
        rows: 5,
        load: () async => mapOf(
          (await LegalRepository(auth.api)
              .amountMadeOf(idOf(company['id']), amount.key, view: view))['data'],
        ),
        builder: (context, made) => _made(context, made),
      ),
    ),
  );

  VoidCallback? _open(BuildContext context, Object? address) =>
      legalLink(context, address as String?, auth: auth, filters: filters);

  Widget _made(BuildContext context, Json made) {
    final strings = Strings.of(context);
    final parts = rowsOf(made['parts']);
    final more = (made['more'] as num?)?.toInt() ?? 0;
    final note = saidOf(strings, made['note']);
    final all = _open(context, made['link']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          // A projection opens on what was spent, and that is what its parts come to.
          label: strings('legal.tower.${isWorkedOut(amount) ? 'costIncurred' : amount.label}'),
          metric: Metric.from(made['figure']),
          answer: [?note].map((words) => ProseText(words)).toList(),
          scope: [ProseText(isolated(nameOf(strings, company) ?? ''))],
        ),
        if (parts.isEmpty && isShown(Metric.from(made['figure'])))
          Card(child: NothingYet(strings('legal.tower.madeOf.nothing'))),
        if (parts.isNotEmpty)
          Panel(
            title: openingWords(strings, amount),
            rows: [for (final part in parts) _part(context, strings, part)],
          ),
        if (more > 0) ProseText('${strings.plural('legal.tower.more', more)}.'),
        if (all != null) FootButton(strings('legal.tower.madeOf.all'), all),
      ],
    );
  }

  Widget _part(BuildContext context, Strings strings, Json part) {
    final theme = Theme.of(context);
    final references = mapOf(part['references']);
    final line = together(strings, [
      if (part['on'] case final String day)
        [?saidOf(strings, part['dated']), named(formatsOf(context).date(day))].join(' '),
      named(inLanguage(strings, part['said'], part['said_ar'])),
    ]);

    return PanelRow(
      onTap: _open(context, part['link']),
      children: [
        FigureRow(
          start: Text(
            inLanguage(strings, part['name'], part['name_ar']) ?? '',
            style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
          ),
          end: MetricText(Metric.from(part['amount']), strong: true),
        ),
        if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodySmall),
        ..._group(context, strings, 'about', {'rows': part['about']}),
        for (final (key, label) in _behind)
          ..._group(
            context,
            strings,
            label,
            mapOf(references[key]),
            counted: key == 'transactions',
          ),
      ],
    );
  }

  /// One kind of record behind a part. The lines of the books are counted and read on one page; every
  /// other kind is named, as far as this reader may open it.
  List<Widget> _group(
    BuildContext context,
    Strings strings,
    String label,
    Json block, {
    bool counted = false,
  }) {
    final small = Theme.of(context).textTheme.bodySmall;
    final rows = rowsOf(block['rows']);
    final count = (block['count'] as num?)?.toInt() ?? rows.length;
    final withheld = block['state'] == 'withheld'
        ? inLanguage(strings, block['note'], block['note_ar'])
        : null;
    Widget line(String words, Object? address) => switch (_open(context, address)) {
      final open? => LinkLine(words, open),
      null => ProseText(words),
    };

    return [
      if (withheld != null || count > 0) ...[
        const SizedBox(height: 4),
        Text(strings('legal.tower.madeOf.$label'), style: small),
      ],
      if (withheld != null) ProseText(withheld),
      if (counted && count > 0)
        line(strings.plural('legal.tower.madeOf.lineCount', count), block['link']),
      for (final row in rows)
        line(isolated(titleOf(strings, row) ?? strings('legal.calendar.withheld')), row['to']),
      if (!counted && count > rows.length)
        ProseText(strings.plural('legal.tower.madeOf.unnamed', count - rows.length), style: small),
    ];
  }
}
