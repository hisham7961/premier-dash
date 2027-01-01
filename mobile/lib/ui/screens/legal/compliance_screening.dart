/// Names of the entity compared with sanctions lists, and what somebody decided about each likeness.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart' show figureRun;
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'compliance_pieces.dart';
import 'decided_likenesses.dart';

/// Names of this entity compared with sanctions lists somebody uploaded.
///
/// No line here can say "clear". A comparison says which list it used and how old that list was; a
/// likeness is a name on a list that a person still has to look at; and a name nothing was compared
/// with is reported as not compared.
class ScreeningPanel extends StatelessWidget {
  const ScreeningPanel(this.desk, {super.key});

  final ComplianceDesk desk;

  /// How alike two spellings are, sent as a share of one and read as a per cent.
  /// So many of the pairs that wait are drawn by how alike they are; of the others it is said in words.
  static const _drawn = 4;

  static String _alike(Object? share) {
    final part = Decimal.tryParse(share);
    if (part == null) return '—';
    final (whole, hundredths) = part.roundTo(2).split();

    return figureRun('${int.parse('$whole$hundredths')}', percent: true);
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    called: Strings.of(context)('legal.compliance.screening.history'),
    load: desk.repository.screenings,
    panel: true,
    rows: 4,
    builder: (context, answer) => _screen(context, rowsOf(answer['data']), mapOf(answer['meta'])),
  );

  Widget _screen(BuildContext context, List<Json> runs, Json meta) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final words = mapOf(meta['words']);
    final position = Metric.from(meta['position']);
    final searched = countOf(position.meta['runs_that_searched_a_dated_list']);
    final unsearched = countOf(position.meta['runs_that_reached_no_usable_list']);
    final onFile = countOf(meta['on_file']);

    /// Likenesses that wait for a person, before the history of what was compared.
    final waiting = [
      for (final run in runs)
        for (final match in rowsOf(run['matches']))
          if (match['adjudication'] == 'pending') (run, match),
    ];

    String listNamed(Object? list) => listCalled(strings, formats, list);
    final decisions = rowsOf(meta['decisions']);
    final listed = countOf(meta['listed']);

    /// What was said the last time these two were compared, for whoever is asked again.
    List<String> lastTime(Json match) => switch (mapOrNull(match['before'])) {
      final before? => [
        strings('legal.compliance.screening.lastTime', {
          'decision': kept(wordFor(strings, words['adjudications'], before['adjudication'])),
          'name': kept(before['decided_by']),
          'when': formats.dateTime('${before['decided_at']}'),
          'reason': kept(before['reason']),
        }),
        if (before['marked'] == true) strings('legal.compliance.screening.stillMarked'),
      ],
      null => const [],
    };

    final decides = desk.can('legal.approve_actions');
    final first = waiting.firstOrNull;
    final marked = [
      for (final one in decisions)
        if (one['marked'] == true) one,
    ];
    final compares = desk.mayWrite
        ? ActBar(
            // Where nothing was compared yet, that is what the page waits for.
            first: onFile > 0 ? _all(strings, onFile) : null,
            firm: runs.isEmpty,
            others: [_one(strings, words)],
          )
        : null;
    // Comparisons that found nothing, or found something or could not be made.
    final silent = [
      for (final run in runs)
        if (run['outcome'] != 'blocked' && run['potential_matches'] == 0) run,
    ];
    final spoke = [
      for (final run in runs)
        if (!silent.contains(run)) run,
    ];
    final sameList = sharedState(
      runs,
      (run) => run['list'] == null ? null : listNamed(run['list']),
    );
    final lists = rowsOf(meta['lists']);
    final counted = listed > 0 ? strings.plural('legal.compliance.screening.listed', listed) : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...gripped(
          context,
          above: (grip) => PartLead(
            title: strings('legal.compliance.screening.waiting'),
            grip: grip,
            // With nothing compared there is no count to print: a nought would read as "nothing found".
            answer: position.isAvailable
                ? LeadCount(waiting.length)
                : Figure(position, kind: MetricKind.count, size: FigureSize.lead),
            beneath: [
              if (!position.isAvailable)
                SmallWords([
                  position.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
                ]),
              for (final (run, match) in waiting.take(_drawn)) _pair(context, run, match),
              // Whom an older comparison than these confirmed has no row here, and is counted all the same.
              if (counted != null && marked.isEmpty) SmallWords([counted]),
              if (first == null && runs.isEmpty) ?compares,
            ],
            foot: strings('legal.compliance.screening.neverClear'),
          ),
          below: first != null
              ? (grip) => _FirstPair(
                  desk,
                  grip: grip,
                  name: isolated('${first.$1['subject_label']}'),
                  about: [
                    wordFor(strings, words['subject_kinds'], first.$1['subject_kind']),
                    _onList(strings, first.$2),
                    listNamed(first.$1['list']),
                    ...lastTime(first.$2),
                  ],
                  act: decides ? _decide(strings, words, first.$1, first.$2) : null,
                )
              : null,
        ),
        if (waiting.length > 1)
          RowPanel(
            children: [
              for (final (at, (run, match)) in waiting.indexed.skip(1))
                EntryRow(
                  name: isolated('${run['subject_label']}'),
                  about: [
                    // One person can be both an owner and a director, and is decided about as each.
                    wordFor(strings, words['subject_kinds'], run['subject_kind']),
                    _onList(strings, match),
                    // How alike the first few are is drawn above.
                    if (at >= _drawn)
                      strings('legal.compliance.countOf', {
                        'what': strings('legal.compliance.screening.likeness'),
                        'n': _alike(match['likeness']),
                      }),
                    if (sameList == null) listNamed(run['list']),
                    ...lastTime(match),
                  ].join('\n'),
                  beneath: decides ? ActBar(others: [_decide(strings, words, run, match)]) : null,
                ),
            ],
          ),
        if (decisions.isNotEmpty)
          DecidedLikenesses(desk, decisions, words, counted: marked.isEmpty ? null : counted),
        RowPanel(
          title: strings('legal.compliance.screening.history'),
          about: [
            if (searched > 0) strings.plural('legal.compliance.screening.searched', searched),
            if (unsearched > 0)
              strings.plural('legal.compliance.screening.notSearched', unsearched),
            if (sameList != null) '$sameList',
          ].join('\n'),
          foot: runs.isEmpty && first == null ? null : compares,
          children: [
            if (runs.isEmpty)
              ProseText(
                strings('legal.compliance.screening.noRuns'),
                style: context.type.bodyMedium,
              ),
            for (final run in spoke) _run(context, words, run, isListed: sameList == null),
            if (silent.isNotEmpty)
              CalmLine(
                strings('legal.compliance.countOf', {
                  'what': strings('legal.compliance.screening.similar'),
                  'n': formats.count(0),
                }),
                {for (final run in silent) isolated('${run['subject_label']}')}.toList(),
                [for (final run in silent) _run(context, words, run, isListed: sameList == null)],
              ),
          ],
        ),
        RowPanel(
          title: strings('legal.compliance.screening.lists'),
          about: desk.can('legal.manage_settings')
              ? strings('legal.compliance.screening.listsAtADesk')
              : null,
          children: [
            if (lists.isEmpty)
              ProseText(
                strings('legal.compliance.screening.noLists'),
                style: context.type.bodyMedium,
              ),
            for (final list in lists)
              EntryRow(
                name: isolated(said(strings, list, 'publisher')),
                state: NewsMark(
                  strings(
                    'legal.compliance.screening.${list['usable'] == true ? 'usable' : 'cannotBeUsed'}',
                  ),
                  news: list['usable'] == true ? News.good : News.watch,
                ),
                about: [
                  together(strings, [
                    list['published_on'] == null
                        ? strings('legal.compliance.screening.undatedList')
                        : formats.date('${list['published_on']}'),
                    strings('legal.compliance.countOf', {
                      'what': strings('legal.compliance.screening.names'),
                      'n': formats.count(countOf(list['names'])),
                    }),
                  ]),
                  said(strings, list, 'because'),
                ].where((line) => line.isNotEmpty).join('\n'),
              ),
          ],
        ),
        ExplainNotes([
          strings('legal.compliance.screening.howCompared', {
            'likeness': _alike(meta['likeness_from']),
          }),
        ], title: strings('legal.compliance.screening.howTitle')),
      ],
    );
  }

  static String _onList(Strings strings, Json match) => strings('legal.compliance.countOf', {
    'what': strings('legal.compliance.screening.onTheList'),
    'n': together(strings, [match['name_on_list'], match['reference']]),
  });

  /// The name on file, how alike the two are written, and the bar of it.
  Widget _pair(BuildContext context, Json run, Json match) {
    final strings = Strings.of(context);
    final share = (double.tryParse('${match['likeness']}') ?? 0) * 100;

    return Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          NameAndFigure(
            least: 0,
            way: Directionality.of(context),
            children: [
              ProseText(isolated('${run['subject_label']}'), style: context.type.titleSmall),
              Text(
                _alike(match['likeness']),
                semanticsLabel:
                    '${strings('legal.compliance.screening.likeness')} ${_alike(match['likeness'])}',
                style: context.type.titleSmall,
              ),
            ],
          ),
          ExcludeSemantics(
            child: InHue((hues) => hues.amber, child: Bullet(value: share, of: 100)),
          ),
        ],
      ),
    );
  }

  PageAct _decide(Strings strings, Json words, Json run, Json match) => PageAct.asking(
    strings('legal.compliance.screening.decide'),
    (context) => desk.ask(
      context,
      title: strings('legal.compliance.screening.decideTitle'),
      note: [
        strings('legal.compliance.screening.decideNote', {
          'name': isolated('${run['subject_label']}'),
          'listed': isolated('${match['name_on_list']}'),
        }),
        strings('legal.compliance.screening.follows'),
      ].join(' '),
      questions: matchQuestions(
        strings,
        words,
        opensRisk: desk.mayWrite && match['open_risk_id'] == null,
      ),
      save: (sent) => desk.repository.decideMatch(idOf(match['id']), sent),
    ),
  );

  PageAct _all(Strings strings, int onFile) => PageAct(
    strings.plural('legal.compliance.screening.compareAll', onFile),
    (_) async => _came(strings, await desk.repository.screen({'everybody_on_file': true})),
  );

  PageAct _one(Strings strings, Json words) => PageAct.asking(
    strings('legal.compliance.screening.compareOne'),
    (context) => desk.ask(
      context,
      title: strings('legal.compliance.screening.compareOne'),
      note: strings('legal.compliance.screening.compareNote'),
      action: strings('legal.compliance.screening.compare'),
      questions: screeningQuestions(strings, words),
      save: desk.repository.screen,
      done: (answer) => _came(strings, answer),
    ),
  );

  /// Who was compared, with which list and when, and what came of it where that is news.
  Widget _run(BuildContext context, Json words, Json run, {required bool isListed}) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final found = run['potential_matches'];

    return EntryRow(
      name: isolated('${run['subject_label']}'),
      state: run['outcome'] == 'completed'
          ? null
          : NewsMark(
              wordFor(strings, words['outcomes'], run['outcome']),
              news: run['outcome'] == 'blocked' ? News.watch : newsOf(run['outcome']),
            ),
      about: [
        wordFor(strings, words['subject_kinds'], run['subject_kind']),
        if (found == null)
          strings('legal.compliance.screening.notCompared')
        else
          strings('legal.compliance.countOf', {
            'what': strings('legal.compliance.screening.similar'),
            'n': formats.count(countOf(found)),
          }),
        said(strings, run, 'because'),
        together(strings, [
          if (isListed) listCalled(strings, formats, run['list']),
          formats.dateTime('${run['ran_at']}'),
        ]),
      ].where((line) => line.isNotEmpty).join('\n'),
    );
  }

  /// What a comparison came to, in one line. A name nobody found is never called clear.
  static String _came(Strings strings, Json answer) {
    final data = answer['data'];
    final compared = [
      for (final run in data is List ? rowsOf(data) : [mapOf(data)])
        if (run['potential_matches'] != null) run,
    ];
    if (compared.isEmpty) return strings('legal.compliance.screening.nothingCompared');

    final found = compared.fold(0, (sum, run) => sum + countOf(run['potential_matches']));

    return found > 0
        ? strings.plural('legal.compliance.screening.found', found)
        : strings('legal.compliance.screening.noneFound');
  }
}

/// The likeness that is decided first: on lime for whoever may decide it.
class _FirstPair extends StatelessWidget {
  const _FirstPair(this.desk, {required this.name, required this.about, this.act, this.grip});

  final ComplianceDesk desk;
  final String name;
  final List<String> about;
  final PageAct? act;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: act == null ? Rank.usual : Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Headline(Strings.of(context)('legal.compliance.screening.toDecide')),
          ),
          ProseText(name, style: context.type.titleLarge),
          SmallWords(about),
          if (act case final one?) ActBar(first: one),
        ],
      ),
    ),
  );
}
