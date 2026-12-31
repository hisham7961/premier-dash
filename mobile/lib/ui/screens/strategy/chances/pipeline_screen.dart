/// What the company could do next, from the first sign to what was learned: by the stage each is at, as a
/// list, and what came of those that ended. A place in the order never stands without how much is known.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/chances_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../office/brief_points.dart' show PointLight;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/listing.dart';
import '../parts/nothing_yet.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'chance_desk.dart';
import 'chance_way.dart';
import 'paper_lead.dart' show quietly;

class PipelineScreen extends StatefulWidget {
  const PipelineScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> start;

  @override
  State<PipelineScreen> createState() => _PipelineScreenState();
}

class _PipelineScreenState extends State<PipelineScreen> {
  /// The stage the finger holds: the list under the way has no other.
  late String? _stage = switch (widget.start['stage']) {
    final stage? when journey.contains(stage) || ended.contains(stage) => stage,
    _ => null,
  };

  bool get _asksLessons => widget.start['view'] == 'lessons';

  @override
  Widget build(BuildContext context) => StrategyPage(
    hasSides: true,
    page: 'strategy.opportunities',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final repository = ChancesRepository(subject.desk);
      ChanceDesk desk(Json choices) => ChanceDesk(
        strings: Strings.of(context),
        auth: widget.auth,
        filters: widget.filters,
        repository: repository,
        isNarrowed: subject.isNarrowed,
        choices: choices,
      );
      final here = desk(const {});

      return [
        if (_asksLessons) _lessons(here),
        AsyncSection<(Json, Json, Json)>(
          shape: const LeadShape(),
          load: () async {
            final [around, choices, board] = await Future.wait([
              repository.around(),
              if (here.mayPrepare) repository.choices() else Future.value(<String, dynamic>{}),
              // What leads is of all of them, however the list under it is narrowed.
              repository.board(const {}),
            ]);

            return (around, choices, board);
          },
          builder: (context, all) => _whole(context, desk(all.$2), all.$1, all.$3),
        ),
      ];
    },
  );

  Widget _whole(BuildContext context, ChanceDesk desk, Json around, Json board) {
    final stages = rowsOf(board['data']);
    final first = firstOnTheWay(stages);
    final begin = _begin(desk);
    final hasNone =
        !desk.isNarrowed &&
        mapOf(board['meta'])['withheld'] != true &&
        stages.isNotEmpty &&
        stages.every((stage) => totalAt(stage) == 0);
    Widget lead(Cuts? grip) => ChancesOnTheWay(
      stages,
      desk: desk,
      chosen: _stage,
      onChoose: (stage) => setState(() => _stage = stage),
      grip: grip,
    );
    Widget next(Cuts? grip) => NextOnTheWay(first!, desk: desk, grip: grip);

    return Sides([
      if (hasNone)
        NothingYet(desk.t('pipeline.none'), begins: desk.mayPrepare ? begin : null)
      else if (stages.any((stage) => totalAt(stage) > 0))
        if (first == null)
          lead(null)
        else if (Gripping.isFor(context))
          Gripping(above: lead, below: next, share: 0.57)
        else ...[
          lead(null),
          next(null),
        ],
      if (desk.mayPrepare && !hasNone)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Act(begin.label, sign: Signs.add, onPressed: () => begin.form!(context)),
        ),
      if (!hasNone) Aside(_list(desk, around)),
      RowPanel(
        title: desk.t('phone.beside'),
        children: [
          _look(context, desk, mapOrNull(around['look'])),
          if (!_asksLessons)
            FoldRow(
              name: desk.t('pipeline.views.lessons'),
              about: desk.t('lessons.note'),
              within: (_) => _lessons(desk),
            ),
        ],
      ),
    ]);
  }

  Widget _list(ChanceDesk desk, Json around) {
    String t(String key) => desk.t('pipeline.$key');
    return CenterList(
      key: ValueKey(_stage),
      title: t('list'),
      search: t('search'),
      isNarrowed: desk.isNarrowed,
      // Those that are settled are left out until somebody asks for them, and the list says so.
      start: {
        for (final MapEntry(:key, :value) in widget.start.entries)
          if (key != 'view' && key != 'stage' && (key, value) != ('sort', 'priority')) key: value,
        'stage': _stage ?? widget.start['stage'] ?? 'open',
      },
      opening: Opening('stage', value: 'open', said: t('stages.open')),
      ask: (filters, page) =>
          desk.repository.list({...filters, 'stage': filters['stage'] ?? 'all'}, page),
      filters: [
        FormAsk.choice('stage', t('stage'), [
          for (final stage in const ['open', 'settled']) (stage, t('stages.$stage'), null),
          ...desk.optionsIn(around['stages']),
        ]),
        FormAsk.choice('type', t('type'), desk.optionsIn(around['types'])),
        FormAsk.choice('whose', t('owner'), [
          for (final whose in const ['mine', 'nobody']) (whose, t('whose.$whose'), null),
        ]),
        // The highest priority first is the order it has until another is asked for.
        FormAsk.choice('sort', t('order'), [
          for (final sort in const ['due', 'found']) (sort, t('sorts.$sort'), null),
        ], hint: t('sorts.priority')),
      ],
      none: (filters, {required isNarrowed}) {
        final others = filters.keys.where((name) => name != 'stage' && name != 'sort');
        if (!desk.isNarrowed && others.isEmpty) {
          if (filters['stage'] == null) return t('none');
          if (filters['stage'] == 'open') return desk.t('phone.noneOpen');
        }

        return desk.strings('strategy.parts.region.narrowed');
      },
      notes: _notes(desk),
      row: (one) => ChanceRow(desk, one),
      together: (rows, filters) => ChanceRows(
        rows,
        desk: desk,
        hasStages: !journey.contains(filters['stage']) && !ended.contains(filters['stage']),
      ),
    );
  }

  Widget _lessons(ChanceDesk desk) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('lessons.$key', args);

    return CenterList(
      title: t('title'),
      ask: (_, page) => desk.repository.lessons(page),
      none: (_, {required isNarrowed}) => t('none'),
      notes: (answer) => [if (_asksLessons) t('note'), ..._notes(desk)(answer)],
      row: (one) => RowTile(
        title: isolated(desk.title(one['opportunity'])),
        chips: [desk.chip(one['outcome'])],
        lines: [
          if (listOf(one['reasons']).isNotEmpty)
            t('because', {'reasons': desk.names(listOf(one['reasons']))}),
          if (desk.label(one['chosen']) case final what?) t('then', {'what': what}),
          one['by'] == null
              ? desk.day(one['on'])
              : t('by', {'name': named(one['by']), 'day': desk.day(one['on'])}),
        ],
        // A row that is read opens its record by a line of its own.
        children: [
          if (one['lesson'] case final String lesson) QuoteText(lesson),
          Builder(
            builder: (context) => switch (desk.tap(
              context,
              '/strategy/pipeline/${mapOf(one['opportunity'])['id']}?tab=work',
            )) {
              final open? => LinkLine(desk.t('phone.openOne'), open),
              null => const SizedBox.shrink(),
            },
          ),
        ],
      ),
    );
  }
}

List<String> Function(Json answer) _notes(ChanceDesk desk) =>
    (answer) => [
      if (mapOf(answer['meta'])['withheld'] == true) desk.strings('strategy.parts.region.withheld'),
    ];

const _answered = ['found', 'nothing', 'does_not_apply'];

/// When the center looked for opportunities last, and what it asked. Only a question that was answered may say that
/// nothing was found; one that could not be asked says why instead.
Widget _look(BuildContext context, ChanceDesk desk, Json? its) {
  String t(String key, [Map<String, Object?>? args]) => desk.t('look.$key', args);
  final questions = rowsOf(its?['questions']);
  bool isOpen(Json one) => !_answered.contains(wordOf(one['answer']));
  // How many signs a question brought, by what became of them: `{new, more, same, left_out, reopened}`.
  int came(Json question, List<String> kinds) =>
      kinds.fold(0, (sum, kind) => sum + ((mapOf(question['came'])[kind] as num?)?.toInt() ?? 0));
  // What could not be answered stands first: it is what a reader has to know of a short list.
  final sorted = [
    ...questions.where(isOpen),
    for (final answer in _answered) ...questions.where((one) => wordOf(one['answer']) == answer),
  ];
  final open = questions.where(isOpen).length;

  return FoldRow(
    name: t('title'),
    about: its == null
        ? t('never')
        : wordOf(its['state']) == 'running'
        ? t('running')
        : t('last', {'when': desk.time(its['done_at'] ?? its['started_at'])}),
    beneath: open > 0 ? quietly(context, [desk.many('look.open', open)]) : null,
    within: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (desk.mayPrepare)
          ActBar(
            firm: false,
            first: PageAct(t('now'), (_) async {
              await desk.repository.lookNow();

              return t('asked');
            }),
          ),
        if (sorted.isNotEmpty) Text(t('questions'), style: context.type.titleSmall),
        for (final one in sorted)
          EntryRow(
            name: desk.label(one['question']) ?? '',
            lead: PointLight(switch (wordOf(one['answer'])) {
              'found' => context.hues.teal,
              'nothing' || 'does_not_apply' => null,
              _ => context.hues.amber,
            }),
            about: beside(desk.strings, [
              desk.label(one['answer']),
              sentenceOf(desk.strings, one['why']),
              if (came(one, const ['new', 'more', 'same', 'reopened']) case final all when all > 0)
                t('came', {'n': desk.count(all)}),
              if (came(one, const ['left_out']) case final out when out > 0)
                desk.t('phone.leftOut', {'n': desk.count(out)}),
            ]),
          ),
      ],
    ),
  );
}

/// An idea somebody has on the way: what it is and why they think of it. The rest can stay open.
PageAct _begin(ChanceDesk desk) {
  String t(String key) => desk.t('form.$key');

  return askingAct(
    t('begin'),
    body: t('beginNote'),
    said: t('begun'),
    asks: (_) => [
      FormAsk.words('title', t('title'), required: true),
      FormAsk.choice('type', t('type'), desk.options('types'), required: true),
      FormAsk.choice('scope', t('scope'), desk.options('scopes'), required: true),
      FormAsk.words('because', t('because'), hint: t('becauseHint'), lines: 3, required: true),
      FormAsk.choice('country', t('country'), [
        for (final MapEntry(key: code, value: name) in countriesOf(desk.strings).entries)
          (code, name, null),
      ], hint: t('countryHint')),
      FormAsk.choice('owner_id', t('owner'), desk.people()),
    ],
    send: (answers) async {
      final title = '${answers['title']}'.trim();
      await desk.repository.begin({
        // One name is enough, in the language it was written in.
        RegExp('[\u0600-\u06ff]').hasMatch(title) ? 'title_ar' : 'title': title,
        for (final name in const ['type', 'scope', 'because', 'country']) name: ?answers[name],
        'owner_id': ?int.tryParse('${answers['owner_id']}'),
      });

      return null;
    },
  );
}
