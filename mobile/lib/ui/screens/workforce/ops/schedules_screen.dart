/// What comes again by itself in an office. The hours of its day lead, with whoever has something then; what was missed and
/// what waits to be turned on follow, then the schedules by how often they come. The days ahead and the events that were
/// heard of are its other two parts.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/last_answers.dart';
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
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../academy/led_list.dart' show LedPair;
import '../closed_office.dart' show listOfActs;
import '../memory/memory_words.dart' show WarnLine;
import '../parts/asking.dart' show QuietLine;
import '../parts/faced_row.dart' show FacedRow, usualOf;
import '../parts/foot.dart';
import '../parts/said_mark.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import '../parts/who.dart';
import '../workforce_page.dart';
import 'coming_days.dart';
import 'heard_of.dart';
import 'hours_of_day.dart';
import 'ops_parts.dart';
import 'ops_words.dart';
import 'schedule_acts.dart';
import 'set_schedule.dart';

class SchedulesScreen extends StatefulWidget {
  const SchedulesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `show` (`coming`, `heard`) and `state`, as a link named them.
  final Map<String, String> start;

  @override
  State<SchedulesScreen> createState() => _SchedulesScreenState();
}

class _SchedulesScreenState extends State<SchedulesScreen> with ToldOfOne {
  static const _parts = ['list', 'coming', 'heard'];

  final _foot = FootActs();
  late String _part = _parts.contains(widget.start['show']) ? widget.start['show']! : 'list';
  int _days = 7;

  /// The answer the list was drawn from last. It says by which clock, and what the reader may do.
  Json _told = const {};

  @override
  void letGo() {
    _told = const {};
    _isFirst = false;
  }

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.schedules',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      nowOf(office.desk);
      final strings = Strings.of(context);
      final ops = opsOf(office, widget.filters);
      final tap = tapFrom(context, office, auth: widget.auth, filters: widget.filters);

      return [
        CenterTabs(
          tabs: [for (final part in _parts) (part, opsSay(strings, 'schedules.tabs.$part'))],
          value: _part,
          onChanged: (part) => setState(() => _part = part),
        ),
        ...switch (_part) {
          'coming' => [ComingDays(ops, days: _days, onDays: _lookAhead, tap: tap)],
          'heard' => [HeardOf(ops, tap: tap)],
          _ => [
            _list(strings, ops, tap, office.desk),
            // The hours of the office and what would fit it are told where nothing comes by itself yet, or nothing that was
            // asked for, as well.
            if (_told.isNotEmpty && _many == 0) ...[
              OldNote(_told),
              Tile(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    _QuietHours(_told, act: _quiet(strings, ops)),
                    QuietLine(opsSay(strings, 'schedules.gives')),
                  ],
                ),
              ),
            ],
            if (_may.contains('add')) _fits(strings, ops, tap),
          ],
        },
      ];
    },
  );

  void _lookAhead(int days) => setState(() => _days = days);

  /// What may be done about all of them. An answer that is the last one the phone had is read and nothing is done by it.
  Set<String> get _may =>
      LastAnswers.heardAt(_told) == null ? listOfActs(mapOf(_told['meta'])) : const <String>{};

  /// Nothing comes by itself here yet: the page asks for the first one in its middle, and its foot is empty.
  bool _isFirst = false;

  int get _many => (mapOf(_told['meta'])['total'] as num? ?? 0).toInt();

  /// What may be done and the rhythm that would fit stand outside the list, whose answer names them.
  void _heardOf(Json answer) {
    final before = (_may.join(), _many, _told.isEmpty);
    _told = answer;
    if (before != (_may.join(), _many, false)) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) setState(() {});
      });
    }
  }

  PageAct? _quiet(Strings strings, OpsRepository ops) => _may.contains('keep_quiet')
      ? quietAct(strings, ops, mapOrNull(mapOf(_told['meta'])['quiet_hours']))
      : null;

  // ─── All of them ───

  Widget _list(Strings strings, OpsRepository ops, Tap tap, Object desk) {
    String t(String key) => opsSay(strings, 'schedules.$key');
    final mayAdd = _may.contains('add');

    return SaysItsActs(
      _foot,
      acts: [if (mayAdd && !_isFirst) PageAct.taking(t('add'), _add)],
      child: CenterList(
        title: '',
        start: widget.start,
        filters: [
          FormAsk.choice('state', t('state'), [
            for (final state in const ['proposed', 'on', 'stopped', 'ended'])
              (state, t('states.$state'), null),
          ]),
        ],
        ask: (narrowed, page) async {
          final answer = await ops.schedules(narrowed, page);
          if (isStillOf(desk)) {
            _isFirst = narrowed.isEmpty && mapOf(answer['meta'])['total'] == 0;
            _heardOf(answer);
          }

          return answer;
        },
        none: (narrowed, {required isNarrowed}) =>
            isNarrowed ? t('noneOfThese') : '${t('none')} ${t('noneSays')}',
        firstStep: !_isFirst || !mayAdd
            ? null
            : (_) => Builder(
                builder: (context) =>
                    Act(t('add'), kind: ActKind.main, onPressed: () => _add(context)),
              ),
        row: (one) => ScheduleLine(one, tap: tap),
        leads: (context, rows, about) {
          // What leads is drawn of all that is not over. A list that is narrowed is only its rows.
          final isWhole = about.filters.isEmpty;
          // Beside the hours stands all that waits.
          final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
          final missed = isWhole ? [...rows.where(isMissed)] : const <Json>[];
          final proposed = isWhole
              ? [...rows.where((one) => one['state'] == 'proposed')]
              : const <Json>[];
          final coming = comingOf(rows);
          final isNextBeside =
              missed.isEmpty && proposed.isEmpty && (coming.due.isNotEmpty || coming.next != null);
          final often = switch ({for (final one in rows.where(isMissed)) one['missed_in_a_row']}) {
            final all when all.length == 1 => (all.first as num?)?.toInt(),
            _ => null,
          };
          final why = usualOf([for (final one in rows.where(isMissed)) _whyOf(strings, one)]);

          Widget lead(Cuts? grip) => _OverTheDay(
            rows,
            told: _told,
            coming: isNextBeside ? null : coming,
            quiet: _quiet(strings, ops),
            grip: grip,
            tap: tap,
          );
          Widget toTurnOn(Cuts? grip) =>
              _ToTurnOn(proposed, acts: (one) => _turnsOn(strings, ops, one), tap: tap, grip: grip);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              OldNote(_told),
              if (isWhole)
                if (missed.isNotEmpty)
                  LedPair(
                    isBeside: true,
                    above: lead,
                    below: (grip) => isWide && proposed.isNotEmpty
                        ? Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            spacing: Space.two,
                            children: [
                              _Missed(missed, tap: tap),
                              toTurnOn(null),
                            ],
                          )
                        : _Missed(missed, tap: tap, grip: grip),
                  )
                else if (proposed.isNotEmpty)
                  LedPair(isBeside: true, above: lead, below: toTurnOn)
                else if (isNextBeside)
                  LedPair(
                    isBeside: true,
                    above: lead,
                    below: (grip) => _NextOnes(rows, coming: coming, tap: tap, grip: grip),
                  )
                else
                  lead(null),
              if (missed.isNotEmpty && proposed.isNotEmpty && !isWide) toTurnOn(null),
              about.line(isCounted: rows.length < (about.meta['total'] as num? ?? 0)),
              for (final every in const ['day', 'workday', 'week', 'month', 'quarter'])
                if ([...rows.where((one) => one['every'] == every)] case final some
                    when some.isNotEmpty)
                  _HowOften(
                    every,
                    some,
                    tap: tap,
                    why: why,
                    often: often,
                    isWhyTold: missed.isNotEmpty,
                  ),
              // One whose rhythm this app has no word for is not left out.
              if ([
                    ...rows.where(
                      (one) => !const {
                        'day',
                        'workday',
                        'week',
                        'month',
                        'quarter',
                      }.contains(one['every']),
                    ),
                  ]
                  case final others when others.isNotEmpty)
                _HowOften(
                  null,
                  others,
                  tap: tap,
                  why: why,
                  often: often,
                  isWhyTold: missed.isNotEmpty,
                ),
              QuietLine(t('gives')),
            ],
          );
        },
      ),
    );
  }

  Future<void> _add(BuildContext page) =>
      setSchedule(page, auth: widget.auth, filters: widget.filters);

  /// Turning one on, as its own page asks for it.
  List<PageAct> _turnsOn(Strings strings, OpsRepository ops, Json one) => [
    if (LastAnswers.heardAt(_told) == null && listOfActs(one).contains('turn_on'))
      ...scheduleActs(strings, ops, one, now: () => one, change: (_) async {}).take(1),
  ];

  // ─── What would fit ───

  Widget _fits(Strings strings, OpsRepository ops, Tap tap) {
    String t(String key) => opsSay(strings, 'fits.$key');

    return AsyncSection<List<Json>>(
      called: t('title'),
      load: ops.fits,
      builder: (context, fits) => fits.isEmpty
          ? const SizedBox.shrink()
          : RowPanel(
              children: [
                FoldRow(
                  name: t('title'),
                  about: t('says'),
                  isOpen: _many < 4,
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      // Those that can be taken first, then what stands already or cannot be.
                      for (final one in [
                        ...fits.where(_isFree),
                        ...fits.where((one) => !_isFree(one)),
                      ])
                        _Fit(
                          one,
                          clock: mapOf(_told['meta'])['clock'],
                          tap: tap,
                          onTake: _isFree(one)
                              ? () => setSchedule(
                                  context,
                                  auth: widget.auth,
                                  filters: widget.filters,
                                  fit: one,
                                )
                              : null,
                        ),
                    ],
                  ),
                ),
              ],
            ),
    );
  }

  static bool _isFree(Json fit) => fit['stands'] == null && fit['why_not'] == null;
}

/// Why the last time of a schedule came to what it did.
String? _whyOf(Strings strings, Json one) => saidIn(strings, mapOf(one['last'])['why']);

/// The hours of the day with whoever has something then, under the hour that comes next, and when nothing begins.
class _OverTheDay extends StatelessWidget {
  const _OverTheDay(
    this.schedules, {
    required this.told,
    required this.tap,
    this.coming,
    this.quiet,
    this.grip,
  });

  final List<Json> schedules;
  final Json told;
  final Tap tap;

  /// Null where the piece beside it tells what comes next.
  final ({List<Json> due, Json? next})? coming;
  final PageAct? quiet;
  final Cuts? grip;

  /// Who has something at one hour, over the page: a row leads to the schedule.
  void _tellHour(BuildContext page, String hour, List<Json> some) {
    final strings = Strings.of(page);
    final last = usualOf([for (final one in some) ScheduleLine.lastDayOf(one)]);
    final why = usualOf([for (final one in some.where(isMissed)) _whyOf(strings, one)]);

    openSheet<void>(
      page,
      title: isolated(hour),
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in some)
            ScheduleLine(
              one,
              isWhole: true,
              toldLast: last,
              toldWhy: why,
              tap: (link) => switch (tap(link)) {
                final go? => () {
                  Navigator.of(sheet).pop();
                  go();
                },
                null => null,
              },
            ),
        ],
      ),
      // What most of them share is said once.
      about: [
        if (last != null)
          '${opsSay(strings, 'schedules.last')}: ${isolated(formatsOf(page).dateShort(last))}',
        ?why,
      ].join(strings.isArabic ? '، ' : '. '),
    );
  }

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: opsSay(Strings.of(context), 'schedules.overDay'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key, [Map<String, Object?>? args]) =>
            opsSay(strings, 'schedules.$key', args);
        final due = coming?.due.firstOrNull;
        final next = coming?.next;
        final first = due ?? next;
        final key = ApartKey(schedules);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (first != null)
              Wrap(
                alignment: WrapAlignment.spaceBetween,
                crossAxisAlignment: WrapCrossAlignment.end,
                spacing: Space.four,
                runSpacing: Space.two,
                children: [
                  HourThatComes(
                    first,
                    says: due == null ? t('next') : opsSay(strings, 'health.due'),
                    ink: due == null ? null : context.hues.amber.ink,
                  ),
                  if (due != null && next != null)
                    HourThatComes(next, says: t('next'), size: FigureSize.high),
                ],
              ),
            Padding(
              padding: const EdgeInsets.only(top: Space.one),
              child: HoursOfDay(schedules, onHour: (hour, some) => _tellHour(context, hour, some)),
            ),
            _QuietHours(told, act: quiet),
            if (grip case final cut?) AboveGrip(cut, child: key) else key,
          ],
        );
      },
    ),
  );
}

/// When nothing may begin by itself, by which clock, and the act that changes it. It holds with no schedule at all as well.
class _QuietHours extends StatelessWidget {
  const _QuietHours(this.told, {required this.act});

  final Json told;
  final PageAct? act;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => opsSay(strings, 'schedules.$key', args);
    final meta = mapOf(told['meta']);
    final hours = mapOrNull(meta['quiet_hours']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(
          [
            hours == null
                ? t('noQuiet')
                : t('quiet', {
                    for (final end in const ['from', 'until']) end: isolated('${hours[end]}'),
                  }),
            t('clock', {'clock': clockName(strings, meta['clock'])}),
            if (meta.containsKey('off_days') && meta['off_days'] == null) t('noWeekend'),
          ].join(' '),
          style: context.type.bodySmall,
        ),
        if (act case final quiet?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink(
              quiet.label,
              sign: Signs.clock,
              onPressed: () => quiet.form?.call(context),
            ),
          ),
      ],
    );
  }
}

/// The schedules whose last time was missed: how many, why, said once for all that share it, and the way to how the work
/// runs.
class _Missed extends StatelessWidget {
  const _Missed(this.missed, {required this.tap, this.grip});

  final List<Json> missed;
  final Tap tap;
  final Cuts? grip;

  /// Above this many the rows under it name them, each with its mark.
  static const _most = 3;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.coral,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final reasons = <String, List<Json>>{};
        for (final one in missed) {
          (reasons[_whyOf(strings, one) ?? ''] ??= []).add(one);
        }
        final toHealth = tap('/workforce/health');
        final title = Headline(opsSay(strings, 'schedules.missedTitle'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: title) else title,
            Text('${missed.length}', style: FigureSize.lead.style(context)),
            for (final MapEntry(key: why, value: some) in reasons.entries) ...[
              if (why.isNotEmpty) ProseText(why, style: context.type.bodyMedium),
              if ({for (final one in some) one['missed_in_a_row']} case final times
                  when times.length == 1)
                if (times.first case final num often when often > 1)
                  Text(
                    strings.plural('workforce.ops.schedules.missedInARow', often.toInt()),
                    style: context.type.titleSmall,
                  ),
              if (some.length <= _most)
                for (final one in some)
                  EntryRow(
                    name: scheduleCalled(strings, one),
                    goesOn: true,
                    onTap: tap('/workforce/schedules/${one['id']}'),
                  ),
            ],
            if (toHealth != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(opsSay(strings, 'pages.health'), onPressed: toHealth),
              ),
          ],
        );
      },
    ),
  );
}

/// What was proposed and comes only once somebody turns it on: the sentence of the first, whoever would do it, and the act
/// where this reader has it. The others stand under it by name.
class _ToTurnOn extends StatelessWidget {
  const _ToTurnOn(this.proposed, {required this.acts, required this.tap, this.grip});

  final List<Json> proposed;
  final List<PageAct> Function(Json one) acts;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final first = proposed.where((one) => acts(one).isNotEmpty).firstOrNull ?? proposed.first;
    final act = acts(first).firstOrNull;

    return Tile(
      rank: act == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);
          final who = Somebody.from(first['who'] ?? first['for']);
          final title = Headline(opsSay(strings, 'schedules.toTurnOn'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip case final cut?) BesideGrip(cut, child: title) else title,
              RowTouch(
                padding: EdgeInsets.zero,
                onTap: tap('/workforce/schedules/${first['id']}'),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.three,
                  children: [
                    if (who != null) WhoFace(who, size: 44, isMarked: false),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        spacing: Space.one,
                        children: [
                          NameText(scheduleCalled(strings, first), style: context.type.titleLarge),
                          ProseText(rhythmSaid(strings, first), style: context.type.bodyMedium),
                          if (first['proposed_by_the_employee'] == true)
                            Text(
                              opsSay(strings, 'schedules.proposedBy'),
                              style: context.type.bodySmall,
                            ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              if (act != null) ActBar(first: act),
              for (final one in proposed)
                if (one != first)
                  EntryRow(
                    name: scheduleCalled(strings, one),
                    figureText: '${one['at']}',
                    under: daysSaid(strings, one),
                    onTap: tap('/workforce/schedules/${one['id']}'),
                  ),
            ],
          );
        },
      ),
    );
  }
}

/// What begins next where nothing was missed and nothing waits for a hand: the hour as the figure, its day, and the first
/// few that come, each with its own hour where that is another.
class _NextOnes extends StatelessWidget {
  const _NextOnes(this.schedules, {required this.coming, required this.tap, this.grip});

  final List<Json> schedules;
  final ({List<Json> due, Json? next}) coming;
  final Tap tap;
  final Cuts? grip;

  static const _most = 4;

  @override
  Widget build(BuildContext context) {
    final isDue = coming.due.isNotEmpty;
    final first = coming.due.firstOrNull ?? coming.next!;

    return Tile(
      block: (hues) => isDue ? hues.amber : hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);
          final some = [
            for (final one in schedules)
              if ('${one['next_there'] ?? ''}'.compareTo('${first['next_there']}') >= 0) one,
          ]..sort((one, other) => '${one['next_there']}'.compareTo('${other['next_there']}'));
          String? whenOf(Json one) {
            final [there, before] = ['${one['next_there']}', '${first['next_there']}'];
            if (there == before) return null;
            final hour = isolated(there.substring(11, 16));

            return there.substring(0, 10) == before.substring(0, 10)
                ? hour
                : '${nextDaySaid(context, there)} $hour';
          }

          final figure = HourThatComes(
            first,
            says: isDue ? opsSay(strings, 'health.due') : opsSay(strings, 'schedules.next'),
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              if (grip case final cut?) BesideGrip(cut, child: figure) else figure,
              for (final one in some.take(_most))
                EntryRow(
                  name: scheduleCalled(strings, one),
                  about: together(strings, [
                    isolated(Somebody.from(one['who'] ?? one['for'])?.name(strings) ?? ''),
                    ?whenOf(one),
                  ]),
                  lead: switch (Somebody.from(one['who'] ?? one['for'])) {
                    final who? => WhoFace(who, size: 36, isMarked: false),
                    null => const SignMark(Signs.calendar),
                  },
                  onTap: tap('/workforce/schedules/${one['id']}'),
                ),
            ],
          );
        },
      ),
    );
  }
}

/// Those that come as often as each other. What nearly all of them share, the day they come next and the day they last
/// came, is said once over them.
class _HowOften extends StatelessWidget {
  const _HowOften(
    this.every,
    this.some, {
    required this.tap,
    required this.isWhyTold,
    this.why,
    this.often,
  });

  final String? every;
  final List<Json> some;
  final Tap tap;

  /// Why most of what was missed was missed, and whether a piece over the rows says so. Otherwise their foot does.
  final String? why;

  /// How often in a row, where that is the same for all of them.
  final int? often;
  final bool isWhyTold;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final next = usualOf([for (final one in some) ScheduleLine.nextDayOf(one)]);
    final last = usualOf([for (final one in some) ScheduleLine.lastDayOf(one)]);
    // What came late or was left out has its reason under the rows as well, where they share it.
    final came = [
      for (final one in some)
        if (!isMissed(one) && _whyOf(strings, one) != null) one,
    ];
    final whyCame = usualOf([for (final one in came) _whyOf(strings, one)]);
    final feet = [
      if (!isWhyTold &&
          some.any((one) => isMissed(one) && why != null && _whyOf(strings, one) == why))
        [
          why!,
          if (often case final times? when times > 1)
            strings.plural('workforce.ops.schedules.missedInARow', times),
        ].join(' '),
      if (whyCame != null)
        '${formatsOf(context).list({for (final one in came)
          if (_whyOf(strings, one) == whyCame) stateWord(strings, StateOf.turn, mapOf(one['last'])['came_to'])}.toList())}: $whyCame',
    ];

    return RowPanel(
      title: every == null
          ? opsSay(strings, 'schedules.tabs.list')
          : opsSay(strings, 'form.rhythm.$every'),
      about: together(strings, [
        if (next != null) '${opsSay(strings, 'schedules.next')}: ${nextDaySaid(context, next)}',
        if (last != null)
          amidLine(
            '${opsSay(strings, 'schedules.last')}: ${isolated(formatsOf(context).dateShort(last))}',
          ),
      ]).nullIfEmpty,
      foot: feet.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [for (final said in feet) ProseText(said, style: context.type.bodySmall)],
            ),
      children: [
        for (final one in some)
          ScheduleLine(
            one,
            tap: tap,
            toldNext: next,
            toldLast: last,
            toldWhy: why,
            toldCame: whyCame,
            toldOften: often,
          ),
      ],
    );
  }
}

extension on String {
  String? get nullIfEmpty => isEmpty ? null : this;
}

/// One schedule under a heading that says how often it comes: whoever does it, its hour as the figure, and only what sets
/// it apart from those beside it.
class ScheduleLine extends StatelessWidget {
  const ScheduleLine(
    this.one, {
    super.key,
    required this.tap,
    this.toldNext,
    this.toldLast,
    this.toldWhy,
    this.toldCame,
    this.toldOften,
    this.isWhole = false,
  });

  /// A line of `GET schedules`.
  final Json one;
  final Tap tap;

  /// Said once over the rows: the day it comes next, the day it last came, and why most of them were missed.
  final String? toldNext;
  final String? toldLast;
  final String? toldWhy;

  /// Why most of those that came late or were left out did so, where the foot of the rows says it.
  final String? toldCame;

  /// How many times in a row it was missed, where that is said over the rows.
  final int? toldOften;

  /// By itself, with no heading that says how often it comes. Its hour stands over it.
  final bool isWhole;

  static String? nextDayOf(Json one) => switch ('${one['next_there'] ?? ''}') {
    final there when there.length >= 16 => '${there.substring(0, 10)}T00:00',
    _ => null,
  };

  static String? lastDayOf(Json one) => switch (mapOf(one['last'])['slot']) {
    final String slot when slot.isNotEmpty => slot.split('T').first,
    _ => null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => opsSay(strings, 'schedules.$key');
    final who = Somebody.from(one['who'] ?? one['for']);
    final stands = standsAs(one);
    final last = mapOrNull(one['last']);
    final lastDay = lastDayOf(one);
    final next = nextDayOf(one);
    final why = _whyOf(strings, one);
    final often = (one['missed_in_a_row'] as num? ?? 0).toInt();
    final isTold = toldWhy != null && why == toldWhy && isMissed(one);
    final isMark = isTold && lastDay == toldLast && !isWhole;
    Widget atStart(Widget child) =>
        Align(alignment: AlignmentDirectional.centerStart, child: child);

    return FacedRow(
      name: scheduleCalled(strings, one),
      who: who,
      sign: Signs.calendar,
      isQuiet: stands == 'ended',
      onTap: tap('/workforce/schedules/${one['id']}'),
      end: isWhole
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Text(
                  isolated('${one['at']}'),
                  style: FigureSize.row
                      .style(context)
                      .copyWith(color: next == null ? context.shades.text3 : null),
                ),
                if (next != null && next != toldNext)
                  Text(
                    next.startsWith(todayThere(context))
                        ? opsSay(strings, 'day.today')
                        : isolated(formatsOf(context).dateShort(next)),
                    style: context.type.bodySmall,
                  ),
                // Nothing else is to be said of it than what stands over the rows: its mark finds room here.
                if (isMark) StateMark(StateOf.turn, last!['came_to']),
              ],
            ),
      lines: [
        together(strings, [
          if (isWhole || const {'week', 'month', 'quarter'}.contains(one['every']))
            daysSaid(strings, one),
          if (who == null) t('nobody') else isolated(who.name(strings)),
          if (one['does'] == 'day_end') amidLine(opsSay(strings, 'coming.summary')),
          // One piece of work is the usual case and has no word.
          if (one['does'] == 'project') amidLine(opsSay(strings, 'form.comesToA.project')),
        ]),
      ],
      children: [
        if (stands != 'on')
          atStart(StateMark(StateOf.schedule, stands, why: heldBy(strings, one)))
        else if (heldBy(strings, one) case final why?)
          WarnLine(why),
        if (rowsOf(one['ways']).isNotEmpty) WaysOut(one['ways'], tap: tap),
        if (last == null) ...[
          if (stands == 'on') QuietLine(t('never')),
        ] else ...[
          if (lastDay != toldLast)
            QuietLine('${t('last')}: ${isolated(formatsOf(context).dateShort(lastDay))}'),
          if (!isMark)
            atStart(
              StateMark(StateOf.turn, last['came_to'], why: isTold || why == toldCame ? null : why),
            ),
          if ([
                for (final way in rowsOf(last['ways']))
                  if (!rowsOf(one['ways']).any((said) => said['to'] == way['to'])) way,
              ]
              case final ways when ways.isNotEmpty)
            WaysOut(ways, tap: tap),
          if (often > 1 && !(isTold && often == toldOften))
            WarnLine(strings.plural('workforce.ops.schedules.missedInARow', often)),
        ],
      ],
    );
  }
}

/// A rhythm that would suit somebody who works here: what, how often, and the act that takes it. One that stands already
/// leads to it, one that cannot be says why.
class _Fit extends StatelessWidget {
  const _Fit(this.one, {required this.clock, required this.tap, this.onTake});

  final Json one;
  final Object? clock;
  final Tap tap;
  final VoidCallback? onTake;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final stands = one['stands'];

    return FacedRow(
      name: scheduleCalled(strings, one),
      who: Somebody.from(one['who']),
      sign: Signs.calendar,
      onTap: stands == null ? null : tap('/workforce/schedules/$stands'),
      lines: [
        saidIn(strings, one['why_not']) ?? rhythmSaid(strings, {...one, 'clock': clock}),
      ],
      states: [
        if (stands != null) SaidMark(opsSay(strings, 'fits.stands'), Signal.positive, Signs.check),
      ],
      children: [
        if (onTake != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(opsSay(strings, 'fits.take'), onPressed: onTake),
          ),
      ],
    );
  }
}
