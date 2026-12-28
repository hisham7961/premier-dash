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
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/listing.dart';
import '../parts/narrowed.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'chance_desk.dart';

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
  static const _views = ['board', 'list', 'lessons'];

  late String _view = _views.contains(widget.start['view']) ? widget.start['view']! : 'board';

  @override
  Widget build(BuildContext context) => StrategyPage(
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
        ProseText(here.t('pipeline.subtitle')),
        if (here.tap(context, '/strategy/papers') case final papers?)
          LinkLine(here.t('pages.papers'), papers),
        CenterTabs(
          tabs: [for (final view in _views) (view, here.t('pipeline.views.$view'))],
          value: _view,
          onChanged: (view) => setState(() => _view = view),
        ),
        if (_view == 'lessons')
          _lessons(here)
        else
          AsyncSection<(Json, Json)>(
            rows: 6,
            load: () async {
              final [around, choices] = await Future.wait([
                repository.around(),
                if (here.mayPrepare) repository.choices() else Future.value(<String, dynamic>{}),
              ]);

              return (around, choices);
            },
            builder: (context, both) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                _Look(desk(both.$2), mapOrNull(both.$1['look'])),
                if (_view == 'list')
                  _list(desk(both.$2), both.$1)
                else
                  _Board(desk(both.$2), both.$1, start: widget.start),
              ],
            ),
          ),
      ];
    },
  );

  Widget _list(ChanceDesk desk, Json around) {
    String t(String key) => desk.t('pipeline.$key');

    return CenterList(
      title: t('list'),
      search: t('search'),
      isNarrowed: desk.isNarrowed,
      // Those that are settled are left out until somebody asks for them, and the list says so.
      start: {'stage': 'open', ...widget.start},
      opening: Opening('stage', value: 'open', said: t('stages.open')),
      ask: (filters, page) =>
          desk.repository.list({...filters, 'stage': filters['stage'] ?? 'all'}, page),
      filters: [
        FormAsk.choice('stage', t('stage'), [
          for (final stage in const ['open', 'settled']) (stage, t('stages.$stage'), null),
          ...desk.optionsIn(around['stages']),
        ]),
        ..._filters(desk, around),
        FormAsk.choice('sort', t('order'), [
          for (final sort in const ['priority', 'due', 'found']) (sort, t('sorts.$sort'), null),
        ]),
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
      row: (one) => ChanceRow(desk, one, withStage: true),
    );
  }

  Widget _lessons(ChanceDesk desk) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('lessons.$key', args);

    return CenterList(
      title: t('title'),
      ask: (_, page) => desk.repository.lessons(page),
      none: (_, {required isNarrowed}) => t('none'),
      notes: (answer) => [t('note'), ..._notes(desk)(answer)],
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

/// What the board and the list are both narrowed by. The names of the types come with the answer.
List<FormAsk> _filters(ChanceDesk desk, Json around) => [
  FormAsk.choice('type', desk.t('pipeline.type'), desk.optionsIn(around['types'])),
  FormAsk.choice('whose', desk.t('pipeline.owner'), [
    for (final whose in const ['mine', 'nobody']) (whose, desk.t('pipeline.whose.$whose'), null),
  ]),
];

/// The first of each stage. A stage with nothing in it is named beneath, so that an empty place is not read
/// as something that failed to load.
class _Board extends StatelessWidget {
  const _Board(this.desk, this.around, {required this.start});

  final ChanceDesk desk;
  final Json around;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('pipeline.$key', args);

    return NarrowedAnswer(
      search: t('search'),
      filters: _filters(desk, around),
      start: {
        for (final name in const ['type', 'whose']) name: ?start[name],
        'q': ?wordsOfLink(start),
      },
      ask: desk.repository.board,
      builder: (context, answer, filters, _) {
        final stages = rowsOf(answer['data']);
        int total(Json stage) => (stage['total'] as num?)?.toInt() ?? 0;
        final vacant = desk.names([
          for (final stage in stages)
            if (total(stage) == 0) desk.label(stage['stage']),
        ]);
        final filled = [
          for (final stage in stages)
            if (total(stage) > 0) stage,
        ];
        String listOfStage(Object? stage) => Uri(
          path: '/strategy/pipeline',
          queryParameters: {'view': 'list', 'stage': '$stage', ...filters},
        ).toString();

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (filled.isEmpty)
              SectionCard(
                child: ProseText(
                  nothingHere(
                    desk.strings,
                    isNarrowed: desk.isNarrowed || filters.isNotEmpty,
                    otherwise: t('none'),
                  ),
                ),
              )
            else
              ProseText(t('boardNote'), style: Theme.of(context).textTheme.bodySmall),
            for (final stage in filled)
              RowsCard(
                title: '${desk.label(stage['stage'])} ${desk.count(total(stage))}',
                most: 4,
                rows: [for (final one in rowsOf(stage['rows'])) ChanceRow(desk, one)],
                foot: [
                  if (total(stage) > rowsOf(stage['rows']).length)
                    if (desk.tap(context, listOfStage(wordOf(stage['stage']))) case final all?)
                      LinkLine(t('allOf', {'n': desk.count(total(stage))}), all),
                ],
              ),
            if (filled.isNotEmpty && vacant != null)
              ProseText(
                t('vacant', {'stages': vacant}),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            for (final note in _notes(desk)(answer)) ProseText(note),
          ],
        );
      },
    );
  }
}

/// When the center looked for opportunities last, and what it asked. Only a question that was answered may
/// say that nothing was found; one that could not be asked says why instead.
class _Look extends StatelessWidget {
  const _Look(this.desk, this.look);

  final ChanceDesk desk;
  final Json? look;

  static const _answered = ['found', 'nothing', 'does_not_apply'];

  /// How many signs a question brought, by what became of them: `{new, more, same, left_out, reopened}`.
  static int _came(Json question, List<String> kinds) =>
      kinds.fold(0, (sum, kind) => sum + ((mapOf(question['came'])[kind] as num?)?.toInt() ?? 0));

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) => desk.t('look.$key', args);
    final its = look;
    final questions = rowsOf(its?['questions']);
    bool isOpen(Json one) => !_answered.contains(wordOf(one['answer']));
    // What could not be answered stands first: it is what a reader has to know of a short list.
    final sorted = [
      ...questions.where(isOpen),
      for (final answer in _answered) ...questions.where((one) => wordOf(one['answer']) == answer),
    ];
    final open = questions.where(isOpen).length;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          ProseText(
            its == null
                ? t('never')
                : wordOf(its['state']) == 'running'
                ? t('running')
                : t('last', {'when': desk.time(its['done_at'] ?? its['started_at'])}),
          ),
          if (open > 0) ProseText(desk.many('look.open', open)),
          if (desk.mayPrepare)
            ActBar(
              firm: false,
              others: [
                PageAct(t('now'), (_) async {
                  await desk.repository.lookNow();

                  return t('asked');
                }),
                _begin(desk),
              ],
            ),
          if (sorted.isNotEmpty)
            Folded(
              title: t('questions'),
              bare: true,
              children: [
                for (final one in sorted)
                  RowTile(
                    title: desk.label(one['question']) ?? '',
                    chips: [desk.chip(one['answer'])],
                    lines: [
                      sentenceOf(desk.strings, one['why']),
                      if (_came(one, const ['new', 'more', 'same', 'reopened']) case final came
                          when came > 0)
                        t('came', {'n': desk.count(came)}),
                      if (_came(one, const ['left_out']) case final out when out > 0)
                        desk.t('phone.leftOut', {'n': desk.count(out)}),
                    ],
                  ),
              ],
            ),
        ],
      ),
    );
  }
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
