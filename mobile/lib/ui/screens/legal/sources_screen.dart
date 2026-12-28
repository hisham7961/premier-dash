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
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'change_screen.dart';
import 'compliance_pieces.dart' show LinkLine;
import 'duty_pieces.dart';
import 'found_pages_screen.dart';
import 'law_pieces.dart';
import 'law_search_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart';
import 'paper_pieces.dart';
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
        // What was only found stands on pages of its own, and is not for somebody from outside.
        if (!desk.fromOutside)
          Card(
            clipBehavior: Clip.antiAlias,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (words, page) in [
                    ('found', FoundPagesScreen(auth: auth, filters: filters)),
                    ('looking', LawSearchScreen(auth: auth, filters: filters)),
                  ])
                    LinkLine(
                      Strings.of(context)('legal.lawSearch.parts.$words'),
                      () => _open(context, page),
                    ),
                ],
              ),
            ),
          ),
        AsyncSection<(Json, Json)>(
          rows: 6,
          panel: true,
          load: () => bothOf(desk.law.sources(subject.view), desk.law.places(subject.view)),
          builder: (context, answers) => _Registry(
            desk: desk,
            view: subject.view,
            sources: rowsOf(answers.$1['data']),
            worded: mapOf(mapOf(answers.$1['meta'])['worded']),
            places: rowsOf(answers.$2['data']),
          ),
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
  });

  final Desk desk;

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
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              title: strings(view.isEmpty ? 'legal.source.none' : 'legal.source.noneMatch'),
              body: strings(switch ((view.isEmpty, known.isEmpty)) {
                (false, _) => 'legal.view.nothing',
                (_, true) => 'legal.source.noPlaceBody',
                _ => 'legal.source.noneBody',
              }),
            ),
          ),
          if (add != null) ActRow([add], fill: true, done: (answer) => _done(context, answer)),
        ] else ...[
          _lead(context, strings),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _Feed(desk: desk, view: view, places: known),
              // What has to be brought or settled is for whoever works here.
              if (!desk.fromOutside) ...[_asked(strings), _uncompared(strings)],
              _disagreeing(strings),
              if (!desk.fromOutside) _settledEarlier(strings),
            ],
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

  Widget _lead(BuildContext context, Strings strings) {
    int count(String code) => sources.where((row) => healthOf(row) == code).length;

    return LeadFigure(
      label: strings('legal.source.waiting'),
      metric: counted(waitingIn(sources)),
      kind: MetricKind.count,
      scope: [
        for (final line in [
          if (count('current') case final n when n > 0) strings.plural('legal.source.onTime', n),
          if (count('overdue') case final n when n > 0) strings.plural('legal.source.overdue', n),
          if (count('out_of_reach') case final n when n > 0)
            strings.plural('legal.source.outOfReach', n),
          if (count('not_watched') case final n when n > 0)
            strings.plural('legal.source.notWatched', n),
        ])
          ProseText(line, style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }

  /// Sources this platform could not read. Somebody has to open each one and bring its text.
  Widget _asked(Strings strings) => OptionalPart(
    title: strings('legal.source.asked'),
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
  Widget _uncompared(Strings strings) => OptionalPart(
    title: strings('legal.source.uncompared'),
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
  Widget _disagreeing(Strings strings) => OptionalPart(
    title: strings('legal.source.disagree'),
    note: strings('legal.source.disagreeIntro'),
    load: () => desk.law.disagreeing(view),
    rows: (context, answer) {
      final text = Theme.of(context).textTheme;

      return [
        for (final row in rowsOf(answer['data']))
          PanelRow(
            children: [
              Text(isolated(nameOf(strings, row['jurisdiction']) ?? ''), style: text.titleMedium),
              ProseText(saidOf(strings, row['why']) ?? '', style: text.bodyMedium),
              for (final version in rowsOf(row['versions'])) ...[
                const SizedBox(height: 4),
                Text(
                  isolated(titleIn(strings, mapOf(version['rule'])) ?? ''),
                  style: text.bodyLarge,
                ),
                // Its version, the days it covers, and its rate where it has one.
                ProseText(
                  together(strings, [
                    if (mapOf(version['outcome'])['rate'] case final rate?) percentOf(rate),
                    named(version['version_label']),
                  ]),
                  style: text.bodySmall,
                ),
                ProseText(
                  daysCovered(strings, version['effective_from'], version['effective_to']),
                  style: text.bodySmall,
                ),
              ],
            ],
          ),
      ];
    },
  );

  /// What was handed in or examined under a version of a rule that another version now governs.
  ///
  /// It stays as it was. A person says whether it stands or has to be corrected, and corrects it
  /// themselves: neither answer moves a figure.
  Widget _settledEarlier(Strings strings) => OptionalPart(
    title: strings('legal.source.earlier'),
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

/// Changed texts: those waiting for a person, those announced and not in force yet, and those
/// settled.
class _Feed extends StatefulWidget {
  const _Feed({required this.desk, required this.view, required this.places});

  final Desk desk;
  final Map<String, String> view;
  final List<Json> places;

  @override
  State<_Feed> createState() => _FeedState();
}

class _FeedState extends State<_Feed> {
  String _which = 'open';

  Future<Json> _ask() {
    final (law, view) = (widget.desk.law, widget.view);

    return switch (_which) {
      'toCome' => law.toCome(view),
      'decided' => law.changes(state: 'all', view: view),
      _ => law.changes(state: 'open', view: view),
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Panel(
      title: strings('legal.change.title'),
      rows: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: Pick(
            label: strings('legal.change.title'),
            value: _which,
            choices: [
              ('open', strings('legal.change.feed.open')),
              ('toCome', strings('legal.change.feed.toCome')),
              ('decided', strings('legal.change.feed.decided')),
            ],
            onChanged: (which) => setState(() => _which = which),
          ),
        ),
        AsyncSection<Json>(
          key: ValueKey(_which),
          rows: 2,
          load: _ask,
          builder: (context, answer) {
            final rows = [
              for (final row in rowsOf(answer['data']))
                // One that waits is not settled, though it is among all of them.
                if (_which != 'decided' || mapOf(row['state'])['code'] != 'open') row,
            ];

            return rows.isEmpty
                ? PanelRow(
                    children: [
                      ProseText(
                        strings('legal.change.none.$_which'),
                        style: Theme.of(context).textTheme.bodyMedium,
                      ),
                    ],
                  )
                : Ruled([
                    for (final row in rows)
                      ChangeRow(
                        row,
                        places: widget.places,
                        onTap: () =>
                            _open(context, ChangeScreen(desk: widget.desk, id: idOf(row['id']))),
                      ),
                  ]);
          },
        ),
      ],
    );
  }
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

    return Panel(
      title: strings('legal.source.list'),
      rows: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: NarrowedBy(
            said: {
              for (final MapEntry(:key, :value) in _filters.entries)
                key: choices[key]!.firstWhere((one) => one.$1 == value).$2,
            },
            onMore: () => _more(strings),
            onDrop: (name) => _narrow({..._filters, name: ''}),
          ),
        ),
        if (found.isEmpty)
          PanelRow(
            children: [
              ProseText(
                strings('legal.source.noneMatch'),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ],
          ),
        for (final source in cut ? found.take(_first) : found) _row(context, strings, source),
        if (cut)
          UnderRow(
            child: LinkText(
              strings('legal.source.showAll', {'n': formatsOf(context).count(found.length)}),
              onTap: () => setState(() => _all = true),
            ),
          ),
      ],
      foot: widget.add == null
          ? null
          : ActRow([widget.add], done: (answer) => _done(context, answer)),
    );
  }

  Widget _row(BuildContext context, Strings strings, Json source) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final worded = mapOf(source['worded']);
    final waiting = waitingIn([source]);

    return PanelRow(
      onTap: () => _open(context, SourceScreen(desk: widget.desk, id: idOf(source['id']))),
      children: [
        Text(isolated(nameOf(strings, source) ?? ''), style: theme.textTheme.titleMedium),
        ProseText(
          together(strings, [
            saidOf(strings, worded['kind']),
            placeOfSource(strings, source, widget.places),
          ]),
          style: theme.textTheme.bodySmall,
        ),
        Wrap(
          spacing: 8,
          runSpacing: 4,
          children: [
            StatusChip(
              saidOf(strings, worded['health']) ?? '',
              tone: healthTone(context, healthOf(source)),
            ),
            if (waiting > 0)
              StatusChip(
                strings.plural('legal.source.changesWaiting', waiting),
                tone: colors.warning,
              ),
          ],
        ),
        if (source['last_checked_at'] case final String at)
          ProseText(
            strings('legal.source.lastReadOn', {'date': isolated(formatsOf(context).date(at))}),
            style: theme.textTheme.bodySmall,
          ),
      ],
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

    return Panel(
      title: strings('legal.source.places'),
      note: strings('legal.source.placesIntro'),
      rows: [for (final row in places) _place(context, strings, row)],
    );
  }

  Widget _place(BuildContext context, Strings strings, Json row) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final colors = PremierColors.of(context);
    final formats = formatsOf(context);
    final name = nameOf(strings, row['jurisdiction']) ?? '';
    final state = mapOf(row['state'])['code'];
    final sources = mapOf(row['sources']);
    final texts = mapOf(row['texts']);
    int count(Object? value) => (value as num?)?.toInt() ?? 0;
    final kept = texts.values.fold(0, (sum, n) => sum + count(n));
    final signed = mapOrNull(row['certification']);
    final request = mapOrNull(row['request']);
    String day(Object? value) => isolated(formats.date(value as String?));

    return PanelRow(
      children: [
        FigureRow(
          start: Text(isolated(name), style: theme.textTheme.titleMedium),
          end: StatusChip(
            saidOf(strings, mapOf(row['worded'])['state']) ?? '',
            tone: switch (state) {
              'certified' => colors.positive,
              'lapsed' => colors.warning,
              _ => null,
            },
          ),
        ),
        // A place with no source has nothing on record, which its state already says.
        if (count(sources['total']) case final total when total > 0) ...[
          ProseText(
            formats.list([
              strings.plural('legal.source.sourcesOf', total),
              if (count(sources['stale']) case final late when late > 0)
                strings.plural('legal.source.lateOf', late),
            ]),
            style: small,
          ),
          Counted(
            strings('legal.source.compared'),
            kept == 0
                ? strings('legal.source.noTexts')
                : strings('legal.source.comparedOf', {
                    'n': formats.count(count(texts['human_verified'])),
                    'total': formats.count(kept),
                  }),
          ),
          if (count(row['rules_on_uncompared_texts']) case final rest when rest > 0)
            ProseText(strings.plural('legal.source.rulesUncompared', rest), style: small),
        ],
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
        // A signature is for texts that were accepted. Where there is none, there is nothing to
        // sign for.
        if (desk.decidesOnTexts &&
            const {'uncertified', 'lapsed'}.contains(state) &&
            kept > count(texts['unknown']))
          ActRow([
            _sign(strings, row, name),
            if (request == null) _ask(strings, row, name),
          ], done: (answer) => _done(context, answer)),
      ],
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
