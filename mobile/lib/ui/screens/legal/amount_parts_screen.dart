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
import '../../../models/tower.dart' hide whyMissing;
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show ScreenTitle, isolated;
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart';
import 'legal_links.dart';
import 'tax_pieces.dart' show basesOf, whyMissing;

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
        panel: true,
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
    final parts = rowsOf(made['parts']);
    final whole = Metric.from(made['figure']);
    // Nothing added up to a figure that is there: the parts are said to be missing, and are no empty list.
    final isBare = parts.isEmpty && isShown(whole);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: gripped(
        context,
        above: (grip) => _whole(context, made, whole, grip),
        below: parts.isEmpty && !isBare ? null : (grip) => _parts(context, made, whole, grip),
      ),
    );
  }

  /// What each part comes to, where they can be laid end to end: every one has a figure in the money of the whole, and
  /// none runs past it. Empty where they cannot.
  static List<double> _laid(Json made, Metric whole) {
    final amounts = [for (final part in rowsOf(made['parts'])) Metric.from(part['amount'])];
    final sizes = amounts.map(_sized).toList();
    final fits =
        sizes.length > 1 &&
        sizes.every((size) => size > 0) &&
        amounts.every((amount) => amount.currency == whole.currency) &&
        sizes.fold(0.0, (a, b) => a + b) <= _sized(whole) * 1.0001;

    return fits ? sizes : const [];
  }

  /// The amount as one length, cut where one part ends and the next begins. Under it each part has its place in the same
  /// length. What the parts leave open, because not all of them are listed, stays empty.
  Widget _length(BuildContext context, Json made, Metric whole) {
    final sizes = _laid(made, whole);
    if (sizes.isEmpty) return _step(context, whole, of: _sized(whole), high: 28);
    final left = _sized(whole) - sizes.fold(0.0, (a, b) => a + b);
    int share(double size) => (size / _sized(whole) * 1000).ceil();

    return Row(
      spacing: 3,
      children: [
        for (final (index, part) in rowsOf(made['parts']).indexed)
          Expanded(
            flex: share(sizes[index]),
            child: _step(context, Metric.from(part['amount']), of: sizes[index], high: 28),
          ),
        if (left > _sized(whole) * 0.001) Spacer(flex: share(left)),
      ],
    );
  }

  /// The amount and what it is made of in one look.
  Widget _whole(BuildContext context, Json made, Metric whole, Cuts? grip) {
    final strings = Strings.of(context);
    final all = _open(context, made['link']);

    return Tile(
      // A projection opens on what was spent, and that is what its parts come to.
      title: strings('legal.tower.${isWorkedOut(amount) ? 'costIncurred' : amount.label}'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Figure(whole, size: whole.isRange ? FigureSize.high : FigureSize.lead),
            if (_sized(whole) > 0) _length(context, made, whole),
            SmallWords([
              isolated(nameOf(strings, company) ?? ''),
              saidOf(strings, made['note']),
              ...whyMissing(strings, [whole]),
              ...basesOf(strings, [whole]),
            ]),
            if (all != null)
              AboveGrip(grip, child: LeadsOn(strings('legal.tower.madeOf.all'), all)),
          ],
        ),
      ),
    );
  }

  Widget _parts(BuildContext context, Json made, Metric whole, Cuts? grip) {
    final strings = Strings.of(context);
    final parts = rowsOf(made['parts']);
    final more = (made['more'] as num?)?.toInt() ?? 0;
    final sizes = _laid(made, whole);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(openingWords(strings, amount))),
            if (parts.isEmpty) SmallWords([strings('legal.tower.madeOf.nothing')]),
            for (final (index, part) in parts.indexed)
              _part(
                context,
                part,
                step: sizes.isNotEmpty
                    ? _step(
                        context,
                        Metric.from(part['amount']),
                        from: sizes.take(index).fold(0.0, (a, b) => a + b),
                        of: _sized(whole),
                      )
                    : null,
              ),
            if (more > 0) SmallWords(['${strings.plural('legal.tower.more', more)}.']),
          ],
        ),
      ),
    );
  }

  static double _sized(Metric metric) => double.tryParse('${metric.raw}') ?? 0;

  Widget _step(
    BuildContext context,
    Metric metric, {
    required double of,
    double from = 0,
    double high = 12,
  }) => Bullet(
    value: from + _sized(metric),
    from: from,
    of: of,
    color: context.hues.coral.hue,
    high: high,
    isNotYet: metric.isEstimate,
  );

  /// One part: its name and figure, where it lies in the whole, and what stands behind it, each a way to its page.
  Widget _part(BuildContext context, Json part, {Widget? step}) {
    final strings = Strings.of(context);
    final references = mapOf(part['references']);
    final line = together(strings, [
      if (part['on'] case final String day)
        [?saidOf(strings, part['dated']), named(formatsOf(context).date(day))].join(' '),
      named(inLanguage(strings, part['said'], part['said_ar'])),
    ]);
    final open = _open(context, part['link']);
    final behind = [
      ..._group(context, 'about', {'rows': part['about']}),
      for (final (key, label) in _behind)
        ..._group(context, label, mapOf(references[key]), counted: key == 'transactions'),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: inLanguage(strings, part['name'], part['name_ar']) ?? '',
          about: line.isEmpty ? null : line,
          figure: Figure(Metric.from(part['amount'])),
          beneath: step,
          goesOn: open != null,
          onTap: open,
        ),
        ...behind,
      ],
    );
  }

  /// One kind of record behind a part. The lines of the books are counted and read on one page; every
  /// other kind is named, as far as this reader may open it.
  List<Widget> _group(BuildContext context, String label, Json block, {bool counted = false}) {
    final strings = Strings.of(context);
    final rows = rowsOf(block['rows']);
    final count = (block['count'] as num?)?.toInt() ?? rows.length;
    final withheld = block['state'] == 'withheld'
        ? inLanguage(strings, block['note'], block['note_ar'])
        : null;
    if (withheld == null && count == 0) return const [];

    Widget line(String words, Object? address) => switch (_open(context, address)) {
      final open? => Align(
        alignment: AlignmentDirectional.centerStart,
        child: WordLink.on(words, onPressed: open),
      ),
      null => Text(words, style: context.type.bodyMedium),
    };

    final named = SmallWords([strings('legal.tower.madeOf.$label')]);
    final what = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (withheld != null) SmallWords([withheld]),
        if (counted && count > 0)
          line(strings.plural('legal.tower.madeOf.lineCount', count), block['link']),
        for (final row in rows)
          line(isolated(titleOf(strings, row) ?? strings('legal.calendar.withheld')), row['to']),
        if (!counted && count > rows.length)
          SmallWords([strings.plural('legal.tower.madeOf.unnamed', count - rows.length)]),
      ],
    );

    return [
      Padding(
        padding: const EdgeInsets.only(bottom: Space.two),
        // What it is stands at the edge and the records beside it; with large letters over them.
        child: MediaQuery.textScalerOf(context).scale(1) > 1.3
            ? Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [named, what])
            : Row(
                crossAxisAlignment: CrossAxisAlignment.baseline,
                textBaseline: TextBaseline.alphabetic,
                spacing: Space.three,
                children: [
                  Expanded(flex: 2, child: named),
                  Expanded(flex: 5, child: what),
                ],
              ),
      ),
    ];
  }
}
