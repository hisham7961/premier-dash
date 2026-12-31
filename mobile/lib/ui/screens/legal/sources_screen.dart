/// Where the law is published, what was read there, and what no longer says what is on record.
///
/// Nothing on this page changes a rule. A changed text waits for a person, and what follows from it
/// is decided on that text's own page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/places_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'change_screen.dart';
import 'duty_pieces.dart';
import 'found_pages_screen.dart';
import 'law_pieces.dart';
import 'law_search_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart';
import 'paper_pieces.dart';
import 'place_parts.dart';
import 'searched_list.dart';
import 'source_pieces.dart';
import 'source_screen.dart';

class SourcesScreen extends StatelessWidget {
  const SourcesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    // A source belongs to a country and to no entity.
    final desk = Desk(auth: auth, filters: filters, entity: const {});

    return LegalPage(
      module: LegalModule.sources,
      title: Strings.of(context)('legal.source.title'),
      auth: auth,
      filters: filters,
      follows: const {ViewPart.place},
      regions: (context, subject) => [
        AsyncSection<(Json, Json, Json?)>(
          rows: 6,
          panel: true,
          load: () async {
            final (sources, places, open) = await (
              desk.law.sources(subject.view),
              desk.law.places(subject.view),
              // What waits is asked for again in its own place where it did not come.
              desk.law
                  .changes(state: 'open', view: subject.view)
                  .then<Json?>((answer) => answer, onError: (Object _) => null),
            ).wait;

            return (sources, places, open);
          },
          builder: (context, answers) => _Registry(
            desk: desk,
            view: subject.view,
            sources: rowsOf(answers.$1['data']),
            worded: mapOf(mapOf(answers.$1['meta'])['worded']),
            places: rowsOf(answers.$2['data']),
            open: answers.$3,
          ),
        ),
        // What was only found stands on pages of its own, and is not for somebody from outside.
        if (!desk.fromOutside)
          RowPanel(
            children: [
              for (final (words, page) in [
                ('found', FoundPagesScreen(auth: auth, filters: filters)),
                ('looking', LawSearchScreen(auth: auth, filters: filters)),
              ])
                EntryRow(
                  name: Strings.of(context)('legal.lawSearch.parts.$words'),
                  goesOn: true,
                  onTap: () => _open(context, page),
                ),
            ],
          ),
      ],
    );
  }
}

/// Opens the page of a source or of a change, and reads this one again on the way back.
Future<void> _open(BuildContext context, Widget page) async {
  await openPage<void>(context, page);
  if (context.mounted) await SectionedPage.refresh(context);
}

/// Says what was done where the act has words for it, and reads the page again.
Future<void> _done(BuildContext context, Object answer) {
  if (answer is String) sayDone(context, answer);

  return SectionedPage.refresh(context);
}

class _Registry extends StatelessWidget {
  const _Registry({
    required this.desk,
    required this.view,
    required this.sources,
    required this.worded,
    required this.places,
    required this.open,
  });

  final Desk desk;

  /// The changed texts that wait. Null where the answer did not come.
  final Json? open;

  /// The place all of it is narrowed to, as the parameters of a request.
  final Map<String, String> view;
  final List<Json> sources;

  /// What a source can be, in words.
  final Json worded;

  /// What is on record about each country and place.
  final List<Json> places;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final known = [for (final row in places) mapOf(row['jurisdiction'])];
    final add = !desk.keepsSources || known.isEmpty
        ? null
        : RecordAct.asking(
            strings('legal.source.add'),
            () => LoadedSheet<List<Json>>(
              load: PlacesRepository(desk.auth.api).authorities,
              builder: (context, authorities) {
                List<FormAsk> asks(Json answers) =>
                    sourceAsks(strings, worded, known, authorities, answers);

                return FormSheet(
                  title: strings('legal.source.add'),
                  action: strings('legal.source.add'),
                  asks: asks,
                  settle: settleSource,
                  mayWait: sourceMayWait,
                  send: (answers) async {
                    final names = asks(answers).map((ask) => ask.name);
                    await desk.law.add(sourceBody(filledIn(names, answers), known));

                    return strings('legal.source.added');
                  },
                );
              },
            ),
          );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (sources.isEmpty) ...[
          Tile(
            rank: Rank.lead,
            child: Blank(
              sign: Signs.book,
              title: strings(view.isEmpty ? 'legal.source.none' : 'legal.source.noneMatch'),
              body: strings(switch ((view.isEmpty, known.isEmpty)) {
                (false, _) => 'legal.view.nothing',
                (_, true) => 'legal.source.noPlaceBody',
                _ => 'legal.source.noneBody',
              }),
              act: add == null
                  ? null
                  : IntrinsicWidth(child: ActRow([add], done: (answer) => _done(context, answer))),
            ),
          ),
        ] else ...[
          if (Gripping.isFor(context))
            Gripping(above: (grip) => _lead(strings, grip), below: (grip) => _waits(known, grip))
          else ...[
            _lead(strings),
            _waits(known),
          ],
          _disagreeing(strings),
          Tile(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // What has to be brought or settled is for whoever works here.
                if (!desk.fromOutside) ...[
                  _asked(strings),
                  _uncompared(strings),
                  _settledEarlier(strings),
                ],
                for (final which in ['toCome', 'decided'])
                  PartOfPlace(
                    name: strings('legal.change.earlier.$which'),
                    child: _Feed(desk: desk, view: view, places: known, which: which),
                  ),
              ],
            ),
          ),
          _Sources(desk: desk, sources: sources, worded: worded, places: known, add: add),
        ],
        if (places.isNotEmpty) _Places(desk: desk, places: places),
        if (sources.isNotEmpty)
          ExplainNotes([
            strings('legal.source.howRead'),
            strings('legal.source.howClosed'),
            strings('legal.source.howRules'),
          ], title: strings('legal.source.howItWorks')),
      ],
    );
  }

  Widget _waits(List<Json> known, [Cuts? grip]) => _Waits(
    desk: desk,
    view: view,
    places: known,
    answer: open,
    waiting: waitingIn(sources),
    grip: grip,
  );

  /// How many were read in time, and the lanes of those that hold it back.
  Widget _lead(Strings strings, [Cuts? grip]) {
    int count(String code) => sources.where((row) => healthOf(row) == code).length;
    final watched = byUrgency(strings, [
      for (final row in sources)
        if (healthOf(row) != 'not_watched') row,
    ])..sort((a, b) => _weight(a) - _weight(b));
    final notWatched = count('not_watched');

    return Tile(
      title: watched.isEmpty ? null : strings('legal.source.readOnTime'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (watched.isEmpty)
              ProseText(
                strings.plural('legal.source.notWatched', notWatched),
                style: context.type.headlineSmall,
              )
            else
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: Space.three,
                children: [
                  Text(
                    formatsOf(context).count(count('current')),
                    style: FigureSize.lead.style(context),
                  ),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.only(bottom: Space.two),
                      child: ProseText(
                        strings('legal.monitoring.ofAll', {
                          'n': formatsOf(context).count(watched.length),
                        }),
                        style: context.type.bodySmall,
                      ),
                    ),
                  ),
                ],
              ),
            for (final row in watched.take(_lanes)) _lane(context, strings, row),
            FractionallySizedBox(
              widthFactor: grip == null ? 1 : 0.46,
              alignment: AlignmentDirectional.centerStart,
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: grip == null ? 0 : Space.seven),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    for (final line in [
                      if (count('overdue') case final n when n > 0)
                        strings.plural('legal.source.overdue', n),
                      if (count('out_of_reach') case final n when n > 0)
                        strings.plural('legal.source.outOfReach', n),
                      if (watched.isNotEmpty && notWatched > 0)
                        strings.plural('legal.source.notWatched', notWatched),
                    ])
                      ProseText(line, style: context.type.bodySmall),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  static const _lanes = 4;

  /// Late first, then what was never reached, then what runs.
  static int _weight(Json source) => switch (healthOf(source)) {
    'withdrawn' || 'out_of_reach' => 0,
    'overdue' => 1,
    'current' => 3,
    _ => 2,
  };

  Widget _lane(BuildContext context, Strings strings, Json source) => MergeSemantics(
    child: RowTouch(
      padding: EdgeInsets.zero,
      onTap: () => _open(context, SourceScreen(desk: desk, id: idOf(source['id']))),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        spacing: Space.two,
        children: [
          NameAndFigure(
            least: 0,
            way: Directionality.of(context),
            children: [
              Text(isolated(nameOf(strings, source) ?? ''), style: context.type.titleSmall),
              Text(_lastRead(context, strings, source), style: context.type.bodySmall),
            ],
          ),
          laneOf(source),
        ],
      ),
    ),
  );

  /// Sources this platform could not read. Somebody has to open each one and bring its text.
  Widget _asked(Strings strings) => _Part(
    title: strings('legal.source.asked'),
    isOpen: true,
    called: (row) => nameOf(strings, row['source']),
    note: strings('legal.source.askedIntro'),
    load: () => desk.law.askedFor(view),
    rows: (context, answer) => [
      for (final row in rowsOf(answer['data']))
        if (mapOrNull(row['source']) case final source?) _toBring(context, strings, row, source),
    ],
  );

  Widget _toBring(BuildContext context, Strings strings, Json row, Json source) {
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        PanelRow(
          onTap: () => _open(context, SourceScreen(desk: desk, id: idOf(source['id']))),
          children: [
            Text(isolated(nameOf(strings, source) ?? ''), style: theme.textTheme.titleMedium),
            ProseText(saidOf(strings, row['why']) ?? '', style: theme.textTheme.bodyMedium),
            ProseText(
              strings('legal.source.askedOn', {
                'date': isolated(formatsOf(context).date(row['asked_at'] as String?)),
              }),
              style: theme.textTheme.bodySmall,
            ),
            if (source['text_is_permitted'] != true)
              ProseText(strings('legal.source.copyNotAllowed'), style: theme.textTheme.bodySmall),
          ],
        ),
        if (bringText(desk, strings, source) case final bring?)
          UnderRow(
            child: ActRow(
              [bring],
              done: (answer) async {
                await afterBringing(context, desk, answer);
                if (context.mounted) await SectionedPage.refresh(context);
              },
            ),
          ),
      ],
    );
  }

  /// Rules that are in force on a text nobody has held beside the original. Nothing switches them
  /// off, and the page of each text's source is where the comparison is written down.
  Widget _uncompared(Strings strings) => _Part(
    title: strings('legal.source.uncompared'),
    called: (row) => nameOf(strings, row['source']),
    note: strings('legal.source.uncomparedIntro'),
    load: () => desk.law.uncompared(view),
    rows: (context, answer) {
      final theme = Theme.of(context).textTheme;

      return [
        for (final text in rowsOf(answer['data'])) ...[
          PanelRow(
            onTap: () =>
                _open(context, SourceScreen(desk: desk, id: idOf(mapOf(text['source'])['id']))),
            children: [
              Text(isolated(nameOf(strings, text['source']) ?? ''), style: theme.titleMedium),
              ProseText(
                together(strings, [
                  named(text['version_label']),
                  if (nameOf(strings, text['place']) case final place?) named(place),
                  ?saidOf(strings, text['trust_tier']),
                ]),
                style: theme.bodySmall,
              ),
              ProseText(saidOf(strings, text['verification']) ?? '', style: theme.bodyMedium),
            ],
          ),
          UnderRow(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                for (final rule in rowsOf(text['rules']))
                  LinkText(
                    isolated(titleIn(strings, rule) ?? ''),
                    onTap: intoRule(context, desk, rule['version_id']),
                  ),
              ],
            ),
          ),
        ],
      ];
    },
  );

  /// Approved rules that answer one question differently. Both are shown, and neither is chosen.
  Widget _disagreeing(Strings strings) => AsyncSection<Json>(
    title: strings('legal.source.disagree'),
    load: () => desk.law.disagreeing(view),
    builder: (context, answer) {
      final rows = rowsOf(answer['data']);
      if (rows.isEmpty) return const SizedBox.shrink();

      // Where all of them disagree in the same way, that is said once over them.
      final why = {for (final row in rows) saidOf(strings, row['why'])};
      final isShared = why.length == 1 && rows.length > 1;

      return Tile(
        title: strings('legal.source.disagree'),
        about: [if (isShared) ?why.single, strings('legal.source.disagreeIntro')].join(' '),
        child: ShortList([for (final row in rows) _Against(row, isWhyTold: !isShared)], first: 2),
      );
    },
  );

  /// What was handed in or examined under a version of a rule that another version now governs.
  ///
  /// It stays as it was. A person says whether it stands or has to be corrected, and corrects it
  /// themselves: neither answer moves a figure.
  Widget _settledEarlier(Strings strings) => _Part(
    title: strings('legal.source.earlier'),
    isOpen: desk.settlesTheEarlier,
    called: (row) => titleIn(
      strings,
      mapOrNull((mapOrNull(row['now_under']) ?? mapOrNull(row['was_under']))?['rule']),
    ),
    note: strings('legal.source.earlierIntro'),
    load: () => desk.law.settledEarlier(view),
    rows: (context, answer) => [
      for (final row in rowsOf(answer['data'])) _earlier(context, strings, row),
    ],
  );

  Widget _earlier(BuildContext context, Strings strings, Json row) {
    final theme = Theme.of(context);
    final was = mapOrNull(row['was_under']);
    final now = mapOrNull(row['now_under']);
    final name = titleIn(strings, mapOrNull((now ?? was)?['rule'])) ?? '';

    RecordAct answered(String answer, String words) => RecordAct.asking(
      strings(words),
      () => FormSheet(
        title: named(name),
        action: strings(words),
        asks: (_) => [FormAsk.words('note', strings('legal.source.why'), required: true, lines: 3)],
        send: (answers) => desk.law
            .answerSettled(idOf(row['id']), {'answer': answer, 'note': '${answers['note']}'.trim()})
            .then((_) => true),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        PanelRow(
          onTap: switch (row['link']) {
            final String link => linkerOf(context, desk)(link),
            _ => null,
          },
          children: [
            Text(isolated(name), style: theme.textTheme.titleMedium),
            ProseText(
              together(strings, [
                named(nameOf(strings, row['entity'])),
                periodName(strings, row['period_key']),
              ]),
              style: theme.textTheme.bodySmall,
            ),
            if (saidOf(strings, row['how']) case final how?)
              ProseText(how, style: theme.textTheme.bodyMedium),
            if (was != null && now != null)
              ProseText(
                strings('legal.source.earlierWas', {
                  'was': named(was['version_label']),
                  'now': named(now['version_label']),
                }),
                style: theme.textTheme.bodySmall,
              ),
          ],
        ),
        if (desk.settlesTheEarlier)
          UnderRow(
            child: ActRow([
              answered('left_as_it_was', 'legal.source.leave'),
              answered('to_be_corrected', 'legal.source.correctIt'),
            ], done: (answer) => _done(context, answer)),
          ),
      ],
    );
  }
}

/// When a source was last read, in the words of the day.
String _lastRead(BuildContext context, Strings strings, Json source) =>
    switch (source['last_succeeded_at'] ?? source['last_checked_at']) {
      final String at
          when source['last_succeeded_at'] != null || healthOf(source) != 'never_read' =>
        isolated(formatsOf(context).date(at)),
      _ => strings('legal.source.never'),
    };

/// Something that was looked for: one line that says what lies in it, and nothing where nothing was found.
class _Part extends StatelessWidget {
  const _Part({
    required this.title,
    required this.note,
    required this.load,
    required this.called,
    required this.rows,
    this.isOpen = false,
  });

  final String title;
  final String note;
  final Future<Json> Function() load;

  /// What one of them is called, for the line while it is shut.
  final String? Function(Json row) called;
  final List<Widget> Function(BuildContext context, Json answer) rows;
  final bool isOpen;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: title,
    load: load,
    builder: (context, answer) {
      final found = rows(context, answer);
      if (found.isEmpty) return const SizedBox.shrink();
      final names = {for (final row in rowsOf(answer['data'])) ?called(row)};

      return PartOfPlace(
        name: title,
        stands: formatsOf(context).list([for (final name in names) isolated(name)]),
        isOpen: isOpen,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
              child: ProseText(note, style: context.type.bodySmall),
            ),
            ...found,
          ],
        ),
      );
    },
  );
}

/// Two answers to one question beside each other, with the line between them on which nothing is worked out.
class _Against extends StatelessWidget {
  const _Against(this.row, {required this.isWhyTold});

  final Json row;
  final bool isWhyTold;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.three),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                isolated(nameOf(strings, row['jurisdiction']) ?? ''),
                style: context.type.titleSmall,
              ),
              if (isWhyTold)
                ProseText(saidOf(strings, row['why']) ?? '', style: context.type.bodySmall),
            ],
          ),
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (at, version) in rowsOf(row['versions']).indexed) ...[
                  if (at > 0)
                    const Padding(
                      padding: EdgeInsets.symmetric(horizontal: Space.three),
                      child: LineBetween(),
                    ),
                  Expanded(child: _answer(context, strings, version)),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// Its rate where it has one, what it is called, its version and the days it covers.
  Widget _answer(BuildContext context, Strings strings, Json version) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      if (mapOf(version['outcome'])['rate'] case final rate?)
        Text(
          percentOf(rate),
          textDirection: TextDirection.ltr,
          style: FigureSize.high.style(context),
        ),
      Text(
        isolated(titleIn(strings, mapOf(version['rule'])) ?? ''),
        style: context.type.titleSmall,
      ),
      for (final line in [
        named(version['version_label']),
        daysCovered(strings, version['effective_from'], version['effective_to']),
      ])
        ProseText(line, style: context.type.bodySmall),
    ],
  );
}

/// The changed texts that wait for a person: the first in full with the way to read it, the others by name.
class _Waits extends StatelessWidget {
  const _Waits({
    required this.desk,
    required this.view,
    required this.places,
    required this.answer,
    required this.waiting,
    this.grip,
  });

  final Desk desk;
  final Map<String, String> view;
  final List<Json> places;
  final Json? answer;

  /// How many of them the sources say wait, which stands even where the texts did not come.
  final int waiting;
  final Cuts? grip;

  void _read(BuildContext context, Json change) =>
      _open(context, ChangeScreen(desk: desk, id: idOf(change['id'])));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer?['data']);
    final mayAct = desk.keepsSources || desk.decidesOnTexts;

    return Tile(
      rank: rows.isNotEmpty && mayAct ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: waiting == 0
                  ? Semantics(header: true, child: Headline(strings('legal.change.title')))
                  : Semantics(
                      header: true,
                      child: MergeSemantics(
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          spacing: Space.two,
                          children: [
                            Expanded(child: Headline(strings('legal.source.waiting'))),
                            Figure(counted(waiting), kind: MetricKind.count),
                          ],
                        ),
                      ),
                    ),
            ),
            if (answer == null)
              _Feed(desk: desk, view: view, places: places, which: 'open')
            else if (rows.isEmpty)
              ProseText(strings('legal.change.none.open'), style: context.type.titleMedium)
            else ...[
              ChangeInFull(rows.first, places: places, onRead: () => _read(context, rows.first)),
              if (rows.length > 1)
                ShortList([
                  for (final row in rows.skip(1))
                    EntryRow(
                      name: isolated(nameOf(strings, row['source']) ?? ''),
                      about: howItDiffers(strings, row['size']),
                      goesOn: true,
                      onTap: () => _read(context, row),
                    ),
                ], first: 3),
            ],
          ],
        ),
      ),
    );
  }
}

/// Changed texts of one kind: those that wait, those announced and not in force yet, or those settled.
class _Feed extends StatelessWidget {
  const _Feed({required this.desk, required this.view, required this.places, required this.which});

  final Desk desk;
  final Map<String, String> view;
  final List<Json> places;
  final String which;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 2,
    load: () => switch (which) {
      'toCome' => desk.law.toCome(view),
      'decided' => desk.law.changes(state: 'all', view: view),
      _ => desk.law.changes(state: 'open', view: view),
    },
    builder: (context, answer) {
      final rows = [
        for (final row in rowsOf(answer['data']))
          // One that waits is not settled, though it is among all of them.
          if (which != 'decided' || mapOf(row['state'])['code'] != 'open') row,
      ];
      if (rows.isEmpty) {
        return Padding(
          padding: EdgeInsets.fromLTRB(Tile.room.left, 0, Tile.room.right, Space.four),
          child: ProseText(
            Strings.of(context)('legal.change.none.$which'),
            style: context.type.bodyMedium,
          ),
        );
      }

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final row in rows)
            ChangeRow(
              row,
              places: places,
              onTap: () => _open(context, ChangeScreen(desk: desk, id: idOf(row['id']))),
            ),
        ],
      );
    },
  );
}

/// Every place the law is read from: whether it was read in time, when that was, and what in it
/// waits. The ones that need somebody stand first, so the rest are shown when they are asked for.
class _Sources extends StatefulWidget {
  const _Sources({
    required this.desk,
    required this.sources,
    required this.worded,
    required this.places,
    required this.add,
  });

  final Desk desk;
  final List<Json> sources;
  final Json worded;
  final List<Json> places;
  final RecordAct? add;

  @override
  State<_Sources> createState() => _SourcesState();
}

class _SourcesState extends State<_Sources> {
  static const _first = 8;

  Map<String, String> _filters = const {};
  bool _all = false;

  static String _placeCode(Json source) =>
      '${mapOf(source['jurisdiction'])['code'] ?? source['country_code']}';

  /// What a source is by each filter.
  static String _is(Json source, String name) => switch (name) {
    'state' => healthOf(source),
    'place' => _placeCode(source),
    _ => '${source['kind']}',
  };

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(:key, :value) in filters.entries)
        if (value.isNotEmpty) key: value,
    },
  );

  /// Only what some source is: a menu that finds nothing is a question nobody asked.
  Map<String, List<(String, String, String?)>> _choices(Strings strings) {
    List<(String, String, String?)> used(String name, Object? rows) => [
      for (final choice in choicesOf(strings, rows))
        if (widget.sources.any((source) => _is(source, name) == choice.$1)) choice,
    ];

    return {
      'state': used('state', widget.worded['health']),
      'place': [
        for (final MapEntry(:key, :value) in {
          for (final source in widget.sources)
            _placeCode(source): placeOfSource(strings, source, widget.places),
        }.entries)
          (key, isolated(value), null),
      ]..sort((a, b) => a.$2.compareTo(b.$2)),
      'kind': used('kind', widget.worded['kinds']),
    };
  }

  Future<void> _more(Strings strings) async {
    final choices = _choices(strings);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => [
          FormAsk.choice('state', strings('legal.source.state'), choices['state']!),
          FormAsk.choice('place', strings('legal.source.place'), choices['place']!),
          FormAsk.choice('kind', strings('legal.source.kind'), choices['kind']!),
        ],
      ),
    );
    if (answers != null && mounted) {
      _narrow({for (final MapEntry(:key, :value) in answers.entries) key: '${value ?? ''}'});
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final choices = _choices(strings);
    final found = byUrgency(strings, [
      for (final source in widget.sources)
        if (_filters.entries.every((one) => _is(source, one.key) == one.value)) source,
    ]);
    // Two more would not be worth a button.
    final cut = !_all && found.length > _first + 2;

    return Tile(
      title: strings('legal.source.list'),
      about: strings('legal.source.noDayMeans'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          NarrowedBy(
            said: {
              for (final MapEntry(:key, :value) in _filters.entries)
                key: choices[key]!.firstWhere((one) => one.$1 == value).$2,
            },
            onMore: () => _more(strings),
            onDrop: (name) => _narrow({..._filters, name: ''}),
          ),
          const SizedBox(height: Space.two),
          if (found.isEmpty)
            ProseText(strings('legal.source.noneMatch'), style: context.type.bodyMedium),
          for (final source in cut ? found.take(_first) : found) _row(context, strings, source),
          if (cut)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: LinkText(
                strings('legal.source.showAll', {'n': formatsOf(context).count(found.length)}),
                onTap: () => setState(() => _all = true),
              ),
            ),
          if (widget.add != null) ActRow([widget.add], done: (answer) => _done(context, answer)),
        ],
      ),
    );
  }

  /// Its day, and its state only where that is not the usual one: read in time, or watched by nobody.
  Widget _row(BuildContext context, Strings strings, Json source) {
    final worded = mapOf(source['worded']);
    final waiting = waitingIn([source]);
    final health = healthOf(source);

    return EntryRow(
      name: isolated(nameOf(strings, source) ?? ''),
      about: together(strings, [
        saidOf(strings, worded['kind']),
        placeOfSource(strings, source, widget.places),
      ]),
      figure: health == 'not_watched' && source['last_checked_at'] == null
          ? null
          : Text(_lastRead(context, strings, source), style: context.type.bodySmall),
      beneath: waiting == 0 && const {'current', 'not_watched', 'never_read'}.contains(health)
          ? null
          : Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                if (waiting > 0)
                  NewsMark(
                    strings.plural('legal.source.changesWaiting', waiting),
                    news: News.watch,
                  ),
                if (!const {'current', 'not_watched', 'never_read'}.contains(health))
                  NewsMark(saidOf(strings, worded['health']) ?? '', news: News.critical),
              ],
            ),
      onTap: () => _open(context, SourceScreen(desk: widget.desk, id: idOf(source['id']))),
    );
  }
}

/// For each country and place: what is on record, how much of it a person compared with the official
/// text, and who signed for it.
///
/// Adding a source certifies nothing. A place with nothing on record is unknown, and says so.
class _Places extends StatelessWidget {
  const _Places({required this.desk, required this.places});

  final Desk desk;
  final List<Json> places;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    final bare = [
      for (final row in places)
        if (_isBare(row)) row,
    ];

    final stands = {
      for (final row in places)
        if (!_isBare(row)) saidOf(strings, mapOf(row['worded'])['state']),
    };
    // As all of them stand, once and at the name of the list.
    final shared = stands.length == 1 ? stands.single : null;

    return RowPanel(
      title: strings('legal.source.places'),
      beside: shared == null ? null : NewsMark(shared),
      about: strings('legal.source.placesIntro'),
      children: [
        for (final row in places)
          if (!_isBare(row)) _place(context, strings, row, isTold: shared == null),
        if (bare.isNotEmpty)
          EntryRow(
            name: saidOf(strings, mapOf(bare.first['worded'])['state']) ?? '',
            about: formatsOf(
              context,
            ).list([for (final row in bare) isolated(nameOf(strings, row['jurisdiction']) ?? '')]),
          ),
      ],
    );
  }

  static int _count(Object? value) => (value as num?)?.toInt() ?? 0;

  /// Nothing is on record about it, and nobody signed or was asked to: its name says all of it.
  static bool _isBare(Json row) =>
      _count(mapOf(row['sources'])['total']) == 0 &&
      row['certification'] == null &&
      row['request'] == null &&
      _count(mapOf(row['texts']).values.fold<int>(0, (sum, n) => sum + _count(n))) == 0;

  Widget _place(BuildContext context, Strings strings, Json row, {required bool isTold}) {
    final small = context.type.bodySmall;
    final formats = formatsOf(context);
    final name = nameOf(strings, row['jurisdiction']) ?? '';
    final state = mapOf(row['state'])['code'];
    final sources = mapOf(row['sources']);
    final texts = mapOf(row['texts']);
    final total = _count(sources['total']);
    final kept = texts.values.fold<int>(0, (sum, n) => sum + _count(n));
    final signed = mapOrNull(row['certification']);
    final request = mapOrNull(row['request']);
    String day(Object? value) => isolated(formats.date(value as String?));

    // A signature is for texts that were accepted. Where there is none, there is nothing to sign for.
    final maySign =
        desk.decidesOnTexts &&
        const {'uncertified', 'lapsed'}.contains(state) &&
        kept > _count(texts['unknown']);
    final within = [
      if (_count(row['rules_on_uncompared_texts']) case final rest when rest > 0)
        ProseText(strings.plural('legal.source.rulesUncompared', rest), style: small),
      if (signed != null)
        ProseText(
          strings('legal.source.signedBy', {
            'name': named(signed['by']),
            'qualification': named(signed['qualification']),
            'date': day(signed['at']),
          }),
          style: small,
        ),
      if (request != null)
        ProseText(
          strings('legal.source.signAskedBy', {
            'name': named(request['asked_by']),
            'date': day(request['asked_at']),
          }),
          style: small,
        ),
      if (maySign)
        ActRow([
          _sign(strings, row, name),
          if (request == null) _ask(strings, row, name),
        ], done: (answer) => _done(context, answer)),
    ];
    final about = together(strings, [
      if (total > 0)
        formats.list([
          strings.plural('legal.source.sourcesOf', total),
          if (_count(sources['stale']) case final late when late > 0)
            strings.plural('legal.source.lateOf', late),
        ]),
      if (total > 0 && kept == 0) strings('legal.source.noTexts'),
    ]);
    // How much of what is on record a person compared: the figure a signature rests on.
    final compared = kept == 0
        ? null
        : Text(
            strings('legal.source.comparedOf', {
              'n': formats.count(_count(texts['human_verified'])),
              'total': formats.count(kept),
            }),
            style: EntryRow.figureStyle(context),
          );
    final mark = !isTold
        ? null
        : NewsMark(
            saidOf(strings, mapOf(row['worded'])['state']) ?? '',
            news: switch (state) {
              'certified' => News.good,
              'lapsed' => News.watch,
              _ => News.calm,
            },
          );

    return within.isEmpty
        ? EntryRow(
            name: isolated(name),
            about: about.ifAny,
            state: mark,
            figure: compared,
            under: compared == null ? null : strings('legal.source.compared'),
          )
        : FoldRow(
            name: isolated(name),
            about: about.ifAny,
            state: mark,
            figure: compared,
            under: compared == null ? null : strings('legal.source.compared'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: within,
            ),
          );
  }

  RecordAct _sign(Strings strings, Json row, String name) => RecordAct.asking(
    strings('legal.source.sign'),
    () => FormSheet(
      title: strings('legal.source.signFor', {'place': named(name)}),
      body: strings('legal.source.signBody'),
      action: strings('legal.source.sign'),
      asks: (_) => [
        FormAsk.words(
          'qualification',
          strings('legal.source.qualification'),
          hint: strings('legal.source.qualificationHint'),
          required: true,
        ),
        FormAsk.words('note', strings('legal.source.note'), lines: 3),
      ],
      send: (answers) => desk.law
          .sign(
            idOf(mapOf(row['jurisdiction'])['id']),
            filledIn(const ['qualification', 'note'], answers),
          )
          .then((_) => strings('legal.source.signed')),
    ),
  );

  RecordAct _ask(Strings strings, Json row, String name) => RecordAct.asking(
    strings('legal.source.askToSign'),
    () => FormSheet(
      title: strings('legal.source.askToSignFor', {'place': named(name)}),
      action: strings('legal.source.askToSign'),
      asks: (_) => [FormAsk.words('note', strings('legal.source.note'), lines: 3)],
      send: (answers) => desk.law
          .askToSign(idOf(mapOf(row['jurisdiction'])['id']), filledIn(const ['note'], answers))
          .then((_) => strings('legal.source.askedToSign')),
    ),
    quiet: true,
  );
}
