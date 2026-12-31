/// The list behind one number of the tower, asked for by the same query: it has as many lines as the number said. The number
/// leads, and with it whoever holds some of what it counted, with a disc for each; pressed, the list shows theirs alone.
/// Where nobody holds any, the days it has lain since are drawn instead. What nearly every line says is said once under it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/office_time.dart';
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/record.dart' show RecordSection;
import '../../strategy/parts/said.dart' show sentenceOf;
import '../gov/approvals_screen.dart' show RequestRow;
import '../parts/asking.dart' show QuietLine;
import '../parts/faced_row.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../parts/work.dart' show OrderRow;
import '../workforce_page.dart';
import 'ops_drawings.dart' show WaitsSince;
import 'ops_parts.dart';
import 'ops_words.dart';

class CountScreen extends StatelessWidget {
  const CountScreen(this.count, {super.key, required this.auth, required this.filters});

  /// `work.stuck`, as the address names it.
  final String count;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final group = count.split('.').first;
    final isKnown = isACount(strings, count);

    return WorkforcePage(
      page: 'workforce.tower.count',
      title: isKnown
          ? '${opsSay(strings, 'counts.groups.$group')}: ${opsSay(strings, 'counts.$count')}'
          : null,
      auth: auth,
      filters: filters,
      hasSides: true,
      regions: (context, office) => [
        _Rows(
          count,
          ops: opsOf(office, filters),
          tap: tapFrom(context, office, auth: auth, filters: filters),
        ),
      ],
    );
  }
}

class _Rows extends StatefulWidget {
  const _Rows(this.count, {required this.ops, required this.tap});

  final String count;
  final OpsRepository ops;
  final Tap tap;

  @override
  State<_Rows> createState() => _RowsState();
}

class _RowsState extends State<_Rows> {
  /// So many pages are here. A refresh asks for each of them again.
  int _pages = 1;
  bool _isAsking = false;

  Future<Json> _load() async {
    final told = await Future.wait([
      for (var page = 1; page <= _pages; page++) widget.ops.behind(widget.count, page: page),
    ]);
    // What moved from one page to the next while they were asked for is one line and not two.
    final seen = <Object?>{};

    return {
      ...told.first,
      'data': [
        for (final page in told)
          for (final row in rowsOf(page['data']))
            if (seen.add(row['id'])) row,
      ],
    };
  }

  Future<void> _more(BuildContext within) async {
    setState(() {
      _pages++;
      _isAsking = true;
    });
    await within.findAncestorStateOfType<AsyncSectionState<Json?>>()?.refresh();
    if (mounted) setState(() => _isAsking = false);
  }

  /// Whose lines alone are shown.
  String? _with;

  @override
  Widget build(BuildContext context) => RecordSection(
    missing: opsSay(Strings.of(context), 'list.notThere'),
    load: _load,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final (rows, meta) = (rowsOf(answer['data']), mapOf(answer['meta']));
      final kind = '${meta['kind']}';
      final total = (meta['total'] as num? ?? 0).toInt();
      final hasMore = rows.length < total && _pages < ((meta['pages'] as num?) ?? 1);
      // While some are not here yet nobody can be said to hold so many.
      final holders = hasMore ? const <_Holder>[] : _holdersOf(strings, rows, kind);
      final chosen = holders.where((one) => one.key == _with).firstOrNull;
      final shown = chosen == null
          ? rows
          : [
              for (final row in rows)
                if (_heldBy(row, kind) == chosen.key) row,
            ];

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          OldNote(answer),
          Sides([
            _Counted(
              widget.count,
              total: total,
              asOf: meta['as_of'],
              holders: holders,
              since: hasMore ? const [] : [for (final row in rows) ?_since(row, kind)],
              chosen: chosen?.key,
              onChoose: (key) => setState(() => _with = _with == key ? null : key),
            ),
            if (rows.isEmpty)
              Tile(
                child: Blank(
                  room: Room.row,
                  sign: Signs.check,
                  title: opsSay(strings, 'list.none'),
                ),
              )
            else
              Aside(
                RowPanel(
                  title: chosen?.name,
                  beside: chosen == null
                      ? null
                      : RoundAct(
                          Signs.close,
                          says: strings('workforce.phone.ops.allOfThem'),
                          onPressed: () => setState(() => _with = null),
                        ),
                  foot: _foot(context, strings, rows, kind, hasMore: hasMore),
                  children: _lines(context, strings, shown, rows, kind, meta['as_of']),
                ),
              ),
          ]),
        ],
      );
    },
  );

  static Object? _stateIn(Json row, String kind) => switch (kind) {
    'work' => row['stage'],
    'approvals' => row['status'],
    _ => row['state'],
  };

  static StateOf? _stateOf(String kind) => switch (kind) {
    'work' => StateOf.order,
    'approvals' => StateOf.approval,
    'quality' => StateOf.look,
    'projects' => StateOf.project,
    _ => null,
  };

  static Object? _since(Json row, String kind) => switch (kind) {
    'work' => row['since'],
    'approvals' => row['asked_at'],
    'quality' || 'projects' => row['at'],
    _ => null,
  };

  /// The id of whoever asked for nearly all of them.
  static Object? _askerOf(List<Json> rows) =>
      usualOf([for (final row in rows) mapOf(row['asked_by'])['id']]);

  List<Widget> _lines(
    BuildContext context,
    Strings strings,
    List<Json> shown,
    List<Json> all,
    String kind,
    Object? asOf,
  ) {
    final usual = usualOf([for (final row in all) _stateIn(row, kind)]);
    final why = usualOf([for (final row in all) sentenceOf(strings, row['why'])]);

    return [
      for (final row in shown)
        CountedRow(
          kind,
          row,
          asOf: asOf,
          tap: widget.tap,
          usualState: usual,
          usualWhy: why,
          usualAsker: _askerOf(all),
          usualTime: kind == 'schedules' ? usualTimeOf(context, all) : null,
        ),
    ];
  }

  Widget? _foot(
    BuildContext context,
    Strings strings,
    List<Json> rows,
    String kind, {
    required bool hasMore,
  }) {
    final state = usualOf([for (final row in rows) _stateIn(row, kind)]);
    final said = [
      if (_stateOf(kind) case final of? when state != null) stateWord(strings, of, state),
      ?usualOf([for (final row in rows) sentenceOf(strings, row['why'])]),
      if (_askerOf(rows) case final id?)
        Somebody.from(rows.firstWhere((row) => mapOf(row['asked_by'])['id'] == id)['asked_by'])
            ?.name(strings),
      if (kind == 'schedules')
        if (usualTimeOf(context, rows) case final time) ...[?time.day, ?time.cameTo, ?time.inARow],
    ];
    if (said.isEmpty && !hasMore) return null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (hasMore && _isAsking)
          const Padding(
            padding: EdgeInsets.all(Space.three),
            child: Center(child: PressedMark()),
          )
        else if (hasMore)
          Builder(
            builder: (within) =>
                Act(strings('app.more'), isWide: true, onPressed: () => _more(within)),
          ),
        UsualLine(said),
        const SizedBox(height: Space.one),
      ],
    );
  }
}

// ─── Who holds how many ───

typedef _Holder = ({String key, String name, List<Somebody> faces, int count});

/// Whose a row is: whoever has it, or for an employee its department.
String? _heldBy(Json row, String kind) => switch (kind) {
  'employees' => 'of ${mapOf(row['department'])['id']}',
  'work' || 'schedules' => 'with ${mapOf(row['who'])['id']}',
  _ => null,
};

/// Whoever has most first. Nothing where the rows name nobody, or where they all lie with one.
List<_Holder> _holdersOf(Strings strings, List<Json> rows, String kind) {
  final by = <String, List<Json>>{};
  for (final row in rows) {
    if (_heldBy(row, kind) case final key?) (by[key] ??= []).add(row);
  }
  if (by.length < 2) return const [];

  return [
    for (final MapEntry(:key, value: its) in by.entries)
      (
        key: key,
        name: switch (kind == 'employees'
            ? inLanguage(
                strings,
                mapOf(its.first['department'])['name'],
                mapOf(its.first['department'])['name_ar'],
              )
            : Somebody.from(its.first['who'])?.name(strings)) {
          final name? when name.isNotEmpty => isolated(name),
          _ => strings('workforce.parts.nobody'),
        },
        faces: kind == 'employees'
            ? [for (final one in its) ?Somebody.from(one)]
            : [?Somebody.from(its.first['who'])],
        count: its.length,
      ),
  ]..sort((one, other) => other.count.compareTo(one.count));
}

// ─── What leads: the number and with whom it lies ───

class _Counted extends StatelessWidget {
  const _Counted(
    this.count, {
    required this.total,
    required this.asOf,
    required this.holders,
    required this.since,
    required this.chosen,
    required this.onChoose,
  });

  final String count;
  final int total;
  final Object? asOf;
  final List<_Holder> holders;
  final List<Object> since;
  final String? chosen;
  final void Function(String key) onChoose;

  static HueStep Function(Spectrum hues) _hue(String count) => switch (toneOfCount(count)) {
    Signal.danger => (hues) => hues.coral,
    Signal.warning => (hues) => hues.amber,
    _ => count.startsWith('employees') ? (hues) => hues.orchid : (hues) => hues.sky,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hue = _hue(count);
    final days = [for (final one in since) ?DateTime.tryParse('$one')]..sort();
    final now = DateTime.tryParse('${asOf ?? ''}');

    return Tile(
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Figure(counted(total), kind: MetricKind.count, size: FigureSize.lead),
            if (isACount(strings, count))
              Text(
                opsSay(strings, 'how.$count'),
                style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
              ),
            if (holders.isNotEmpty)
              _Holders(holders, hue: hue, chosen: chosen, onChoose: onChoose)
            else if (days.length > 1 && now != null && now.difference(days.first).inDays > 0)
              WaitsSince(
                days,
                now: now,
                starts: dayOf(
                  context,
                  OfficeTime.of(context).there(days.first).toIso8601String().substring(0, 10),
                ),
                hue: hue(context.hues),
              ),
            Text(
              opsPhone(strings, 'countedAt', {'when': momentOf(context, asOf)}),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
          ],
        ),
      ),
    );
  }
}

/// A face each, with a disc for every one they hold, or a department with the faces of its own.
class _Holders extends StatelessWidget {
  const _Holders(this.holders, {required this.hue, required this.chosen, required this.onChoose});

  final List<_Holder> holders;
  final HueStep Function(Spectrum hues) hue;
  final String? chosen;
  final void Function(String key) onChoose;

  static const double _face = 44;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final areDepartments = holders.any((one) => one.faces.length > 1);
      final least = MediaQuery.textScalerOf(context).scale(areDepartments ? 140 : 76);
      final across = (room.maxWidth / least).floor().clamp(1, areDepartments ? 3 : 6);
      final wide = (room.maxWidth - (across - 1) * Space.two) / across;

      return Wrap(
        spacing: Space.two,
        runSpacing: Space.three,
        children: [
          for (final one in holders) SizedBox(width: wide, child: _one(context, one, wide)),
        ],
      );
    },
  );

  Widget _one(BuildContext context, _Holder one, double wide) {
    final isChosen = one.key == chosen;
    final isBack = chosen != null && !isChosen;
    final tone = hue(context.hues);

    return Semantics(
      button: true,
      selected: isChosen,
      label: '${one.name}: ${one.count}',
      onTap: () => onChoose(one.key),
      excludeSemantics: true,
      child: InkWell(
        onTap: () => onChoose(one.key),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: DecoratedBox(
          decoration: BoxDecoration(
            color: isChosen ? context.shades.up : null,
            borderRadius: BorderRadius.circular(Corner.inner),
          ),
          child: Padding(
            padding: const EdgeInsets.all(Space.one),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: [
                Opacity(
                  opacity: isBack ? 0.45 : 1,
                  child: SizedBox(
                    height: _face,
                    child: Stack(
                      clipBehavior: Clip.none,
                      children: [
                        for (final (at, face) in one.faces.take(4).indexed)
                          PositionedDirectional(
                            start: at * _face * 0.62,
                            child: WhoFace(face, size: _face, isMarked: false),
                          ),
                      ],
                    ),
                  ),
                ),
                Wrap(
                  spacing: 3,
                  runSpacing: 3,
                  children: [
                    for (var n = 0; n < one.count; n++)
                      Container(
                        width: 8,
                        height: 8,
                        decoration: BoxDecoration(
                          color: isBack ? context.shades.edge : tone.hue,
                          shape: BoxShape.circle,
                        ),
                      ),
                  ],
                ),
                Text(
                  one.name,
                  maxLines: 2,
                  style: context.type.bodySmall?.copyWith(
                    color: isBack ? context.shades.text3 : context.shades.text,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// One of the things a number counted, drawn as its own lists draw it.
class CountedRow extends StatelessWidget {
  const CountedRow(
    this.kind,
    this.row, {
    super.key,
    required this.asOf,
    required this.tap,
    this.usualState,
    this.usualTime,
    this.usualWhy,
    this.usualAsker,
  });

  /// `work`, `employees`, `schedules`, `approvals`, `quality` or `projects`.
  final String kind;
  final Json row;
  final Object? asOf;
  final Tap tap;

  /// What nearly all of them say, which the list tells once.
  final Object? usualState;
  final LastTime? usualTime;
  final String? usualWhy;
  final Object? usualAsker;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final others = rowsOf(row['others']);

    switch (kind) {
      case 'work':
        return OrderRow(
          // Work that is not for this reader is counted and not named.
          row['title'] == null ? {...row, 'title': opsSay(strings, 'list.closed')} : row,
          tap: (link) => row['title'] == null ? null : tap(link),
          usualStage: usualState,
          usualWhy: usualWhy,
          since: row['since'] == null
              ? null
              : sinceSaid(context, row['since'], asOf, isAfter: true) ??
                    opsSay(strings, 'list.since', {
                      'when': formatsOf(context).momentInList(row['since'] as String?),
                    }),
          children: [
            if (others.isNotEmpty)
              QuietLine(
                opsSay(strings, 'list.others', {
                  'names': formatsOf(context).list([
                    for (final other in others) isolated(Somebody.from(other)?.name(strings) ?? ''),
                  ]),
                }),
              ),
          ],
        );
      case 'employees':
        final who = Somebody.from(row);
        return FacedRow(
          name: who == null ? strings('workforce.parts.nobody') : isolated(who.name(strings)),
          who: who,
          lines: [
            if (who != null) together(strings, [who.title(strings), who.department(strings)]),
          ],
          onTap: tap('/workforce/employees/${row['id']}'),
        );
      case 'schedules':
        return ScheduleRow(row, tap: tap, usual: usualTime);
      case 'approvals':
        return RequestRow(
          row,
          onOpen: tap('/workforce/approvals/${row['id']}'),
          usualStatus: usualState,
          usualAsker: usualAsker,
        );
      default:
        final title = saidIn(strings, row['title']);
        return FacedRow(
          name: title == null ? opsSay(strings, 'list.closedLook') : isolated(title),
          sign: kind == 'quality' ? Signs.checked : Signs.layers,
          states: [
            if (row['state'] != usualState)
              StateMark(kind == 'quality' ? StateOf.look : StateOf.project, row['state']),
          ],
          lines: [
            if (row['at'] != null)
              kind == 'projects'
                  ? momentOf(context, row['at'])
                  : sinceSaid(context, row['at'], asOf),
          ],
          onTap: title == null ? null : tap(row['to'] as String?),
        );
    }
  }
}
