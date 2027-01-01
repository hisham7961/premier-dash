/// The guardians of a company, and one of them: when it looked and looks again, what it asks, how it
/// watches and what it learned.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, Statement;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asked_acts.dart';
import '../parts/lights.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'guard_words.dart';
import 'guardian_parts.dart';
import 'watching_form.dart';

class GuardiansScreen extends StatelessWidget {
  const GuardiansScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.guard',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = GuardDesk(auth, filters, subject);

      return [
        AsyncSection<Json>(
          load: desk.repository.standing,
          rows: 8,
          panel: true,
          builder: (context, now) => _Standing(now, desk: desk),
        ),
      ];
    },
  );
}

/// What is open leads, a dot for each and a way to those of each weight, and where to begin grips into it.
class _Standing extends StatelessWidget {
  const _Standing(this.now, {required this.desk});

  final Json now;
  final GuardDesk desk;

  bool get _isWithheld => (shareOf(now['withheld']) ?? 0) > 0;

  bool get _begins {
    final all = rowsOf(now['begin_with']);

    return all.length > 1 || all.any((one) => rowsOf(one['with']).isNotEmpty);
  }

  @override
  Widget build(BuildContext context) {
    final guardians = _gravestFirst(now['guardians']);
    final late = guardians.where((one) => one['is_late'] == true).length;
    final books = [
      for (final one in guardians)
        if (one['is_connected'] != true) one,
    ];
    final connected = [
      for (final one in guardians)
        if (one['is_connected'] == true) one,
    ];
    final seen = rowsOf(now['in_part']);
    Widget list([Cuts? grip]) => _list(context, say(context, 'guardians.list'), books, grip: grip);
    final below = _begins ? ([Cuts? grip]) => _beginWith(context, grip) : list;

    return Sides([
      if (Gripping.isFor(context))
        Gripping(above: (grip) => _now(context, grip), below: below)
      else ...[
        _now(context, null),
        below(),
      ],
      if (now['is_working'] != true || late > 0)
        StateLine([
          if (now['is_working'] != true)
            Caution(title: say(context, 'guardians.paused'), isGrave: true),
          if (late > 0)
            Caution(
              title: sayMany(context, 'guardians.late', late),
              body: say(context, 'guardians.lateBody'),
              isGrave: true,
            ),
        ]),
      if (_begins) Aside(list()),
      if (connected.isNotEmpty)
        Aside(
          _list(
            context,
            say(context, 'guardians.connected'),
            connected,
            about: say(context, 'guardians.connectedNote'),
          ),
        ),
      if (seen.isNotEmpty)
        RowPanel(
          title: say(context, 'guardians.inPart'),
          about: say(context, 'guardians.inPartNote'),
          children: [for (final one in seen) PartTile(one)],
        ),
      RowPanel(
        children: [
          EntryRow(
            name: say(context, 'guardians.remedies'),
            figureText: countOf(context, now['remedies_going']),
            goesOn: desk.tap(context, '/strategy/remediation') != null,
            onTap: desk.tap(context, '/strategy/remediation'),
          ),
          SourcesFold(
            rowsOf(now['sources']),
            title: say(context, 'guardians.sources'),
            note: say(context, 'guardians.sourcesNote'),
          ),
        ],
      ),
    ]);
  }

  Widget _now(BuildContext context, Cuts? grip) {
    final open = totalOf(now['open']);
    final kinds = <(String, int, HueStep Function(Spectrum))>[
      for (final (severity, count) in openOf(now['open']))
        (gravity(context, severity), count, (hues) => hueOfGravity(severity, hues) ?? hues.mute),
    ];

    return Tile(
      title: say(context, 'guardians.open'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (open > 0) ...[
              Figure(counted(open), kind: MetricKind.count, size: FigureSize.lead),
              if (open <= 240)
                CountDots(
                  kinds,
                  says: together(Strings.of(context), [
                    for (final (name, count, _) in kinds) '$name: ${countOf(context, count)}',
                  ]),
                ),
              OpenCounts(now['open'], desk: desk),
            ] else if (now['last_look_at'] == null)
              LargeSentence(say(context, 'guardians.neverLooked'), style: context.type.titleLarge)
            // What is withheld is open as well: nothing is not said beside it.
            else if (!_isWithheld)
              LeadWord(say(context, 'guardians.nothingOpen')),
            if (_isWithheld)
              ProseText(
                sayMany(context, 'guardians.withheld', now['withheld']),
                style: open > 0 ? context.type.bodySmall : context.type.titleLarge,
              ),
            if (putOffOf(context, now['put_off']) case final words?)
              ProseText(words, style: context.type.bodySmall),
            // Where nobody looked yet the sentence above has said it.
            if (!_isFirstDay || open > 0)
              ProseText(
                [
                  '${say(context, 'guardians.lastLook')}: ${isolated(moment(context, now['last_look_at']) ?? say(context, 'guardians.never'))}',
                  '${say(context, 'guardians.dataAsOf')}: ${isolated(moment(context, now['data_as_of']) ?? notKnown(context))}',
                ].join('\n'),
                style: context.type.bodySmall,
              ),
            AboveGrip(
              grip,
              child: switch (desk.tap(context, '/strategy/incidents')) {
                // Without a head that grips in it still begins at the edge of the text.
                final open? => Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(say(context, 'pages.incidents'), onPressed: open),
                ),
                null => null,
              },
            ),
          ],
        ),
      ),
    );
  }

  /// What to begin with, the gravest in full with what may belong to it, and the next ones as rows.
  Widget _beginWith(BuildContext context, [Cuts? grip]) {
    final all = rowsOf(now['begin_with']);
    final first = all.first;
    final open = desk.tap(context, '/strategy/incidents/${first['id']}');
    final others = [
      for (final other in rowsOf(first['with'])) sentenceApart(context, other['title']) ?? '',
    ];

    return Tile(
      rank: desk.mayPrepare && open != null ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Semantics(header: true, child: Headline(say(context, 'guardians.begin'))),
            ),
            SeverityChip('${first['severity']}'),
            LargeSentence(
              sentenceApart(context, first['title']) ?? '',
              style: context.type.titleLarge,
            ),
            // That the others may follow from it is said with their number by the line that opens them.
            if (sentence(context, first['because_said']) case final why?
                when first['because'] != 'others_may_follow' || others.length <= 3)
              ProseText(why, style: context.type.bodyMedium),
            if (open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  say(context, 'guardians.openFirst'),
                  kind: desk.mayPrepare ? ActKind.main : ActKind.usual,
                  onPressed: open,
                ),
              ),
            if (others.length > 3)
              FoldRow(
                name: sayMany(context, 'guardians.withIt', others.length),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [for (final one in others) ProseText(one)],
                ),
              )
            else if (others.isNotEmpty)
              ProseText(_with(context, others), style: context.type.bodySmall),
            for (final one in all.skip(1))
              EntryRow(
                name: sentenceApart(context, one['title']) ?? '',
                lead: PointLight(hueOfGravity(one['severity'], context.hues)),
                about: [
                  switch (sentence(context, one['because_said'])) {
                    final why? => '${gravity(context, '${one['severity']}')}. $why',
                    null => gravity(context, '${one['severity']}'),
                  },
                  // Many are counted here and named on the page of the incident they may follow from.
                  if (rowsOf(one['with']) case final some when some.isNotEmpty)
                    some.length > 3
                        ? sayMany(context, 'guardians.withIt', some.length)
                        : _with(context, [
                            for (final other in some) sentenceApart(context, other['title']) ?? '',
                          ]),
                ].join('\n'),
                goesOn: true,
                onTap: desk.tap(context, '/strategy/incidents/${one['id']}'),
              ),
            ProseText(say(context, 'guardians.beginNote'), style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }

  String _with(BuildContext context, List<String> others) =>
      '${say(context, 'guardians.with')}: ${together(Strings.of(context), others)}';

  /// Whose finds are the gravest comes first, and among equals the order of the server stays.
  List<Json> _gravestFirst(Object? guardians) {
    int place(Json one) => one['is_on'] == false || openOf(one['open']).isEmpty
        ? severities.length
        : severities.indexOf(openOf(one['open']).first.$1);

    return [
      for (var at = 0; at <= severities.length; at++)
        for (final one in rowsOf(guardians))
          if (place(one) == at) one,
    ];
  }

  Widget _list(BuildContext context, String name, List<Json> all, {String? about, Cuts? grip}) {
    // Those nobody turned on and that never looked have nothing to tell apart, and neither have those that looked
    // with the others and have nothing open: a line each with their names.
    List<Json> several(bool Function(Json one) isSuch) {
      final such = all.where(isSuch).toList();

      return such.length > 2 ? such : const [];
    }

    final idle = several(
      (one) => one['is_on'] != true && one['looked_at'] == null && openOf(one['open']).isEmpty,
    );
    final calm = several(
      (one) =>
          one['is_on'] == true &&
          one['is_late'] != true &&
          openOf(one['open']).isEmpty &&
          _isAsTheRest(context, one) &&
          putOffOf(context, one['put_off']) == null,
    );
    // When most of them look again is said once over the list, and in a row only where it differs.
    final looks = <String, int>{};
    for (final one in all) {
      if (nextLook(context, one) case final next?) looks[next] = (looks[next] ?? 0) + 1;
    }
    final most = looks.entries.fold<MapEntry<String, int>?>(
      null,
      (most, one) => one.value > (most?.value ?? 2) ? one : most,
    );
    final next = most?.key;
    final head = [?about, if (next != null) '${say(context, 'guardians.next')}: $next'];
    Widget row(Json one) => _guardian(context, one, usual: next);
    Widget ofOneKind(String says, List<Json> such) => FoldRow(
      name: say(context, says),
      about: together(Strings.of(context), [
        for (final one in such) sentence(context, one['name']) ?? '',
      ]),
      figureText: countOf(context, such.length),
      isAboutKept: false,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [for (final one in such) row(one)],
      ),
    );

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(
            grip,
            child: Semantics(
              header: true,
              child: Headline(name, about: head.isEmpty ? null : head.join('\n')),
            ),
          ),
          for (final one in all)
            if (!idle.contains(one) && !calm.contains(one)) row(one),
          if (calm.isNotEmpty)
            ofOneKind(_isWithheld ? 'guardians.nothingYouSee' : 'guardians.nothing', calm),
          if (idle.isNotEmpty) ofOneKind('guardians.off', idle),
        ],
      ),
    );
  }

  bool get _isFirstDay => now['last_look_at'] == null;

  /// It looked when the page says the last look was, and to its end.
  bool _isAsTheRest(BuildContext context, Json one) {
    final ran = mapOrNull(one['last_run']);
    final looked = moment(context, one['looked_at']);

    return looked != null &&
        looked == moment(context, now['last_look_at']) &&
        (ran == null || ran['state'] == 'done');
  }

  /// One guardian: a light for each thing it found, and what differs from the look the page opens with.
  Widget _guardian(BuildContext context, Json one, {String? usual}) {
    final ran = mapOrNull(one['last_run']);
    final isOn = one['is_on'] == true;
    final looked = moment(context, one['looked_at']);
    final found = openOf(one['open']);
    // On the first day the page has said over the rows that nobody looked.
    final isTold = _isFirstDay && looked == null && ran == null;

    return EntryRow(
      name: sentence(context, one['name']) ?? '',
      figureText: found.isEmpty ? null : countOf(context, totalOf(one['open'])),
      state: !isOn
          ? NewsMark(say(context, 'guardians.off'), news: News.calm)
          : one['is_late'] == true
          ? NewsMark(say(context, 'guardians.lateOne'), news: News.watch)
          : null,
      about: [
        // What it is there for heads its own page; beside what it found, the finds tell more.
        if (found.isEmpty) ?sentence(context, one['objective']),
        if (found.isEmpty && !isTold)
          say(
            context,
            looked == null
                ? 'guardians.notKnown'
                : _isWithheld
                ? 'guardians.nothingYouSee'
                : 'guardians.nothing',
          ),
        ?putOffOf(context, one['put_off']),
        if (!isTold && !_isAsTheRest(context, one))
          '${say(context, 'guardians.last')}: ${together(Strings.of(context), [isolated(looked ?? say(context, 'guardians.never')), if (ran != null && ran['state'] != 'done') ?sentence(context, ran['state_said'])])}',
        if (nextLook(context, one) case final next? when next != usual)
          '${say(context, 'guardians.next')}: $next',
      ].join('\n'),
      beneath: found.isEmpty
          ? null
          : Wrap(
              spacing: Space.four,
              runSpacing: Space.one,
              children: [for (final (severity, count) in found) SeverityCount(severity, count)],
            ),
      goesOn: true,
      onTap: desk.tap(context, '/strategy/guardians/${one['key']}'),
    );
  }
}

/// A matter as one guardian sees it, in its own words.
class PartTile extends StatelessWidget {
  const PartTile(this.part, {super.key, this.onTap});

  final Json part;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => EntryRow(
    name: sentenceApart(context, part['title']) ?? '',
    lead: PointLight(hueOfGravity(part['severity'], context.hues)),
    about: [
      '${gravity(context, '${part['severity']}')}. ${sentence(context, part['guardian_name']) ?? ''}',
      ?sentence(context, part['said']),
    ].join('\n'),
    goesOn: onTap != null,
    onTap: onTap,
  );
}

/// When it looks again. Nothing for one that is off.
String? nextLook(BuildContext context, Json one) => one['is_on'] != true
    ? null
    : one['is_waiting_to_look'] == true
    ? say(context, 'guardians.waiting')
    : one['heard_since'] != null
    ? say(context, 'guardians.heard')
    : isolated(moment(context, one['next_look_at']) ?? notKnown(context));

/// How many there are of one weight, beside its light.
class SeverityCount extends StatelessWidget {
  const SeverityCount(this.severity, this.count, {super.key});

  final String severity;
  final int count;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      PointLight(hueOfGravity(severity, context.hues), size: Space.two),
      Text(
        '${gravity(context, severity)} ${isolated(countOf(context, count))}',
        style: context.type.labelLarge,
      ),
    ],
  );
}

/// Which data were looked at, behind one line that says how many they are.
class SourcesFold extends StatelessWidget {
  const SourcesFold(this.sources, {super.key, required this.title, this.note});

  final List<Json> sources;
  final String title;
  final String? note;

  @override
  Widget build(BuildContext context) => FoldRow(
    name: title,
    about: note,
    figureText: countOf(context, sources.length),
    within: (context) => SourcesCard(sources, title: null),
  );
}

/// How many are open, by how grave they are, each the way to those.
class OpenCounts extends StatelessWidget {
  const OpenCounts(this.open, {super.key, required this.desk});

  final Object? open;
  final GuardDesk desk;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.four,
    children: [
      for (final (severity, count) in openOf(open))
        Semantics(
          button: true,
          child: InkWell(
            onTap: desk.tap(context, '/strategy/incidents?severity=$severity'),
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 48, minWidth: 48),
              child: Align(widthFactor: 1, heightFactor: 1, child: SeverityCount(severity, count)),
            ),
          ),
        ),
    ],
  );
}

class GuardianScreen extends StatelessWidget {
  const GuardianScreen({super.key, required this.auth, required this.filters, required this.of});

  final AuthController auth;
  final FiltersController filters;

  /// Its key: `revenue`.
  final String of;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.guardian',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = GuardDesk(auth, filters, subject);

      return [
        RecordSection(
          load: () => desk.repository.guardian(of),
          builder: (context, one) => _Guardian(one, desk: desk),
        ),
      ];
    },
  );
}

class _Guardian extends StatelessWidget {
  const _Guardian(this.one, {required this.desk});

  final Json one;
  final GuardDesk desk;

  String get _key => '${one['key']}';
  Json get _settings => mapOf(one['settings']);
  Json? get _latest => mapOrNull(one['latest']);
  bool get _isOn => one['is_on'] == true;

  String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'guardian.$key', args);

  @override
  Widget build(BuildContext context) => Sides([
    if (Gripping.isFor(context))
      Gripping(above: (grip) => _lead(context, grip), below: (grip) => _next(context, grip))
    else ...[
      _lead(context, null),
      _next(context, null),
    ],
    Aside(GuardianQuestions(one)),
    _learned(context),
    Aside(_watches(context)),
    GuardianPast(one, desk: desk),
  ]);

  static bool _isWithheld(Json run) => (shareOf(mapOf(run['counts'])['withheld']) ?? 0) > 0;

  /// Null where the look asked nothing, or what it found is not for this reader.
  static num? _foundIn(Json run) =>
      _isWithheld(run) || !const {'done', 'partly'}.contains(run['state'])
      ? null
      : shareOf(mapOf(run['counts'])['found']) ?? 0;

  /// How the last look ended is the word that leads, and is not said again beside it.
  bool get _isStateLeading => switch (rowsOf(one['runs']).firstOrNull) {
    final last? => _foundIn(last) == null && !_isWithheld(last) && last['state_said'] != null,
    null => false,
  };

  /// What it is there for and what its last look found, over its looks so far.
  Widget _lead(BuildContext context, Cuts? grip) {
    final look = _latest;
    final runs = rowsOf(one['runs']);
    final last = runs.firstOrNull;
    final course = [
      for (final run in runs.reversed)
        Plot(moment(context, run['started_at']) ?? notKnown(context), switch (_foundIn(run)) {
          final n? => Decimal.tryParse('$n'),
          null => null,
        }),
    ];

    return Tile(
      title: sentence(context, one['name']) ?? '',
      about: sentence(context, one['objective']),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            LeadWord(
              last == null
                  ? say(context, 'guardians.notKnown')
                  : _foundIn(last) == null
                  ? _isWithheld(last)
                        ? _t(context, 'countedWithheld')
                        : sentence(context, last['state_said']) ?? notKnown(context)
                  : sayMany(context, 'guardian.countedOf', _foundIn(last)),
            ),
            // Looks whose finds this reader may not see are no course.
            if (course.where((one) => one.value != null).length > 1)
              InHue(
                (hues) => hues.amber,
                child: Course(course, says: _t(context, 'looksSoFar'), isDated: true),
              ),
            // One that never looked has no days to name, and the word above says so.
            if (last != null || look != null)
              ProseText(
                '${_t(context, 'looked')}: ${spanOf(context, look?['days']) ?? notKnown(context)}',
                style: context.type.bodySmall,
              ),
            AboveGrip(
              grip,
              child: last == null && look == null
                  ? null
                  : ProseText(
                      '${_t(context, 'dataAsOf')}: ${isolated(moment(context, look?['data_as_of']) ?? notKnown(context))}',
                      style: context.type.bodySmall,
                    ),
            ),
          ],
        ),
      ),
    );
  }

  /// When it looks again, or that it does not, with the act that makes it look now.
  Widget _next(BuildContext context, Cuts? grip) {
    final look = _latest;
    final mayLook = desk.mayPrepare && _isOn && one['is_waiting_to_look'] != true;
    final isLate = _isOn && one['is_late'] == true;

    return Tile(
      rank: mayLook ? Rank.signal : Rank.usual,
      block: mayLook || _isOn && !isLate ? null : (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Semantics(
                header: true,
                child: Headline(_t(context, _isOn ? 'next' : 'state')),
              ),
            ),
            LargeSentence(
              nextLook(context, one) ?? _t(context, 'off'),
              style: context.type.headlineSmall,
            ),
            if (!_isOn) ProseText(_t(context, 'offBody')),
            if (!_isOn)
              if (costOfADay(context, one['costs']) case final cost?) ProseText(cost),
            if (isLate)
              ProseText(
                '${say(context, 'guardians.lateOne')}. ${say(context, 'guardians.lateBody')}',
              ),
            ProseText(
              '${_t(context, 'last')}: ${look == null ? say(context, 'guardians.never') : _t(context, 'lastBy', {'day': isolated(moment(context, look['started_at']) ?? ''), 'why': sentence(context, look['because_said']) ?? ''})}',
              style: context.type.bodySmall,
            ),
            if (look != null && look['state'] != 'done' && !_isStateLeading)
              SaidLines(look['state_said'], isQuiet: true),
            if (mayLook)
              ActBar(
                first: pressAct(
                  _t(context, 'look'),
                  send: () => desk.repository.look(_key),
                  done: _t(context, 'looks'),
                ),
              ),
            if (desk.tap(context, '/strategy/incidents?guardian=$_key') case final open?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(_t(context, 'incidents'), onPressed: open),
              ),
          ],
        ),
      ),
    );
  }

  /// What came of its remedies, a dot each. What none of them came to is said to whoever hears the page.
  Widget _came(BuildContext context, Json remedies) {
    const hues = <String, HueStep Function(Spectrum)>{
      'reached': _teal,
      'partly': _sky,
      'missed': _amber,
      'worse': _coral,
      'unknown': _mute,
    };
    int of(String how) => (shareOf(remedies[how]) ?? 0).toInt();
    final said = [
      for (final how in hues.keys)
        if (of(how) > 0) (how, _t(context, 'cameAs.$how'), of(how)),
    ];

    return EntryRow(
      name: _t(context, 'came'),
      figureText: countOf(context, said.fold<int>(0, (sum, one) => sum + one.$3)),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          CountDots(
            [for (final (how, name, count) in said) (name, count, hues[how]!)],
            unsure: {
              for (final (at, one) in said.indexed)
                if (one.$1 == 'unknown') at,
            },
            says: _t(context, 'cameOf', {
              for (final how in hues.keys) how: countOf(context, of(how)),
            }),
          ),
          DrawingKey([
            for (final (how, name, count) in said)
              ('$name ${isolated(countOf(context, count))}', hues[how]!(context.hues).hue),
          ]),
        ],
      ),
    );
  }

  static HueStep _teal(Spectrum hues) => hues.teal;
  static HueStep _sky(Spectrum hues) => hues.sky;
  static HueStep _amber(Spectrum hues) => hues.amber;
  static HueStep _coral(Spectrum hues) => hues.coral;
  static HueStep _mute(Spectrum hues) => hues.mute;

  /// What it learned: which of its incidents were in place, and what came of the remedies.
  Widget _learned(BuildContext context) {
    final learned = mapOf(one['learned']);
    final remedies = mapOf(learned['remedies']);
    final judged = shareOf(learned['judged']) ?? 0;
    final suggestion = rowsOf(one['proposals'])
        .where((one) => one['state'] == 'suggested')
        .firstOrNull;
    final told = mapOrNull(one['forecasts']);

    final hasCome = remedies.values.any((count) => (shareOf(count) ?? 0) > 0);
    final toForecasts = told == null ? null : desk.tap(context, '/strategy/forecasts');

    return RowPanel(
      title: _t(context, 'learned'),
      about: _t(context, 'learnedNote'),
      children: [
        if (suggestion != null) _suggestion(context, suggestion),
        if (judged > 0) ...[
          EntryRow(
            name: _t(context, 'rightShare'),
            about: '${_t(context, 'judged')}: ${countOf(context, judged)}',
            figureText: shareIn(context, learned['right_percent']),
            beneath: switch (shareOf(learned['right_percent'])) {
              final right? => InHue(
                (hues) => hues.teal,
                child: ShareDots(right.toDouble(), says: _t(context, 'rightShare')),
              ),
              null => null,
            },
          ),
          // Only what was said of one: what nobody said of any follows from how many were judged.
          if ([
                for (final (word, key) in const [
                  ('falseAlarms', 'false_alarms'),
                  ('known', 'known'),
                  ('notWorthIt', 'not_worth_it'),
                ])
                  if ((shareOf(learned[key]) ?? 0) > 0)
                    (_t(context, word), countOf(context, learned[key])),
              ]
              case final said when said.isNotEmpty)
            Pairs(said),
        ] else
          EntryRow(name: _t(context, 'judged'), about: _t(context, 'judgedNone')),
        if (hasCome)
          _came(context, remedies)
        else
          EntryRow(name: _t(context, 'came'), about: _t(context, 'cameNone')),
        if (told != null)
          EntryRow(
            name: _t(context, 'forecasts'),
            about: told['off_on_average'] == null
                ? sayMany(context, 'guardian.forecastsFew', told['checked'])
                : _t(context, 'forecastsSaid', {
                    'percent': shareIn(context, told['off_on_average']),
                    'checked': countOf(context, told['checked']),
                    'within': countOf(context, told['within']),
                  }),
            goesOn: toForecasts != null,
            onTap: toForecasts,
          ),
      ],
    );
  }

  /// The change the center draws from what people judged. It holds once it was asked for and approved.
  Widget _suggestion(BuildContext context, Json suggestion) {
    final learned = mapOrNull(suggestion['learned']);

    return NoteBox(
      tone: Urgency.info,
      title: _t(context, 'suggestion'),
      lines: [
        learned == null
            ? _t(context, 'suggestionWithheld')
            : _t(context, 'suggestionBody', {
                'judged': countOf(context, learned['judged']),
                'falseAlarms': countOf(context, learned['false_alarms']),
              }),
        ...sentencesOf(Strings.of(context), suggestion['changes']),
      ],
      action: !desk.mayAdminister
          ? null
          : ActBar(
              firm: false,
              first: askAct(
                _t(context, 'adopt'),
                body: _t(context, 'approvalBody'),
                head: [SaidLines(suggestion['changes'])],
                asks: () async =>
                    (_) => [
                      noteAsk('because', _t(context, 'because'), hint: _t(context, 'becauseHint')),
                    ],
                send: (answers) =>
                    desk.repository.adopt(_key, suggestion['id'], '${answers['because']}'.trim()),
                done: _t(context, 'requested'),
              ),
              others: [
                pressAct(
                  _t(context, 'dismiss'),
                  send: () => desk.repository.dismiss(suggestion['id']),
                  done: _t(context, 'dismissed'),
                ),
              ],
            ),
    );
  }

  String _budget(BuildContext context, Json set) {
    final said = [
      if (set['minutes_a_day'] case final minutes?)
        sayMany(context, 'guardian.minutesADay', minutes),
      if (set['opens_tasks'] == true)
        if (set['tasks_a_day'] case final tasks?) sayMany(context, 'guardian.tasksAtMost', tasks),
    ];

    return said.isEmpty ? _t(context, 'noBudget') : said.join(' ');
  }

  Widget _watches(BuildContext context) {
    final set = _settings;
    final told = [for (final person in rowsOf(one['told_to'])) named(person['name'])];

    return RowPanel(
      children: [
        FoldRow(
          name: _t(context, 'watches'),
          about: oftenOf(context, set),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Pairs([
                for (final (label, value) in [
                  ('often', oftenOf(context, set)),
                  (
                    'hears',
                    set['hears_changes'] == true
                        ? _t(context, 'hearsYes', {'hours': countOf(context, set['rest_hours'])})
                        : _t(context, 'hearsNo'),
                  ),
                  ('tells', gravity(context, '${set['tells_from']}')),
                  (
                    'told',
                    told.isEmpty ? _t(context, 'toldAll') : together(Strings.of(context), told),
                  ),
                  ('tasks', _t(context, set['opens_tasks'] == true ? 'tasksYes' : 'tasksNo')),
                  ('aDay', _budget(context, set)),
                  ('quiet', sayMany(context, 'guardian.quietDays', set['quiet_days'])),
                  ('sensitivity', say(context, 'sensitivities.${set['sensitivity']}')),
                  ('back', countOf(context, set['look_back_days'])),
                  ('ahead', countOf(context, set['horizon_days'])),
                  ('priority', say(context, 'priorities.${set['priority']}')),
                ])
                  (_t(context, label), value),
              ]),
              if (costOfADay(context, one['costs']) case final cost? when _isOn)
                ProseText(cost, style: context.type.bodySmall),
              if (desk.mayAdminister)
                ProseText(_t(context, 'limitsOnTheWeb'), style: context.type.bodySmall),
            ],
          ),
        ),
        if (_latest case final look?)
          SourcesFold(rowsOf(look['sources']), title: _t(context, 'sources')),
        if (desk.mayAdminister) ActBar(firm: false, first: watchingAct(context, one, desk: desk)),
      ],
    );
  }
}
