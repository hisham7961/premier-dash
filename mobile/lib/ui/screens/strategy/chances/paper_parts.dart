/// What a paper holds under its outcome: the ways beside each other and the money of the one in view, what it takes,
/// what it rests on, and its versions. Every part says in its row how many it holds and how they stand.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show shareDownload;
import '../office/brief_points.dart' show PointLight;
import '../parts/figures.dart' show daysNamed;
import '../parts/project.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart' show LawCard, hueOfLaw;
import '../parts/statement.dart' show EvidenceList;
import '../plans/plans_drawn.dart' show PlanSpan;
import 'chance_desk.dart';
import 'paper_lead.dart';
import 'papers_screens.dart' show added, spanOf;

const _measures = {
  'net_cash': MetricKind.money,
  'lowest_cash': MetricKind.money,
  'payback_months': MetricKind.count,
  'npv': MetricKind.money,
  'irr': MetricKind.percent,
  'roi': MetricKind.percent,
  'profit': MetricKind.money,
  'break_even_revenue': MetricKind.money,
};

/// What any of the cases of a way was worked out for.
List<String> _worksOut(Json its) => [
  for (final measure in _measures.keys)
    if (mapOf(its['cases']).keys.any((one) => figureIn(its, one, measure).isNotEmpty)) measure,
];

String _project(ChanceDesk desk, String key, [Map<String, Object?>? args]) =>
    desk.strings('strategy.parts.project.$key', args);

/// The ways of the paper, doing nothing among them, and the money of the one that is in view.
class PaperWays extends StatelessWidget {
  const PaperWays(
    this.ways, {
    super.key,
    required this.worked,
    required this.shown,
    required this.onShow,
    required this.desk,
  });

  final List<Json> ways;

  /// The figures of each, by its key. One without any is not in there.
  final Json worked;

  /// The way whose money is in view. Null where none has figures.
  final Json? shown;
  final void Function(Json way) onShow;
  final ChanceDesk desk;

  /// Only where two or more have figures is there one to bring up.
  bool get _isToChoose => ways.where((way) => worked[way['key']] != null).length > 1;

  String _t(String key, [Map<String, Object?>? args]) => desk.t('paper.$key', args);

  @override
  Widget build(BuildContext context) {
    final shown = this.shown;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowPanel(
          title: _t('ways'),
          about: shown == null ? _t('waysNoFigures') : _t('waysNote'),
          children: [
            for (final way in ways) _way(context, way, isShown: _isToChoose && way == shown),
          ],
        ),
        if (shown == null)
          Tile(title: _t('money'), child: ProseText(_t('noMoney')))
        else
          ..._money(context, shown),
      ],
    );
  }

  /// A press on a way that has figures brings them up under it.
  Widget _way(BuildContext context, Json way, {required bool isShown}) {
    final its = mapOrNull(worked[way['key']]);
    final isChosen = way['is_chosen'] == true;

    return Semantics(
      selected: isShown,
      child: EntryRow(
        name: isolated('${way['title']}'),
        lead: PointLight(isChosen ? context.hues.teal : null),
        about: inOneLine(desk, [if (isChosen) _t('chosen'), _terms(its) ?? _t('noFigures')]),
        figure: its == null
            ? null
            : Figure(Metric.from(figureIn(its, 'base', 'net_cash')), marked: false),
        under: its == null ? null : _project(desk, 'figures.net_cash'),
        beneath: quietly(context, [isolated('${way['what']}')]),
        onTap: its == null || !_isToChoose
            ? null
            : () {
                Feel.choose();
                onShow(way);
              },
      ),
    );
  }

  /// Over which months and in which currency a way is told: two that differ in them are not alike.
  String? _terms(Json? its) => its == null
      ? null
      : desk.many('paper.overMonths', (its['months'] as num?)?.toInt() ?? 0, {
          'from': desk.day(its['starts_on']),
          'currency': named(its['currency']),
        });

  List<Widget> _money(BuildContext context, Json way) {
    final its = mapOf(worked[way['key']]);
    final cases = mapOf(its['cases']);

    return [
      ProjectCash(its, title: _t('cashTitle')),
      RowPanel(
        key: ValueKey(way['key']),
        title: isolated('${way['title']}'),
        about: desk.t('phone.paper.cases'),
        foot: quietly(context, [
          _t('moneyNote'),
          for (final which in const ['worst', 'best'])
            if (mapOf(mapOf(cases[which])['case'])['why'] case final String why when why.isNotEmpty)
              desk.says(_project(desk, 'cases.$which'), named(why)),
        ]),
        children: [for (final measure in _worksOut(its)) _figure(context, its, measure)],
      ),
    ];
  }

  /// As planned at its end, and under it from the worse to the better case.
  Widget _figure(BuildContext context, Json its, String measure) {
    final name = _project(desk, 'figures.$measure');
    final metric = Metric.from(figureIn(its, 'base', measure));

    return EntryRow(
      name: name,
      figure: Figure(metric, kind: _measures[measure]!, marked: false),
      about: measure == 'lowest_cash' && metric.isAvailable && metric.meta['month'] is String
          ? isolated(desk.formats.bucket(metric.meta['month'] as String, 'month'))
          : null,
      beneath: quietly(context, [
        spanOfCases(desk, its, measure),
        // Why the plan has none, and where one of the other cases has none.
        for (final note in {
          for (final which in const ['base', 'worst', 'best'])
            if (figureIn(its, which, measure) case final one when one.isNotEmpty)
              for (final note in figureNotes([(name, Metric.from(one))], desk.strings)) note.text,
        })
          note,
      ]),
    );
  }
}

/// What the money of the way in view comes out of: its amounts, its months, what would change it most, how it is worked
/// out. Folded, for the figures are read first.
class PaperBehind extends StatelessWidget {
  const PaperBehind(this.way, this.its, {super.key, required this.desk});

  final Json way;

  /// The figures of [way].
  final Json its;
  final ChanceDesk desk;

  String _t(String key, [Map<String, Object?>? args]) => desk.t('paper.$key', args);

  @override
  Widget build(BuildContext context) {
    final lines = rowsOf(mapOf(way['plan'])['lines']);

    return RowPanel(
      title: desk.t('phone.paper.behind'),
      children: [
        FoldRow(
          name: _t('lines.title'),
          figureText: isolated(desk.count(lines.length)),
          beneath: lightsOf([for (final line in lines) hueOfBasis(line['basis'], context.hues)]),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [for (final line in lines) _line(context, line)],
          ),
        ),
        FoldRow(name: _t('months.title'), within: (context) => _months(context, its)),
        if (rowsOf(its['sensitivity']).isNotEmpty)
          FoldRow(name: _project(desk, 'sensitivity'), within: (_) => ProjectLevers(its)),
        FoldRow(
          name: desk.t('phone.paper.how'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final line in [
                ...notesOfProject(desk.strings, its),
                _t('cashHow'),
                _t('cashEstimate'),
              ])
                ProseText(line),
              for (final measure in _worksOut(its))
                if (desk.strings.or('strategy.parts.project.figures.${measure}Note', '')
                    case final said when said.isNotEmpty)
                  ProseText(desk.says(_project(desk, 'figures.$measure'), said)),
            ],
          ),
        ),
      ],
    );
  }

  Widget _line(BuildContext context, Json line) => EntryRow(
    name: isolated('${line['name']}'),
    lead: PointLight(hueOfBasis(line['basis'], context.hues)),
    about: inOneLine(desk, [
      _project(desk, 'bases.${line['basis']}'),
      _project(desk, 'kinds.${line['kind']}'),
    ]),
    beneath: quietly(context, [
      spanOf(desk, line),
      line['source'] == null
          ? _t('lines.noSource')
          : desk.says(_t('lines.source'), named(line['source'])),
    ]),
  );

  /// A month in which an amount is not known has no sum, and that is no nought.
  Widget _months(BuildContext context, Json its) {
    final months = rowsOf(mapOf(mapOf(its['cases'])['base'])['months']);
    String said(Object? amount) => desk.amount(amount, its['currency']) ?? desk.notKnown;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(_t('months.note'), style: context.type.bodySmall),
        for (final month in months) ...[
          Padding(
            padding: const EdgeInsets.only(top: Space.four),
            child: ProseText(
              month['month'] == null
                  ? _t('months.begin')
                  : isolated(desk.formats.bucket(month['month'] as String?, 'month')),
              style: context.type.titleSmall,
            ),
          ),
          for (final key in const ['revenue', 'costs', 'profit', 'cash', 'cash_so_far'])
            FactRow(
              _t('months.$key'),
              value: said(
                key == 'costs' ? added(month['variable_cost'], month['fixed_cost']) : month[key],
              ),
            ),
        ],
      ],
    );
  }
}

/// A part that holds nothing says so in its line. One that holds something opens on it.
Widget _part(
  BuildContext context,
  String name, {
  required String none,
  required List<Json> all,
  required ChanceDesk desk,
  List<HueStep?> lights = const [],
  String? note,
  required Widget Function(BuildContext context, Json one) row,
}) => all.isEmpty
    ? EntryRow(name: name, about: none)
    : FoldRow(
        name: name,
        figureText: isolated(desk.count(all.length)),
        beneath: lights.isEmpty ? null : lightsOf(lights),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (note != null) quietly(context, [note]),
            for (final one in all) row(context, one),
          ],
        ),
      );

/// What it takes to do it, what stands in its way, and when it is stopped.
class PaperTakes extends StatelessWidget {
  const PaperTakes(this.shown, {super.key, required this.desk, required this.person});

  final Json shown;
  final ChanceDesk desk;

  /// The name of somebody the paper gives something to. Null where nobody has it.
  final String? Function(Object? id) person;

  String _t(String key, [Map<String, Object?>? args]) => desk.t('paper.$key', args);

  @override
  Widget build(BuildContext context) {
    final hues = context.hues;
    final content = mapOf(shown['content']);
    final (capacity, steps) = (rowsOf(content['capacity']), rowsOf(content['roadmap']));
    final (risks, measures) = (rowsOf(content['risks']), rowsOf(content['measures']));
    HueStep? enough(Object? is_) => switch (is_) {
      true => hues.teal,
      false => hues.coral,
      _ => null,
    };
    HueStep? grave(Object? level) => switch (level) {
      'high' => hues.coral,
      'medium' => hues.amber,
      _ => hues.sky,
    };

    return RowPanel(
      title: desk.t('phone.paper.takes'),
      children: [
        _part(
          context,
          _t('capacity.title'),
          none: _t('capacity.none'),
          all: capacity,
          desk: desk,
          lights: [for (final its in capacity) enough(its['is_enough'])],
          row: (context, its) => EntryRow(
            name: isolated('${its['what']}'),
            lead: PointLight(enough(its['is_enough'])),
            about: _t(switch (its['is_enough']) {
              true => 'capacity.enough',
              false => 'capacity.short',
              _ => 'capacity.notKnown',
            }),
            beneath: quietly(context, [
              for (final key in const ['needs', 'has'])
                desk.says(_t('capacity.$key'), its[key] == null ? desk.notKnown : named(its[key])),
            ]),
          ),
        ),
        _part(
          context,
          _t('roadmap.title'),
          none: _t('roadmap.none'),
          all: steps,
          desk: desk,
          row: (context, its) => EntryRow(
            name: isolated('${its['what']}'),
            about: inOneLine(desk, [
              if ((its['starts_on'], its['ends_on']) case (final start?, final end?))
                daysNamed(desk.strings, {'start': start, 'end': end})
              else if ((its['starts_on'] ?? its['ends_on']) case final day?)
                desk.day(day),
              person(its['person_id']) ?? _t('roadmap.nobody'),
            ]),
            beneath: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                PlanSpan(its, among: steps, hue: hues.sky),
                if (its['done_when'] case final done?)
                  quietly(context, [desk.says(_t('roadmap.done'), named(done))]),
              ],
            ),
          ),
        ),
        ..._law(context, hues),
        _part(
          context,
          _t('risks'),
          none: _t('noRisks'),
          all: risks,
          desk: desk,
          lights: [for (final risk in risks) grave(risk['level'])],
          row: (context, risk) => EntryRow(
            name: isolated('${risk['what']}'),
            lead: PointLight(grave(risk['level'])),
            about: desk.t('says.risk.${risk['level']}'),
            beneath: quietly(context, [
              risk['answer'] == null
                  ? _t('noAnswer')
                  : _t('answer', {'what': named(risk['answer'])}),
            ]),
          ),
        ),
        _part(
          context,
          _t('stops'),
          none: _t('noStops'),
          all: [
            for (final stop in listOf(content['stops'])) {'what': stop},
          ],
          desk: desk,
          row: (_, stop) => EntryRow(name: isolated('${stop['what']}')),
        ),
        _part(
          context,
          _t('measures'),
          none: _t('noMeasures'),
          all: measures,
          desk: desk,
          note: _t('measuresNote'),
          row: (context, its) => EntryRow(
            name: isolated('${its['name']}'),
            about: desk.many(
              'work.${its['metric'] == null ? 'byHand' : 'byItself'}',
              int.tryParse('${its['over_days']}') ?? 0,
            ),
            beneath: quietly(context, [
              for (final point in rowsOf(its['checkpoints']))
                _t('checkpoint', {
                  'day': desk.day(point['on']),
                  for (final key in const ['expected', 'low', 'high'])
                    key: desk.measured(point[key], its['currency']) ?? desk.notKnown,
                }),
            ]),
          ),
        ),
      ],
    );
  }

  List<Widget> _law(BuildContext context, Spectrum hues) {
    final (law, tax) = (mapOf(shown['law']), mapOrNull(mapOf(shown['content'])['tax']));
    final state = '${law['state'] ?? 'not_researched'}';
    final settled = tax?['is_settled'];

    return [
      if (law['withheld'] == true)
        EntryRow(name: _t('law'), about: _t('lawWithheld'))
      else
        FoldRow(
          name: law['country'] == null
              ? _t('law')
              : desk.t('basis.lawOf', {'country': desk.country(law['country'])}),
          about: desk.strings('strategy.parts.law.states.$state'),
          lead: PointLight(hueOfLaw(state, hues)),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              quietly(context, [_t('lawNote')]),
              LawCard(
                law,
                isInItsRow: true,
                opens: (link) => link == null ? null : desk.tap(context, link),
              ),
            ],
          ),
        ),
      if (tax == null)
        EntryRow(name: _t('tax'), about: _t('noTax'))
      else
        EntryRow(
          name: _t('tax'),
          lead: PointLight(settled == true ? hues.teal : hues.amber),
          about: _t(switch (settled) {
            true => 'taxSettled',
            false => 'taxOpen',
            _ => 'taxUnknown',
          }),
          beneath: quietly(context, [if (tax['text'] case final String text) isolated(text)]),
        ),
    ];
  }
}

/// What it rests on, and every version that was written, with the files of the one in view.
class PaperKept extends StatelessWidget {
  const PaperKept(this.one, {super.key, required this.desk});

  final Json one;
  final ChanceDesk desk;

  String _t(String key, [Map<String, Object?>? args]) => desk.t('paper.$key', args);

  @override
  Widget build(BuildContext context) {
    final shown = mapOf(one['shown']);
    final evidence = mapOrNull(shown['evidence']);
    final count = rowsOf(evidence?['rows']).length;
    final versions = rowsOf(one['versions']);
    final mayTake = desk.may('strategy.export') && desk.may('reports.export');

    return RowPanel(
      foot: quietly(context, [
        sentenceOf(desk.strings, shown['about']),
        if (desk.mayPrepare) desk.t('phone.papersOnTheWeb'),
      ]),
      children: [
        FoldRow(
          name: _t('evidence'),
          figureText: count == 0 ? null : isolated(desk.count(count)),
          within: (_) => EvidenceList(evidence),
        ),
        FoldRow(
          name: _t('versions.title'),
          figureText: isolated(desk.count(versions.length)),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              quietly(context, [_t('versions.note')]),
              for (final its in versions) _version(context, its, shown['version']),
            ],
          ),
        ),
        if (mayTake)
          ActBar(
            firm: false,
            isEven: true,
            others: [
              PageAct(_t('versions.as.pdf'), (page) => _take(page, shown['version'], 'pdf')),
              PageAct(_t('versions.as.xlsx'), (page) => _take(page, shown['version'], 'xlsx')),
            ],
          ),
      ],
    );
  }

  Widget _version(BuildContext context, Json its, Object? shown) {
    final isShown = its['version'] == shown;
    final open = isShown
        ? null
        : desk.tap(context, '/strategy/papers/${one['id']}?version=${its['version']}');

    return EntryRow(
      name: _t('versions.one', {'n': desk.count(its['version'])}),
      about: inOneLine(desk, [
        desk.label(its['review']),
        if (isShown) _t('versions.shown').replaceFirst(RegExp(r'\.$'), ''),
      ]),
      beneath: quietly(context, [
        its['by'] == null
            ? desk.time(its['written_on'])
            : _t('versions.by', {'name': named(its['by']), 'when': desk.time(its['written_on'])}),
      ]),
      goesOn: open != null,
      onTap: open,
    );
  }

  /// Made by the server from what this reader is shown, and handed to the phone to open or keep.
  Future<String?> _take(BuildContext page, Object? version, String format) async {
    final made = await desk.repository.makeFile(idOf(one['id']), idOf(version), format);
    if (page.mounted) {
      await shareDownload(
        page,
        desk.auth,
        '/exports/download/${Uri.parse('${made['download_url']}').pathSegments.lastOrNull}',
        '${one['name']}.$format',
      );
    }

    return null;
  }
}
