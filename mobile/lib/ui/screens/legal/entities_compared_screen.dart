/// What each of the owner's entities owes, one under the other.
///
/// The law asks each of them for its own, so every figure stands under the entity that owes it and
/// none is for them all. Reading them together costs the permission to combine; whoever does not
/// hold it is answered for the entities already in front of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'common_asks.dart' show entitiesInView;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'market_pieces.dart';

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

  static final _hues = <String, HueStep Function(Spectrum)>{
    'in_breach': (hues) => hues.coral,
    'overdue': (hues) => hues.amber,
    'unknown': (hues) => hues.mute,
    'questions': (hues) => hues.sky,
  };

  static int _countIn(Json entity, String key) =>
      _figure(_lines.firstWhere((line) => line.key == key), entity).count ?? 0;

  bool _isKnown(Json entity, String key) =>
      _known(_figure(_lines.firstWhere((line) => line.key == key), entity));

  /// Whether anything open on it could be counted at all.
  bool _isCounted(Json entity) => _hues.keys.any((key) => _isKnown(entity, key));

  bool _leadsTo(_Line line, Json entity) =>
      _known(_figure(line, entity)) &&
      widget.opens.contains(idOf(entity['id'])) &&
      widget.auth.opens(line.opens);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    if (_entities.isEmpty) {
      return NoEntityYet(auth: widget.auth, filters: widget.filters, title: _said('none'));
    }

    // What is broken before what is late, and both before what nobody knows.
    final named =
        [
          for (final entity in _entities)
            if (_lines.any((line) => _known(_figure(line, entity)))) entity,
        ]..sort((a, b) {
          for (final key in const ['in_breach', 'overdue', 'unknown', 'questions']) {
            final order = _countIn(b, key).compareTo(_countIn(a, key));
            if (order != 0) return order;
          }

          return 0;
        });
    final silent = [
      for (final entity in _entities)
        if (!named.contains(entity)) entity,
    ];
    final first = named
        .where((entity) => _countIn(entity, 'in_breach') + _countIn(entity, 'overdue') > 0)
        .firstOrNull;
    // Nothing is late only where that was counted for everybody there is.
    final uncounted = [
      for (final entity in _entities)
        if (!_isKnown(entity, 'in_breach') || !_isKnown(entity, 'overdue')) entity,
    ];
    final begins =
        named.isNotEmpty &&
        (first != null || uncounted.isNotEmpty || _of('current_page') >= _of('last_page'));
    // What this reader may not see is for them to know at once. Why the records give no figure
    // waits to be asked.
    final withheld = _entities.any(
      (entity) => _lines.any((line) => _figure(line, entity).reason == 'not_permitted'),
    );
    final missing = _missing(strings, _entities);

    Widget lead([Cuts? grip]) => Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(builder: (context) => _byCompany(context, named, silent, grip)),
    );
    Widget begin([Cuts? grip]) => _begin(first, uncounted, grip);

    // Every line that is an estimate is called one, so its figures go without the mark.
    return SupposedFigures(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          HeldTogether(
            above: lead,
            below: begins ? begin : null,
            beneath: [
              if (refusals.isNotEmpty) RefusalNote(refusals),
              RowPanel(
                children: [
                  if (missing.isNotEmpty)
                    FoldRow(
                      name: _said('missing'),
                      isOpen: withheld,
                      within: (context) => Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          for (final one in missing)
                            EntryRow(
                              name: formats.list([for (final line in one.lines) _label(line)]),
                              about: [
                                one.why,
                                if (one.entities.length < _entities.length)
                                  formats.list([
                                    for (final entity in one.entities)
                                      isolated(nameOf(strings, entity) ?? ''),
                                  ]),
                              ].join('\n'),
                            ),
                        ],
                      ),
                    ),
                  FoldRow(
                    name: strings('legal.compliance.howToRead'),
                    within: (context) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.two,
                      children: [
                        for (final note in [
                          inLanguage(strings, _meta['note'], _meta['note_ar']),
                          inLanguage(strings, _meta['estimate_note'], _meta['estimate_note_ar']),
                        ])
                          if (note != null) ProseText(note, style: context.type.bodySmall),
                        const SizedBox(height: Space.one),
                      ],
                    ),
                  ),
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }

  String _said(String key) => Strings.of(context)('legal.crossBorder.compare.$key');
  String _label(_Line line) => _said('line.${line.key}');

  /// Each company with what is open on it, a dot for every one, and its figures under its name.
  Widget _byCompany(BuildContext context, List<Json> named, List<Json> silent, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final counted = [
      for (final MapEntry(:key, value: hue) in _hues.entries)
        if (named.any((entity) => _countIn(entity, key) > 0)) (key, hue),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Headline(_said('title')),
        const SizedBox(height: Space.three),
        if (counted.isNotEmpty)
          DrawingKey([
            for (final (key, hue) in counted) (_said('line.$key'), hue(context.hues).hue),
          ]),
        const SizedBox(height: Space.two),
        for (final entity in named)
          FoldRow(
            name: isolated(nameOf(strings, entity) ?? ''),
            about: together(strings, [
              countryName(strings, entity['country_code']),
              entity['currency'] as String?,
            ]),
            // Nought is what was counted. A company nobody could count for is told from it in a word.
            figure: _isCounted(entity)
                ? null
                : Text(
                    strings('metric.unavailable'),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                  ),
            figureText: _isCounted(entity)
                ? formats.count(_hues.keys.fold<int>(0, (sum, key) => sum + _countIn(entity, key)))
                : null,
            beneath: CountDots(
              [for (final (key, hue) in counted) (_said('line.$key'), _countIn(entity, key), hue)],
              says: formats.list([
                for (final (key, _) in counted)
                  '${_said('line.$key')}: ${formats.count(_countIn(entity, key))}',
              ]),
            ),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final line in _lines)
                  if (_figure(line, entity) case final figure when _known(figure))
                    EntryRow(
                      name: _label(line),
                      figure: MetricText(
                        figure,
                        kind: line.kind,
                        style: FigureSize.row.style(context),
                      ),
                      goesOn: _leadsTo(line, entity),
                      onTap: _leadsTo(line, entity) ? () => _open(line, entity) : null,
                    ),
                // What is not known of it is named here, where its figures are looked for; why is told below.
                if ([
                      for (final line in _lines)
                        if (!_known(_figure(line, entity)) &&
                            _entities.any((one) => _known(_figure(line, one))))
                          _label(line),
                    ]
                    case final unknown when unknown.isNotEmpty)
                  EntryRow(
                    name: strings('metric.unavailable'),
                    about: together(strings, amidLines(unknown)),
                  ),
              ],
            ),
          ),
        if (silent.isNotEmpty) ...[
          const SizedBox(height: Space.three),
          Text(
            strings('metric.unavailable'),
            style: context.type.bodySmall?.copyWith(color: context.shades.text3),
          ),
          for (final entity in silent)
            EntryRow(
              name: isolated(nameOf(strings, entity) ?? ''),
              about: together(strings, [
                countryName(strings, entity['country_code']),
                entity['currency'] as String?,
              ]),
            ),
        ],
        // Whoever is not on the page is said without being asked: a company nobody sees is one nobody misses.
        for (final absent in [
          if (_of('planned_left_out') > 0)
            strings.plural('legal.crossBorder.compare.planned', _of('planned_left_out')),
          if (!widget.auth.may('reports.view_combined')) _said('needsCombining'),
        ])
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: ProseText(
              absent,
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
          ),
        if (_of('current_page') < _of('last_page')) ...[
          const SizedBox(height: Space.three),
          AboveGrip(
            grip,
            child: Align(
              alignment: AlignmentDirectional.topStart,
              child: Act(strings('app.more'), onPressed: busy ? null : _more),
            ),
          ),
        ] else if (grip != null)
          AboveGrip(grip),
      ],
    );
  }

  /// The company to begin with, and why it is this one. Where none is late as far as anybody knows, whom that is not
  /// known of.
  Widget _begin(Json? first, List<Json> uncounted, Cuts? grip) {
    final status = _lines.firstWhere((line) => line.key == 'in_breach');
    final leads = first != null && _leadsTo(status, first);

    return Tile(
      rank: leads ? Rank.signal : Rank.usual,
      block: leads || (first == null && uncounted.isNotEmpty)
          ? null
          : (hues) => first == null ? hues.teal : hues.coral,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              BesideGrip(grip, child: Headline(strings('legal.folder.beginHere'))),
              Text(
                first != null
                    ? isolated(nameOf(strings, first) ?? '')
                    : strings(uncounted.isEmpty ? 'legal.folder.allDone' : 'metric.unavailable'),
                style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.four, height: 1.3),
              ),
              if (first == null && uncounted.isNotEmpty)
                Text(
                  [
                    together(strings, amidLines([_said('line.in_breach'), _said('line.overdue')])),
                    for (final entity in uncounted) isolated(nameOf(strings, entity) ?? ''),
                  ].join('\n'),
                  style: context.type.bodyMedium,
                ),
              if (first != null)
                Text(
                  together(
                    strings,
                    amidLines([
                      for (final key in const ['in_breach', 'overdue'])
                        if (_countIn(first, key) > 0)
                          '${_said('line.$key')}: ${isolated(formatsOf(context).count(_countIn(first, key)))}',
                    ]),
                  ),
                  style: context.type.bodyMedium,
                ),
              if (leads)
                Padding(
                  padding: const EdgeInsets.only(top: Space.two),
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Act(
                      strings('legal.fromFile.openDuties'),
                      kind: ActKind.main,
                      onPressed: () => _open(status, first),
                    ),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}
