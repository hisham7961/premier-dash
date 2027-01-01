/// What is looked at for one entity without anybody asking: how often, and what the last look found.
///
/// It is read here and never set. How often each subject is looked at is one decision for
/// everybody, taken with the other settings of the center.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/looks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/looks.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'law_pieces.dart' show IfAny;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'look_pieces.dart';
import 'market_pieces.dart' show openAndReturn;
import 'paper_pieces.dart';

class MonitoringScreen extends StatelessWidget {
  const MonitoringScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.monitoring,
    title: Strings.of(context)('legal.monitoring.title'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        key: ValueKey(subject.entityId),
        rows: 6,
        panel: true,
        load: () => LooksRepository(auth.api).subjects(subject.entityId),
        builder: (context, answer) => _Watched(
          desk: Desk(auth: auth, filters: filters, entity: subject.entity),
          rows: rowsOf(answer['data']),
          meta: mapOf(answer['meta']),
        ),
      ),
    ],
  );
}

/// Every subject that is watched for one entity, those with something to read first.
class _Watched extends StatelessWidget {
  const _Watched({required this.desk, required this.rows, required this.meta});

  final Desk desk;
  final List<Json> rows;
  final Json meta;

  void _open(BuildContext context, String subject, [Json? row]) =>
      openPage<void>(context, SubjectScreen(desk: desk, subject: subject, row: row));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    if (meta['is_watched'] != true) {
      return Blank(
        room: Room.page,
        title: strings('legal.monitoring.notWatched'),
        body: strings('legal.monitoring.notWatchedBody'),
      );
    }

    final found = _those((look) => foundBy(look) > 0 || _isWithheld(look));
    final blind = _those((look) => isUnfinished(look) || gapsOf(look).isNotEmpty)
        .where((row) => !found.contains(row))
        .toList();
    final clean = _those((_) => true)
        .where((row) => !found.contains(row) && !blind.contains(row))
        .toList();
    final never = [
      for (final row in rows)
        if (row['last'] == null) row,
    ];
    final parts = [
      if (found.isNotEmpty)
        ([Cuts? grip]) => _list(context, strings('legal.monitoring.whatItFound'), found, grip),
      if (blind.isNotEmpty) ([Cuts? grip]) => _unseen(context, blind, grip),
    ];

    final rest = [
      for (final part in parts.skip(1)) part(),
      if (clean.isNotEmpty) _list(context, strings('legal.monitoring.nothing'), clean, null),
      if (never.isNotEmpty) _never(context, never),
      RowPanel(
        title: strings('legal.monitoring.alsoOnRecord'),
        children: [
          for (final pass in passes)
            EntryRow(
              name: _passName(strings, pass),
              goesOn: true,
              onTap: () => _open(context, pass),
            ),
        ],
      ),
      RowPanel(
        children: [
          if (meta['may_change'] == true)
            EntryRow(
              name: strings('legal.monitoring.howOften'),
              goesOn: true,
              onTap: () =>
                  openAndReturn(context, LegalModule.settings.screen(desk.auth, desk.filters)),
            ),
          FoldRow(
            name: strings('legal.monitoring.howItWorks'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                for (final how in const ['howRead', 'howNew', 'howTold'])
                  ProseText(strings('legal.monitoring.$how'), style: context.type.bodyMedium),
              ],
            ),
          ),
        ],
      ),
    ];

    // On a tablet the list is far longer than the count, so what follows stands under whichever ends higher.
    return parts.isNotEmpty && Gripping.isFor(context)
        ? Gripping(above: (grip) => _lead(context, grip), below: parts.first, beneath: rest)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_lead(context, null), if (parts.isNotEmpty) parts.first(), ...rest],
          );
  }

  List<Json> _those(bool Function(Json look) test) => [
    for (final row in rows)
      if (mapOrNull(row['last']) case final look? when test(look)) row,
  ];

  static bool _isWithheld(Json look) => ((look['findings_withheld'] as num?) ?? 0) > 0;

  /// In how many subjects something was found, over every subject as a dot on the line of its rhythm.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final sums = summedUp(rows);
    final rhythms = _byRhythm(rows);
    // Where every rhythm comes round on one day, that day is said once and not on each line.
    final next = {for (final each in rhythms.values) _next(each)};
    final sharedNext = rhythms.length > 1 && next.length == 1 ? next.single : null;
    final nextOn = sharedNext == null
        ? null
        : strings('legal.monitoring.nextOn', {
            'date': isolated(formatsOf(context).dayInList(sharedNext)),
          });
    HueStep Function(Spectrum) hueOf(Json row) => switch (mapOrNull(row['last'])) {
      null => (hues) => hues.mute,
      final look when isUnfinished(look) => (hues) => hues.coral,
      final look when foundBy(look) > 0 => (hues) => hues.amber,
      _ => (hues) => hues.teal,
    };

    return Tile(
      title: strings('legal.monitoring.found'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            // Before the first look nobody knows whether there is anything to find.
            if (sums.never == rows.length) ...[
              LeadWord(strings('legal.applies.columns.unknown')),
              ProseText(
                together(strings, [
                  strings('legal.monitoring.ofAll', {'n': formatsOf(context).count(rows.length)}),
                  ?nextOn,
                ]),
                style: context.type.bodySmall,
              ),
            ] else
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: Space.three,
                children: [
                  Figure(counted(sums.found), kind: MetricKind.count, size: FigureSize.lead),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.only(bottom: Space.two),
                      child: ProseText(
                        together(strings, [
                          strings('legal.monitoring.ofAll', {
                            'n': formatsOf(context).count(rows.length),
                          }),
                          if (_sharedDay(context) case final day?)
                            strings('legal.monitoring.lastOn', {'date': isolated(day)}),
                          ?nextOn,
                        ]),
                        style: context.type.bodySmall,
                      ),
                    ),
                  ),
                ],
              ),
            Column(
              spacing: Space.three,
              children: [
                for (final each in rhythms.values)
                  _Rhythm(
                    saidOf(strings, each.first['cadence']) ?? '',
                    next: sharedNext == null ? _next(each) : null,
                    subjects: [
                      for (final row in each)
                        (saidOf(strings, row['subject']) ?? '', hueOf(row), row['last'] == null),
                    ],
                  ),
              ],
            ),
            AboveGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  for (final words in [
                    if (sums.unfinished > 0)
                      strings.plural('legal.monitoring.unfinished', sums.unfinished),
                    if (sums.blind > 0) strings.plural('legal.monitoring.blind', sums.blind),
                    if (sums.never > 0) strings.plural('legal.monitoring.never', sums.never),
                    strings(
                      meta['paid_research'] == true
                          ? 'legal.monitoring.researchOn'
                          : 'legal.monitoring.researchOff',
                    ),
                  ])
                    ProseText(words, style: context.type.bodySmall),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// The day every one of them was last looked at, where that was one day.
  String? _sharedDay(BuildContext context) {
    final days = {
      for (final row in _those((_) => true))
        formatsOf(context).dayInList(mapOf(row['last'])['started_at'] as String?),
    };

    return days.length == 1 && rows.length > 1 ? days.single : null;
  }

  /// The day the next of them comes round.
  static String? _next(List<Json> each) {
    final days = [for (final row in each) ?row['next_on'] as String?]..sort();

    return days.firstOrNull;
  }

  Widget _list(BuildContext context, String title, List<Json> rows, Cuts? grip) {
    final findings = [for (final row in rows) ...rowsOf(mapOf(row['last'])['findings'])];
    final isNewSaid = findings.length > 1 && findings.every(isWhollyNew);
    // How often stands once over those it holds for, unless every other row would have a heading.
    final rhythms = _byRhythm(rows).values;
    final isGrouped = rows.length > rhythms.length + 1;

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Semantics(header: true, child: Headline(title))),
            if (isNewSaid)
              Padding(
                padding: const EdgeInsets.only(top: Space.one, bottom: Space.two),
                child: ProseText(
                  Strings.of(context)('legal.monitoring.allOfItNew'),
                  style: context.type.bodySmall,
                ),
              ),
            if (isGrouped)
              for (final (at, each) in rhythms.indexed) ...[
                Padding(
                  padding: EdgeInsets.only(top: at == 0 ? Space.two : Space.five),
                  child: Semantics(
                    header: true,
                    child: Text(
                      saidOf(Strings.of(context), each.first['cadence']) ?? '',
                      style: context.type.labelLarge?.copyWith(color: context.shades.text3),
                    ),
                  ),
                ),
                for (final row in each)
                  _subject(context, row, isUnderRhythm: true, isNewSaid: isNewSaid),
              ]
            else
              for (final row in rows) _subject(context, row, isNewSaid: isNewSaid),
          ],
        ),
      ),
    );
  }

  /// The subjects on each rhythm, in the order they came.
  static Map<String, List<Json>> _byRhythm(List<Json> rows) {
    final rhythms = <String, List<Json>>{};
    for (final row in rows) {
      (rhythms['${mapOf(row['cadence'])['code']}'] ??= []).add(row);
    }

    return rhythms;
  }

  /// Those nobody has looked at yet differ in their rhythm alone: a line for each rhythm names its subjects and opens on them.
  Widget _never(BuildContext context, List<Json> rows) {
    final title = Strings.of(context)('legal.monitoring.notYet');
    final rhythms = _byRhythm(rows).values;
    if (rows.length <= rhythms.length + 1) return _list(context, title, rows, null);

    return Tile(
      title: title,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final each in rhythms)
                if (each.length == 1)
                  _subject(context, each.single)
                else
                  FoldRow(
                    name: saidOf(strings, each.first['cadence']) ?? '',
                    about: formatsOf(context)
                        .list([for (final row in each) saidOf(strings, row['subject']) ?? '']),
                    within: (context) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        for (final row in each) _subject(context, row, isUnderRhythm: true),
                      ],
                    ),
                  ),
            ],
          );
        },
      ),
    );
  }

  /// Looks that did not finish or could not see everything: nothing they do not say is known.
  Widget _unseen(BuildContext context, List<Json> rows, Cuts? grip) => Tile(
    block: (hues) => hues.amber,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(
            grip,
            child: Semantics(
              header: true,
              child: Headline(Strings.of(context)('legal.monitoring.whatItMissed')),
            ),
          ),
          for (final row in rows) _subject(context, row),
        ],
      ),
    ),
  );

  Widget _subject(
    BuildContext context,
    Json row, {
    bool isUnderRhythm = false,
    bool isNewSaid = false,
  }) {
    final strings = Strings.of(context);
    final look = mapOrNull(row['last']);
    final day = look?['started_at'] as String?;

    return EntryRow(
      name: saidOf(strings, row['subject']) ?? '',
      about: isUnderRhythm && (day == null || _sharedDay(context) != null)
          ? null
          : together(strings, [
              if (!isUnderRhythm) saidOf(strings, row['cadence']),
              // When it comes round next stands with its rhythm, and a day they all share over them.
              if (day != null && _sharedDay(context) == null)
                strings('legal.monitoring.lastOn', {
                  'date': isolated(formatsOf(context).date(day)),
                }),
            ]),
      beneath: look == null || _isClean(look) ? null : LookResult(look, isNewSaid: isNewSaid),
      goesOn: true,
      onTap: () => _open(context, '${mapOf(row['subject'])['code']}', row),
    );
  }

  /// It finished, saw everything and found nothing, which stands over the list it is in.
  static bool _isClean(Json look) =>
      lookState(look) == 'finished' &&
      foundBy(look) == 0 &&
      gapsOf(look).isEmpty &&
      !_isWithheld(look);
}

/// One rhythm: how often, a dot for each subject on it, and the day it comes round next.
class _Rhythm extends StatelessWidget {
  const _Rhythm(this.name, {required this.subjects, this.next});

  final String name;

  /// Each by its name, its hue, and whether nobody has looked at it yet.
  final List<(String, HueStep Function(Spectrum), bool)> subjects;
  final String? next;

  @override
  Widget build(BuildContext context) {
    final dots = CountDots(
      [for (final (name, hue, _) in subjects) (name, 1, hue)],
      unsure: {
        for (final (at, (_, _, isOpen)) in subjects.indexed)
          if (isOpen) at,
      },
      says: formatsOf(context).list([for (final (name, _, _) in subjects) name]),
    );
    final often = Text(name, style: context.type.bodySmall);
    final day = switch (next) {
      final day? => Text(
        isolated(formatsOf(context).dayInList(day)),
        textAlign: TextAlign.end,
        style: context.type.labelMedium,
      ),
      null => null,
    };

    return MergeSemantics(
      // In large letters three beside each other would break the day over two lines: its dots go under it.
      child: MediaQuery.textScalerOf(context).scale(10) > 12
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Row(
                  spacing: Space.three,
                  children: [
                    Expanded(child: often),
                    ?day,
                  ],
                ),
                dots,
              ],
            )
          : Row(
              spacing: Space.three,
              children: [
                Expanded(flex: 3, child: often),
                Expanded(flex: 5, child: dots),
                if (day != null) Expanded(flex: 4, child: day),
              ],
            ),
    );
  }
}

String _passName(Strings strings, String pass) => switch (pass) {
  're_evaluation' => strings('legal.monitoring.passes.re_evaluation'),
  'look_back' => strings('legal.monitoring.passes.look_back'),
  _ => strings('legal.monitoring.passes.standing_task'),
};

/// The entity a look was for. A page opened from a notice has nothing else that names it.
String? _whose(Strings strings, Json look) => switch (mapOrNull(look['entity'])) {
  final entity? => nameOf(strings, entity),
  null => null,
};

/// One subject for one entity: the last look in full, and every look before it to open.
class SubjectScreen extends StatelessWidget {
  const SubjectScreen({super.key, required this.desk, required this.subject, this.row});

  final Desk desk;

  /// The server's code for it, or for one of the [passes].
  final String subject;

  /// Its line in the list it was opened from. A link brings none, and it is asked for.
  final Json? row;

  Future<Json> _line() async {
    if (row case final known?) return known;
    if (passes.contains(subject)) return const {};

    final all = rowsOf((await LooksRepository(desk.auth.api).subjects(desk.entityId))['data']);

    return all.firstWhere(
      (one) => mapOf(one['subject'])['code'] == subject,
      orElse: () => const {},
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.modules.monitoring'),
      load: () => LooksRepository(desk.auth.api).looks(desk.entityId, subject),
      words: _line,
      open: (_) => SubjectScreen(desk: desk, subject: subject),
      notFound: (
        title: strings('legal.monitoring.none'),
        body: strings('legal.monitoring.noneBody'),
      ),
      regions: (context, answer, line) {
        final looks = rowsOf(answer['data']);
        final total = (mapOf(answer['meta'])['total'] as num?)?.toInt() ?? looks.length;
        final name = passes.contains(subject)
            ? _passName(strings, subject)
            : saidOf(strings, line['subject']);

        final about = together(strings, [
          if (looks.firstOrNull case final last?) _whose(strings, last),
          // What comes round without being watched has no rhythm of its own to speak of.
          if (line.isNotEmpty) turnOf(context, line),
        ]).ifAny;

        return [
          if (looks.isEmpty) ...[
            Blank(
              room: Room.page,
              title: strings('legal.monitoring.none'),
              body: together(strings, [strings('legal.monitoring.noneBody')]),
            ),
            if (name != null)
              RowPanel(
                children: [EntryRow(name: isolated(name), about: about)],
              ),
          ] else ...[
            LookInFull(
              looks.first,
              desk: desk,
              name: name ?? strings('legal.modules.monitoring'),
              about: about,
              before: looks.sublist(1),
            ),
            if (looks.length > 1)
              _Earlier(desk: desk, name: name ?? '', looks: looks.sublist(1), total: total),
          ],
        ];
      },
    );
  }
}

/// Every look before the last, the latest first.
class _Earlier extends StatefulWidget {
  const _Earlier({
    required this.desk,
    required this.name,
    required this.looks,
    required this.total,
  });

  final Desk desk;

  /// What was looked at.
  final String name;
  final List<Json> looks;

  /// How many looks there were in all. The server hands on fifty.
  final int total;

  @override
  State<_Earlier> createState() => _EarlierState();
}

class _EarlierState extends State<_Earlier> {
  static const _first = 7;
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final cut = !_all && widget.looks.length > _first + 1;
    final shown = widget.looks.length + 1;

    return RowPanel(
      title: strings('legal.monitoring.earlier'),
      about: !cut && widget.total > shown
          ? strings('legal.monitoring.latestOnly', {
              'shown': formats.count(shown),
              'total': formats.count(widget.total),
            })
          : null,
      foot: cut
          ? LinkText(
              strings('legal.monitoring.showAll', {'n': formats.count(shown)}),
              onTap: () => setState(() => _all = true),
            )
          : null,
      children: [
        for (final look in cut ? widget.looks.take(_first) : widget.looks)
          EntryRow(
            name: isolated(formats.dayInList(look['started_at'] as String?)),
            figureText: foundBy(look) == 0 ? null : formats.count(foundBy(look)),
            beneath: LookResult(look),
            goesOn: true,
            onTap: () => openPage<void>(
              context,
              _LookScreen(desk: widget.desk, name: widget.name, look: look),
            ),
          ),
      ],
    );
  }
}

/// A look before the last, which came with the list it was opened from.
class _LookScreen extends StatelessWidget {
  const _LookScreen({required this.desk, required this.name, required this.look});

  final Desk desk;
  final String name;
  final Json look;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('legal.modules.monitoring'))),
    body: SectionedPage(
      child: LookInFull(
        look,
        desk: desk,
        name: name,
        about: together(Strings.of(context), [
          _whose(Strings.of(context), look),
          isolated(formatsOf(context).date(look['started_at'] as String?)),
        ]),
      ),
    ),
  );
}
