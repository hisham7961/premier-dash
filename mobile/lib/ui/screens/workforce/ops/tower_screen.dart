/// The control tower on the way. The open work leads: how much there is, at which station of its way each piece stands and
/// who stands there with it. What waits for this reader grips into it, and what is wrong stands under that. Then the first
/// of what needs somebody, what comes, and folded how the rest runs and what the page rests on. Each number leads to the
/// list it was counted from, and what nobody counts is named and never told as nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/office_repository.dart';
import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../cost/cost_words.dart' show digitsFor;
import '../memory/memory_words.dart' show WarnLine;
import '../parts/amounts.dart' show SpentParts;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import '../workforce_page.dart';
import 'health_words.dart' show clockStands, modelSays;
import 'needs.dart';
import 'ops_drawings.dart';
import 'ops_parts.dart';
import 'ops_words.dart';
import 'towers_beside.dart';

class TowerScreen extends StatefulWidget {
  const TowerScreen({super.key, required this.auth, required this.filters, this.isOfAll = false});

  final AuthController auth;
  final FiltersController filters;

  /// It opens on all offices of the reader beside each other, as `?view=all` says.
  final bool isOfAll;

  @override
  State<TowerScreen> createState() => _TowerScreenState();
}

class _TowerScreenState extends State<TowerScreen> {
  late bool _isOfAll = widget.isOfAll;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.tower',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final strings = Strings.of(context);
      final ops = opsOf(office, widget.filters);
      final tap = tapFrom(context, office, auth: widget.auth, filters: widget.filters);
      final view = widget.filters.workforce;
      // Whoever has one office is asked nothing about others.
      final hasSeveral = view.offices.where(view.isOpenFor).length > 1;
      final isOfAll = _isOfAll && hasSeveral;

      return [
        if (hasSeveral)
          CenterTabs(
            tabs: [
              for (final one in const ['one', 'all']) (one, opsSay(strings, 'beside.$one')),
            ],
            value: isOfAll ? 'all' : 'one',
            onChanged: (one) => setState(() => _isOfAll = one == 'all'),
          ),
        if (isOfAll)
          TowersBeside(ops, tap: tap, offices: view.offices)
        else
          AsyncSection<_Read>(
            key: const ValueKey('one'),
            rows: 8,
            shape: const LeadShape(),
            load: () => _read(ops),
            builder: (context, read) =>
                _Tower(read, ops: ops, staff: OfficeRepository(office.desk).now, tap: tap),
          ),
      ];
    },
  );
}

/// The tower as it was read, and with it the first of each number that waits for this reader, so that the piece they stand
/// on comes whole.
typedef _Read = ({Json answer, List<_Waiting> yours});

/// One of what waits for this reader: the number it was counted in, its row, and when it was counted.
typedef _Waiting = ({String key, Json row, Object? asOf});

/// So many of each number are read out.
const _ofEach = 3;

Future<_Read> _read(OpsRepository ops) async {
  final answer = await ops.tower();
  final told = await Future.wait([
    for (final key in _forYou(mapOf(mapOf(answer['data'])['counts'])))
      () async {
        try {
          final list = await ops.behind(key, most: _ofEach);
          final asOf = mapOf(list['meta'])['as_of'];

          return [
            for (final row in rowsOf(list['data']).take(_ofEach))
              if (!_isClosed(key, row)) (key: key, row: row, asOf: asOf),
          ];
        } on ApiException {
          // The number is known all the same, and leads to its list.
          return const <_Waiting>[];
        }
      }(),
  ]);

  return (answer: answer, yours: [for (final some in told) ...some]);
}

List<String> _forYou(Json counts) => [
  for (final key in needsNow(counts))
    if (key.endsWith('.for_you')) key,
];

/// Whose title this reader may not see: it is counted, and not for them to act on.
bool _isClosed(String key, Json row) =>
    const {'work', 'quality', 'projects'}.contains(key.split('.').first) &&
    switch (row['title']) {
      null => true,
      final Map<String, dynamic> title => title['en'] == null && title['ar'] == null,
      _ => false,
    };

class _Tower extends StatefulWidget {
  const _Tower(this.read, {required this.ops, required this.staff, required this.tap});

  final _Read read;
  final OpsRepository ops;

  /// Who stands where. It is asked for besides, and where it is not open to this reader the stations are without faces.
  final Future<Json> Function() staff;
  final Tap tap;

  @override
  State<_Tower> createState() => _TowerState();
}

class _TowerState extends State<_Tower> {
  List<Json> _figures = const [];
  String? _today;

  Json get _answer => widget.read.answer;
  Tap get tap => widget.tap;

  @override
  void initState() {
    super.initState();
    _staff();
  }

  @override
  void didUpdateWidget(_Tower old) {
    super.didUpdateWidget(old);
    if (!identical(old.read, widget.read)) _staff();
  }

  Future<void> _staff() async {
    try {
      final now = await widget.staff();
      if (!mounted) return;
      setState(() {
        _figures = rowsOf(now['figures']);
        _today = switch (now['as_of_there']) {
          final String wall when wall.length >= 10 => wall.substring(0, 10),
          _ => null,
        };
      });
    } on ApiException {
      return;
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (now, meta) = (mapOf(_answer['data']), mapOf(_answer['meta']));
    final counts = mapOf(now['counts']);
    final next = rowsOf(now['next']);
    final yours = _forYou(counts);
    final wrong = [
      for (final key in needsNow(counts))
        if (isWrong(key)) key,
    ];
    final stands = clockStands(context, mapOf(now['clock']));
    final others = [
      for (final key in readOut(needsNow(counts)))
        if (!yours.contains(key)) key,
    ];
    final hasWrong = wrong.isNotEmpty || stands != null;
    final dueAndWaiting = countIn(counts, 'schedules.due_and_waiting') ?? 0;

    Widget lead([Cuts? grip]) => _Open(counts, figures: _figures, tap: tap, grip: grip);
    Widget waits([Cuts? grip]) =>
        _Yours(yours, counts, first: widget.read.yours, tap: tap, grip: grip);
    Widget isWrongNow([Cuts? grip]) =>
        _WrongNow(wrong, counts, stands: stands, isNoneYours: yours.isEmpty, tap: tap, grip: grip);
    final beside = yours.isNotEmpty
        ? waits
        : hasWrong
        ? isWrongNow
        : null;
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    final grips = beside != null && !isWide && Gripping.isFor(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const EachMinute(),
        OldNote(_answer),
        Sides([
          if (grips)
            Gripping(above: lead, below: beside)
          else ...[
            lead(),
            if (beside != null) Aside(beside()),
          ],
          if (yours.isNotEmpty && hasWrong) isWrongNow(),
          if (yours.isEmpty && !hasWrong)
            Aside(Tile(child: SaidMark(opsPhone(strings, 'calm'), Signal.positive, Signs.check))),
          if (others.isNotEmpty)
            _ReadOut(others, counts: counts, answer: _answer, ops: widget.ops, tap: tap),
          // Where something is due and has not begun, "nothing comes" would be said beside it.
          if (next.isNotEmpty || dueAndWaiting == 0)
            Aside(
              RowPanel(
                title: opsSay(strings, 'tower.next'),
                foot: _link(opsSay(strings, 'tower.allTimes'), '/workforce/schedules?show=coming'),
                children: [
                  if (next.isEmpty)
                    Blank(
                      room: Room.row,
                      sign: Signs.calendar,
                      title: opsSay(strings, 'tower.noNext'),
                    )
                  else
                    TimesAhead(next, tap: tap, today: _today),
                ],
              ),
            ),
          Aside(_AsItRuns(now, counts, tap: tap)),
        ]),
        Padding(
          padding: const EdgeInsets.fromLTRB(Space.five, Space.three, Space.five, 0),
          child: QuietLine(
            together(strings, [
              opsPhone(strings, 'countedAt', {
                'when': momentOf(context, meta['as_of']),
              }).replaceFirst(RegExp(r'\.$'), ''),
              clockName(strings, meta['clock']),
            ]),
          ),
        ),
      ],
    );
  }

  Widget? _link(String words, String to) => switch (tap(to)) {
    null => null,
    final open => Align(
      alignment: AlignmentDirectional.centerStart,
      child: WordLink.on(words, onPressed: open),
    ),
  };
}

// ─── What leads: the open work on its way ───

class _Open extends StatelessWidget {
  const _Open(this.counts, {required this.figures, required this.tap, this.grip});

  final Json counts;
  final List<Json> figures;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final toAll = tap(listOfCount('work.open'));
    final (running, done, checked) = (
      countIn(counts, 'work.running'),
      countIn(counts, 'work.done_today'),
      countIn(counts, 'work.done_with_a_result'),
    );
    final said = [
      // The two whose nought is an answer: nobody is at it, and nothing was finished yet.
      if (running == 0)
        '${opsSay(strings, 'tower.station.work.running')}: ${opsPhone(strings, 'nothing')}',
      if (done == 0) opsSay(strings, 'tower.nothingDone').replaceFirst(RegExp(r'\.$'), ''),
    ];
    final withResult = checked == null || (done ?? 0) == 0
        ? null
        : strings.plural('workforce.ops.tower.withResult', checked);
    final toThose = checked == 0 ? null : tap(listOfCount('work.done_with_a_result'));
    final toDay = tap('/workforce/day');

    return Tile(
      title: opsSay(strings, 'tower.work'),
      rank: Rank.lead,
      grip: grip,
      onOpen: toAll == null ? null : (_) => toAll(),
      openSays: opsSay(strings, 'tower.openWork'),
      child: Builder(
        builder: (context) {
          final foot = Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final one in said)
                Text(one, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
              if (withResult != null)
                if (toThose != null)
                  WordLink.on(withResult, onPressed: toThose)
                else
                  Text(
                    withResult,
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
              if (toDay != null) WordLink.on(opsSay(strings, 'tower.toDay'), onPressed: toDay),
            ],
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Figure(
                counted(countIn(counts, 'work.open')),
                kind: MetricKind.count,
                size: FigureSize.lead,
              ),
              WorkWay(counts, figures: figures, tap: tap),
              if (grip case final cut?) AboveGrip(cut, child: foot) else foot,
            ],
          );
        },
      ),
    );
  }
}

// ─── What waits for this reader ───

class _Yours extends StatelessWidget {
  const _Yours(this.keys, this.counts, {required this.first, required this.tap, this.grip});

  final List<String> keys;
  final Json counts;

  /// The first of each number. The very first has its act under it, the others are a row each.
  final List<_Waiting> first;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final name = Headline(opsSay(strings, 'tower.yours'));
        final needs = [
          for (final one in first) needOf(context, strings, one.key, one.row, one.asOf),
        ];
        final it = needs.firstOrNull;
        final open = it == null ? null : tap(it.to);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: name) else name,
            if (it != null) ...[
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(it.title, style: context.type.titleLarge),
                  if (it.why case final why?) Text(why, style: context.type.bodyMedium),
                  if (it.whose.isNotEmpty) Text(it.whose, style: context.type.bodySmall),
                ],
              ),
              if (open != null)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(
                    opsPhone(strings, 'act.${it.act}'),
                    kind: ActKind.main,
                    onPressed: open,
                  ),
                ),
            ],
            if (first.length > 1)
              Column(
                children: [
                  for (final (at, one) in first.indexed.skip(1))
                    NeedRow(
                      one.key,
                      one.row,
                      asOf: one.asOf,
                      tap: tap,
                      // Why they wait is said by the first of those that wait for the same.
                      isWhyTold: needs[at].why == needs[at - 1].why,
                    ),
                ],
              ),
            CountGrid(keys, counts, tap: tap),
          ],
        );
      },
    ),
  );
}

// ─── What is wrong ───

class _WrongNow extends StatelessWidget {
  const _WrongNow(
    this.keys,
    this.counts, {
    required this.stands,
    required this.isNoneYours,
    required this.tap,
    this.grip,
  });

  final List<String> keys;
  final Json counts;

  /// That the clock of the server does not look. While it stands no number can be trusted, so it is said before any.
  final String? stands;

  /// Nothing of all that waits for the reader.
  final bool isNoneYours;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.coral,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final name = Headline(opsSay(strings, 'tower.wrong'));
        final toHealth = tap('/workforce/health');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: name) else name,
            if (stands case final words?)
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  const Icon(Signs.alert, size: 20),
                  Expanded(child: Text(words, style: context.type.titleSmall)),
                ],
              ),
            if (keys.isNotEmpty) CountGrid(keys, counts, tap: tap),
            if (keys.isNotEmpty && isNoneYours)
              Text(opsPhone(strings, 'calmForYou'), style: context.type.bodySmall),
            if (stands != null && toHealth != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(opsSay(strings, 'tower.health'), onPressed: toHealth),
              ),
          ],
        );
      },
    ),
  );
}

// ─── The first of what needs somebody, read out ───

/// The rows behind the numbers, a few of each: the reader sees what it is without opening a list.
class _ReadOut extends StatelessWidget {
  const _ReadOut(
    this.keys, {
    required this.counts,
    required this.answer,
    required this.ops,
    required this.tap,
  });

  final List<String> keys;
  final Json counts;
  final Json answer;
  final OpsRepository ops;
  final Tap tap;

  /// A list that does not come leaves the others where they are. Its number stands above all the same.
  Future<List<(String, Json)>> _told() async {
    ApiException? failed;
    final told = await Future.wait([
      for (final key in keys)
        () async {
          try {
            return (key, await ops.behind(key, most: _ofEach));
          } on ApiException catch (cause) {
            failed = cause;

            return null;
          }
        }(),
    ]);
    final came = [...told.nonNulls];
    if (failed case final cause? when came.isEmpty) throw cause;

    return came;
  }

  /// So many before somebody asks for the others.
  static const _inView = 4;

  /// Numbers no other piece of the page says: a few of theirs are read out, and the number opens all of them.
  static const _saidHereAlone = ['projects.to_decide', 'schedules.proposed'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final own = [
      for (final key in _saidHereAlone)
        if (keys.contains(key)) key,
    ];

    return AsyncSection<List<(String, Json)>>(
      key: ValueKey('$keys'),
      title: opsPhone(strings, 'needs'),
      beside: answer,
      load: _told,
      builder: (context, told) {
        final seen = <String>{};
        final rows = [
          for (final (key, list) in told)
            for (final row in rowsOf(list['data']).take(_ofEach))
              // What is late and stuck is one thing to do.
              if (!_isClosed(key, row) && seen.add('${key.split('.').first} ${row['id']}'))
                NeedRow(key, row, asOf: mapOf(list['meta'])['as_of'], tap: tap),
        ];

        return rows.isEmpty && own.isEmpty
            ? const SizedBox.shrink()
            : RowPanel(
                title: opsPhone(strings, 'needs'),
                // A few of each are read out: where there are more, that is said, or these would be taken for all.
                about: keys.any((key) => (countIn(counts, key) ?? 0) > _ofEach)
                    ? opsPhone(strings, 'first')
                    : null,
                foot: own.isEmpty ? null : CountGrid(own, counts, tap: tap),
                children: [if (rows.isNotEmpty) ShortList(rows, first: _inView)],
              );
      },
    );
  }
}

// ─── What else is so, and what the page rests on ───

/// Group by group, each with the number it is about; the others open under it. What nobody counts is named and never told
/// as nought.
class _AsItRuns extends StatelessWidget {
  const _AsItRuns(this.now, this.counts, {required this.tap});

  final Json now;
  final Json counts;
  final Tap tap;

  /// What the first pieces say is not said again.
  static const _told = {
    'work.open',
    'work.running',
    'work.queued',
    'work.waiting',
    'work.in_review',
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final cost = mapOrNull(now['cost_today']);

    return RowPanel(
      title: opsSay(strings, 'tower.now'),
      children: [
        for (final group in howItRuns.keys)
          if (mapOrNull(counts[group]) != null) ..._group(context, strings, group),
        for (final one in rowsOf(now['not_counted']))
          EntryRow(
            name: opsSay(strings, 'counts.groups.${one['group']}'),
            about: saidIn(strings, one['why']) ?? strings('strategy.parts.notKnown'),
          ),
        FoldRow(
          name: opsSay(strings, 'tower.rests'),
          about: cost == null ? null : opsSay(strings, 'tower.cost'),
          figure: cost == null
              ? null
              : MoneyText(
                  cost['total'],
                  currency: '${cost['currency'] ?? 'USD'}',
                  decimals: digitsFor([cost['total']]),
                ),
          within: (context) => _RestsOn(now, tap: tap),
        ),
      ],
    );
  }

  List<Widget> _group(BuildContext context, Strings strings, String group) {
    final keys = [
      for (final name in howItRuns[group]!)
        if (!_told.contains('$group.$name')) '$group.$name',
      if (group == 'projects') 'projects.finished_today',
    ];
    final first = keys.first;
    final (figure, rest) = (
      countIn(counts, first),
      [
        for (final key in keys.skip(1))
          if ((countIn(counts, key) ?? 0) > 0) key,
      ],
    );
    // Of the work only what is urgent is left to say, and nothing where none is.
    if (group == 'work' && (figure ?? 0) == 0 && rest.isEmpty) return const [];
    final name = opsSay(strings, 'counts.groups.$group');
    final about = figure == null
        ? '${countName(strings, first)}: ${strings('strategy.parts.notKnown')}'
        : asALine(countWords(strings, first, figure));
    final own = figure == null ? null : Text('$figure', style: FigureSize.row.style(context));

    return [
      if (rest.isEmpty)
        EntryRow(
          name: name,
          about: about,
          figure: own,
          onTap: figure == null ? null : tap(listOfCount(first)),
        )
      else
        FoldRow(
          name: name,
          about: about,
          figure: own,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final key in [first, ...rest]) CountLine(key, countIn(counts, key), tap: tap),
              QuietLine(opsPhone(strings, 'noughts')),
            ],
          ),
        ),
    ];
  }
}

// ─── What the tower rests on ───

class _RestsOn extends StatelessWidget {
  const _RestsOn(this.now, {required this.tap});

  final Json now;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => opsSay(strings, 'tower.$key', args);
    final books = mapOf(now['books_read']);
    final cost = mapOrNull(now['cost_today']);
    final unmeasured = (cost?['unmeasured'] as num? ?? 0).toInt();
    // Only what this reader may turn is told, so that nothing of it is said to anybody else.
    final switches = [
      for (final one in rowsOf(now['switches']))
        if ('${one['what']}'.startsWith('research')) one,
    ];
    final off = [
      for (final one in switches)
        if (one['on'] != true) isolated(saidIn(strings, one['name']) ?? t('research')),
    ];
    final parts = ['actual', 'estimated', 'held', 'total'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FactRow(
          t('books'),
          value: books['oldest'] == null
              ? saidIn(strings, books['why']) ?? strings('strategy.parts.notKnown')
              : t('oldest', {'when': momentOf(context, books['oldest'])}),
          quiet: books['oldest'] == null,
        ),
        FactRow(t('models'), value: modelSays(strings, mapOf(now['models']))),
        if (switches.isNotEmpty)
          FactRow(
            t('research'),
            value: off.isEmpty
                ? t('researchOn')
                : t('researchOff', {'names': formatsOf(context).list(off)}),
          ),
        if (cost != null) ...[
          const Divider(),
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: ProseText(t('cost'), style: Theme.of(context).textTheme.titleSmall),
          ),
          SpentParts(
            {...cost, 'charged': cost['actual']},
            currency: '${cost['currency'] ?? 'USD'}',
            // A day can cost less than a cent, and that is not nothing.
            decimals: digitsFor([for (final part in parts) cost[part]]),
          ),
          if (unmeasured > 0)
            WarnLine(strings.plural('workforce.ops.tower.unmeasured', unmeasured)),
          if (tap('/workforce/costs') case final open?)
            LinkLine(strings('workforce.cost.pages.cost'), open),
        ],
        if (tap('/workforce/health') case final open?) LinkLine(t('health'), open),
      ],
    );
  }
}
