/// What comes again by itself in an office: every schedule as a sentence, the days ahead with those on which nothing
/// comes, and what was heard of. A rhythm that would fit is offered with what stands there already.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/last_answers.dart';
import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/kit.dart' show RowSides;
import '../../../kit/signs.dart';
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart' show momentInRow;
import '../parts/said_mark.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import '../workforce_page.dart';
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

class _SchedulesScreenState extends State<SchedulesScreen> {
  static const _parts = ['list', 'coming', 'heard'];

  final _foot = FootActs();
  late String _part = _parts.contains(widget.start['show']) ? widget.start['show']! : 'list';
  int _days = 7;

  /// The answer the list was drawn from last. It says by which clock, and what the reader may do.
  Json _told = const {};

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.schedules',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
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
          'coming' => [_coming(strings, ops, tap)],
          'heard' => [_heard(strings, ops, tap)],
          _ => [_list(strings, ops, tap), if (_mayAdd) _fits(strings, ops, tap)],
        },
      ];
    },
  );

  /// What stands over the rows of a card, in line with them.
  static Widget _headed(Widget child) =>
      Padding(padding: const EdgeInsets.fromLTRB(16, 0, 16, 12), child: child);

  // ─── All of them ───

  bool get _mayAdd => listOfActs(mapOf(_told['meta'])).contains('add');

  /// What may be done and the rhythm that would fit stand outside the list, whose answer names them.
  void _heardOf(Json answer) {
    final before = _mayAdd;
    _told = answer;
    if (before != _mayAdd) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) setState(() {});
      });
    }
  }

  Widget _list(Strings strings, OpsRepository ops, Tap tap) {
    String t(String key) => opsSay(strings, 'schedules.$key');

    return CenterList(
      title: t('tabs.list'),
      start: widget.start,
      filters: [
        FormAsk.choice('state', t('state'), [
          for (final state in const ['proposed', 'on', 'stopped', 'ended'])
            (state, t('states.$state'), null),
        ]),
      ],
      ask: (narrowed, page) async {
        final answer = await ops.schedules(narrowed, page);
        _heardOf(answer);

        return answer;
      },
      none: (narrowed, {required isNarrowed}) =>
          isNarrowed ? t('noneOfThese') : '${t('none')} ${t('noneSays')}',
      head: (rows, narrowed) => _headed(_Hours(_told, foot: _foot, ops: ops, add: _add)),
      row: (one) => RowSides(18, child: ScheduleRow(one, tap: tap)),
    );
  }

  Future<void> _add(BuildContext page) =>
      setSchedule(page, auth: widget.auth, filters: widget.filters);

  // ─── What would fit ───

  Widget _fits(Strings strings, OpsRepository ops, Tap tap) {
    String t(String key) => opsSay(strings, 'fits.$key');

    return AsyncSection<List<Json>>(
      title: t('title'),
      load: ops.fits,
      builder: (context, fits) => fits.isEmpty
          ? const SizedBox.shrink()
          : RowsCard(
              title: t('title'),
              note: t('says'),
              rows: [
                for (final one in fits)
                  RowTile(
                    title: scheduleCalled(strings, one),
                    lines: [
                      saidIn(strings, one['why_not']) ??
                          rhythmSaid(strings, {...one, 'clock': mapOf(_told['meta'])['clock']}),
                    ],
                    chips: [
                      if (one['stands'] != null)
                        SaidMark(t('stands'), Signal.positive, Signs.check),
                    ],
                    onTap: one['stands'] == null
                        ? null
                        : tap('/workforce/schedules/${one['stands']}'),
                    children: [
                      if (one['stands'] == null && one['why_not'] == null)
                        LinkLine(
                          t('take'),
                          () => setSchedule(
                            context,
                            auth: widget.auth,
                            filters: widget.filters,
                            fit: one,
                          ),
                        ),
                    ],
                  ),
              ],
            ),
    );
  }

  // ─── The days ahead ───

  Widget _coming(Strings strings, OpsRepository ops, Tap tap) {
    String t(String key) => opsSay(strings, 'coming.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        CenterTabs(
          tabs: [
            for (final days in const [7, 14]) ('$days', t('days.$days')),
          ],
          value: '$_days',
          onChanged: (days) => setState(() => _days = int.parse(days)),
        ),
        AsyncSection<Json>(
          key: ValueKey(_days),
          rows: 7,
          load: () => ops.coming(_days),
          builder: (context, answer) {
            final (times, meta) = (rowsOf(answer['data']), mapOf(answer['meta']));
            final until = DateTime.tryParse('${'${meta['until']}'.split('T').first}T00:00:00Z');
            // The days are those of the office. The last of them ends where the answer does.
            final days = [
              if (until != null)
                for (var back = _days; back > 0; back--)
                  isoDayOf(until.subtract(Duration(days: back))),
            ];

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                OldNote(answer),
                if (times.isEmpty)
                  SectionCard(title: t('title'), child: ProseText(t('nothing')))
                else
                  for (final day in days)
                    RowsCard(
                      title: longDay(strings, day),
                      empty: t('none'),
                      rows: [
                        for (final time in times)
                          if ('${time['day']}'.startsWith(day))
                            TimeLine(time, tap: tap, isHour: true),
                      ],
                    ),
                if (meta['is_all'] == false) QuietLine(t('cut')),
                QuietLine(
                  opsSay(strings, 'schedules.clock', {'clock': clockName(strings, meta['clock'])}),
                ),
              ],
            );
          },
        ),
      ],
    );
  }

  // ─── What was heard of ───

  Widget _heard(Strings strings, OpsRepository ops, Tap tap) {
    String t(String key) => opsSay(strings, 'heard.$key');
    var told = const <String, dynamic>{};

    return CenterList(
      key: const ValueKey('heard'),
      title: t('title'),
      filters: [
        FormAsk.choice('state', t('state'), [
          for (final state in const ['waiting', 'given', 'joined', 'nothing'])
            (state, t('states.$state'), null),
        ]),
      ],
      ask: (narrowed, page) async => told = await ops.heard(narrowed, page),
      head: (rows, narrowed) => _headed(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 10,
          children: [OldNote(told), QuietLine(t('says'))],
        ),
      ),
      none: (narrowed, {required isNarrowed}) =>
          isNarrowed ? t('noneOfThese') : '${t('none')} ${t('noneSays')}',
      row: (one) => _HeardRow(one, tap: tap),
    );
  }
}

/// By which clock the times are, when it is quiet, and what may be done about all of them.
class _Hours extends StatelessWidget {
  const _Hours(this.told, {required this.foot, required this.ops, required this.add});

  final Json told;
  final FootActs foot;
  final OpsRepository ops;
  final Future<void> Function(BuildContext page) add;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => opsSay(strings, 'schedules.$key', args);
    final meta = mapOf(told['meta']);
    final quiet = mapOrNull(meta['quiet_hours']);
    // An answer that is the last one the phone had is read and nothing is done by it.
    final may = LastAnswers.heardAt(told) == null ? listOfActs(meta) : const <String>[];

    return SaysItsActs(
      foot,
      acts: [
        if (may.contains('add')) PageAct.taking(t('add'), add),
        if (may.contains('keep_quiet')) quietAct(strings, ops, quiet),
      ],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          OldNote(told),
          QuietLine(t('clock', {'clock': clockName(strings, meta['clock'])})),
          QuietLine(
            quiet == null
                ? t('noQuiet')
                : t('quiet', {
                    for (final end in const ['from', 'until']) end: isolated('${quiet[end]}'),
                  }),
          ),
          if (meta.containsKey('off_days') && meta['off_days'] == null) QuietLine(t('noWeekend')),
          QuietLine(t('gives')),
        ],
      ),
    );
  }
}

/// Something the office heard of: when, for how many, and the work it became or why it became none.
class _HeardRow extends StatelessWidget {
  const _HeardRow(this.one, {required this.tap});

  final Json one;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => opsSay(strings, 'heard.$key');
    final many = (one['of'] as num? ?? 0).toInt();
    Widget atStart(Widget child) =>
        Align(alignment: AlignmentDirectional.centerStart, child: child);

    return RowTile(
      title: saidIn(strings, mapOf(one['trigger'])['names']) ?? t('unknown'),
      chips: [if (one['is_critical'] == true) SaidMark(t('critical'), Signal.danger, Signs.alert)],
      children: [
        QuietLine(
          together(strings, [
            momentInRow(context, one['happened_at'], one['happened_there']),
            if (many > 0) strings.plural('workforce.ops.heard.of', many),
          ]),
        ),
        atStart(StateMark(StateOf.heard, one['state'], why: saidIn(strings, one['why']))),
        if (rowsOf(one['ways']).isNotEmpty) WaysOut(one['ways'], tap: tap),
        for (final order in rowsOf(one['orders']))
          if (order['title'] == null)
            QuietLine(opsSay(strings, 'list.closed'))
          else ...[
            LinkText(isolated('${order['title']}'), onTap: tap(order['to'] as String?)),
            atStart(StateMark(StateOf.order, order['stage'])),
          ],
        for (final project in rowsOf(one['projects'])) ...[
          LinkText(isolated('${project['title']}'), onTap: tap(project['to'] as String?)),
          atStart(StateMark(StateOf.project, project['state'])),
        ],
      ],
    );
  }
}
