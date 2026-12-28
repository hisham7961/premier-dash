/// What each of the owner's entities owes, one under the other.
///
/// The law asks each of them for its own, so every figure stands under the entity that owes it and
/// none is for them all. Reading them together costs the permission to combine; whoever does not
/// hold it is answered for the entities already in front of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/cross_border_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'common_asks.dart' show entitiesInView;
import 'compliance_pieces.dart' show signalColor;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';

/// Something asked of every entity: where its figure stands in the answer, and the page that answers
/// for one entity.
typedef _Line = ({
  String key,
  Object? Function(Json entity) of,
  LegalModule opens,
  MetricKind kind,
  Signal signal,
});

const _otherTaxes = ['withholding', 'digital_services', 'payroll', 'customs', 'corporate_income'];

/// In the order they are read, which is the web's: what the books recorded and what the rules make
/// of them, what an authority charged or may charge, and what is still open.
final List<_Line> _lines = [
  _money('sales_recorded', LegalModule.taxPosition, 'sales_tax', 'recorded'),
  _money('sales_estimated', LegalModule.taxPosition, 'sales_tax', 'estimated'),
  for (final tax in _otherTaxes) _money(tax, LegalModule.otherTaxes, 'other_taxes', tax),
  _money('imposed', LegalModule.risks, 'penalties', 'imposed'),
  _money('potential', LegalModule.risks, 'penalties', 'potential'),
  _count('in_breach', LegalModule.status, Signal.danger),
  _count('overdue', LegalModule.status, Signal.warning),
  _count('unknown', LegalModule.status, Signal.none),
  (
    key: 'questions',
    of: (entity) => entity['questions_open'],
    opens: LegalModule.crossBorder,
    kind: MetricKind.count,
    signal: Signal.none,
  ),
];

_Line _money(String key, LegalModule opens, String part, String name) => (
  key: key,
  of: (entity) => mapOf(entity[part])[name],
  opens: opens,
  kind: MetricKind.money,
  signal: Signal.none,
);

_Line _count(String key, LegalModule opens, Signal signal) => (
  key: key,
  of: (entity) => mapOf(entity['duties'])[key],
  opens: opens,
  kind: MetricKind.count,
  signal: signal,
);

Metric _figure(_Line line, Json entity) => Metric.from(mapOf(line.of(entity)));

bool _known(Metric metric) => metric.isAvailable || metric.isRange;

/// Why figures are missing, each reason once, with the lines and the entities it holds for.
List<({String why, List<_Line> lines, List<Json> entities})> _missing(
  Strings strings,
  List<Json> entities,
) {
  final said = <(String, String), ({String why, List<_Line> lines, List<Json> entities})>{};

  for (final line in _lines) {
    final reasons = <String, List<Json>>{};

    for (final entity in entities) {
      final figure = _figure(line, entity);
      if (_known(figure)) continue;
      final why = figure.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));
      reasons.putIfAbsent(why ?? strings('metric.unavailable'), () => []).add(entity);
    }

    for (final MapEntry(key: why, value: whose) in reasons.entries) {
      final whom = [for (final entity in whose) entity['id']].join(',');
      said.putIfAbsent((why, whom), () => (why: why, lines: [], entities: whose)).lines.add(line);
    }
  }

  return [...said.values];
}

class EntitiesComparedScreen extends StatelessWidget {
  const EntitiesComparedScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    page: 'legal.entities-compared',
    title: Strings.of(context)('legal.crossBorder.tabs.entities'),
    auth: auth,
    filters: filters,
    period: true,
    regions: (context, subject) {
      Future<Json> page(int number) => ComparedRepository(auth.api).entities({
        ...subject.period.span,
        'page': number,
        if (auth.may('reports.view_combined')) 'entities': 'all',
      });

      return [
        AsyncSection<({Json first, List<Json> inView})>(
          load: () async {
            final [first as Json, inView as List<Json>] = await Future.wait<Object>([
              page(1),
              entitiesInView(auth, filters),
            ]);

            return (first: first, inView: inView);
          },
          rows: 8,
          panel: true,
          builder: (context, answer) => _Compared(
            answer.first,
            page: page,
            // A page about one entity opens only among those of the companies selected.
            opens: {for (final entity in answer.inView) idOf(entity['id'])},
            auth: auth,
            filters: filters,
          ),
        ),
      ];
    },
  );
}

class _Compared extends StatefulWidget {
  const _Compared(
    this.first, {
    required this.page,
    required this.opens,
    required this.auth,
    required this.filters,
  });

  final Json first;
  final Future<Json> Function(int number) page;
  final Set<int> opens;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<_Compared> createState() => _ComparedState();
}

class _ComparedState extends State<_Compared> with Acts {
  late Json _meta = mapOf(widget.first['meta']);
  late List<Json> _entities = rowsOf(widget.first['data']);

  @override
  void didUpdateWidget(_Compared old) {
    super.didUpdateWidget(old);
    if (identical(old.first, widget.first)) return;
    _meta = mapOf(widget.first['meta']);
    _entities = rowsOf(widget.first['data']);
  }

  int _of(String name) => (_meta[name] as num?)?.toInt() ?? 0;

  Future<void> _more() => act(() async {
    final next = await widget.page(_of('current_page') + 1);
    if (!mounted) return;
    setState(() {
      _meta = mapOf(next['meta']);
      _entities = [..._entities, ...rowsOf(next['data'])];
    });
  });

  void _open(_Line line, Json entity) {
    widget.filters.legal.chooseEntity(idOf(entity['id']));
    openPage<void>(context, line.opens.screen(widget.auth, widget.filters));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = Formats(strings.locale.languageCode);
    String said(String key) => strings('legal.crossBorder.compare.$key');
    String label(_Line line) => said('line.${line.key}');

    if (_entities.isEmpty) return NothingYet(said('none'));

    // What no entity has a figure for has no line under any of them, and is said once at the end.
    final lines = [
      for (final line in _lines)
        if (_entities.any((entity) => _known(_figure(line, entity)))) line,
    ];
    final missing = [
      for (final one in _missing(strings, _entities))
        [
          Text(
            formats.list([for (final line in one.lines) label(line)]),
            style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
          ),
          ProseText(one.why, style: theme.textTheme.bodySmall),
          if (one.entities.length < _entities.length)
            Text(
              formats.list([
                for (final entity in one.entities) isolated(nameOf(strings, entity) ?? ''),
              ]),
              style: theme.textTheme.bodySmall,
            ),
        ],
    ];
    // What this reader may not see is for them to know at once. Why the records give no figure
    // waits to be asked.
    final withheld = _entities.any(
      (entity) => _lines.any((line) => _figure(line, entity).reason == 'not_permitted'),
    );

    // Every line that is an estimate is called one, so its figures go without the mark.
    return SupposedFigures(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          SectionCard(
            title: said('title'),
            child: ProseText(
              inLanguage(strings, _meta['note'], _meta['note_ar']) ?? '',
              style: theme.textTheme.bodyMedium,
            ),
          ),
          for (final entity in _entities)
            FigureStrip(
              title: isolated(nameOf(strings, entity) ?? ''),
              subtitle: together(strings, [
                countryName(strings, entity['country_code']),
                entity['currency'] as String?,
              ]),
              reasons: false,
              figures: [
                for (final line in lines)
                  if (_figure(line, entity) case final figure)
                    StripFigure(
                      label(line),
                      figure,
                      kind: line.kind,
                      tone: signalColor(context, line.signal),
                      onTap:
                          _known(figure) &&
                              widget.opens.contains(idOf(entity['id'])) &&
                              widget.auth.opens(line.opens)
                          ? () => _open(line, entity)
                          : null,
                    ),
              ],
            ),
          if (refusals.isNotEmpty) RefusalNote(refusals),
          if (_of('current_page') < _of('last_page'))
            OutlinedButton(onPressed: busy ? null : _more, child: Text(strings('app.more'))),
          if (missing.isNotEmpty)
            if (withheld)
              Panel(
                title: said('missing'),
                rows: [for (final one in missing) PanelRow(children: one)],
              )
            else
              FoldedParts([
                (
                  title: said('missing'),
                  said: null,
                  children: [
                    for (final (index, one) in missing.indexed) ...[
                      if (index > 0) const SizedBox(height: 14),
                      ...one,
                    ],
                  ],
                ),
              ]),
          for (final note in [
            inLanguage(strings, _meta['estimate_note'], _meta['estimate_note_ar']),
            if (_of('planned_left_out') > 0)
              strings.plural('legal.crossBorder.compare.planned', _of('planned_left_out')),
            if (!widget.auth.may('reports.view_combined')) said('needsCombining'),
          ])
            if (note != null)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4),
                child: ProseText(note, style: theme.textTheme.bodySmall),
              ),
        ],
      ),
    );
  }
}
