/// The control tower on the way: what needs somebody now, each with its reason, how long it has been so and the one
/// act it asks for; then how the house runs, group by group. Each number leads to the list it was counted from, and
/// what nobody counts is named and never told as nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show NoteBox, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../closed_office.dart' show listOfActs;
import '../cost/cost_words.dart' show digitsFor;
import '../gov/gov_words.dart' show requestCalled;
import '../memory/memory_words.dart' show WarnLine;
import '../parts/amounts.dart' show SpentParts;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import '../parts/states.dart';
import '../parts/who.dart' show calledWho;
import '../workforce_page.dart';
import 'health_words.dart' show clockStands, modelSays;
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
          AsyncSection<Json>(
            key: const ValueKey('one'),
            rows: 8,
            panel: true,
            load: ops.tower,
            builder: (context, answer) => _Tower(answer, ops: ops, tap: tap),
          ),
      ];
    },
  );
}

class _Tower extends StatelessWidget {
  const _Tower(this.answer, {required this.ops, required this.tap});

  final Json answer;
  final OpsRepository ops;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (now, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
    final counts = mapOf(now['counts']);
    final next = rowsOf(now['next']);
    final dueAndWaiting = countIn(counts, 'schedules.due_and_waiting') ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        const EachMinute(),
        OldNote(answer),
        ..._needs(context, strings, now, counts),
        _done(context, strings, counts),
        QuietLine(opsSay(strings, 'tower.counted', {'when': momentOf(context, meta['as_of'])})),
        for (final group in howItRuns.keys)
          if (mapOrNull(counts[group]) != null) _group(strings, counts, group),
        for (final one in rowsOf(now['not_counted']))
          SectionCard(
            title: opsSay(strings, 'counts.groups.${one['group']}'),
            child: ProseText(
              saidIn(strings, one['why']) ?? strings('strategy.parts.notKnown'),
              style: Theme.of(context).textTheme.bodyMedium,
            ),
          ),
        // Where something is due and has not begun, "nothing comes" would be said beside it.
        if (next.isNotEmpty || dueAndWaiting == 0)
          RowsCard(
            title: opsSay(strings, 'tower.next'),
            note: opsSay(strings, 'schedules.clock', {'clock': clockName(strings, meta['clock'])}),
            empty: opsSay(strings, 'tower.noNext'),
            rows: [for (final time in next) TimeLine(time, tap: tap)],
            foot: [
              if (tap('/workforce/schedules?show=coming') case final open?)
                LinkLine(opsSay(strings, 'tower.allTimes'), open),
            ],
          ),
        _RestsOn(now, tap: tap),
      ],
    );
  }

  // ─── What needs somebody ───

  List<Widget> _needs(BuildContext context, Strings strings, Json now, Json counts) {
    final needs = needsNow(counts);
    final stands = clockStands(context, mapOf(now['clock']));

    return [
      // While the clock stands no number of what is wrong can be trusted, so that is said before any of them.
      if (stands != null) NoteBox(tone: Urgency.danger, lines: [stands]),
      if (needs.isEmpty && stands == null)
        SectionCard(
          title: opsPhone(strings, 'needs'),
          child: SaidMark(opsPhone(strings, 'calm'), Signal.positive, Signs.check),
        ),
      if (needs.isNotEmpty) ...[
        _ReadOut(needs, answer: answer, ops: ops, tap: tap),
        RowsCard(
          title: opsSay(strings, 'tower.wrong'),
          note: needs.any((key) => key.endsWith('.for_you'))
              ? null
              : opsPhone(strings, 'calmForYou'),
          rows: [
            for (final key in needs)
              CountLine(key, countIn(counts, key), tap: tap, tone: toneOfCount(key), how: false),
          ],
        ),
      ],
    ];
  }

  // ─── What was finished ───

  Widget _done(BuildContext context, Strings strings, Json counts) {
    final (work, checked, projects) = (
      countIn(counts, 'work.done_today'),
      countIn(counts, 'work.done_with_a_result'),
      countIn(counts, 'projects.finished_today') ?? 0,
    );

    return RowsCard(
      title: opsSay(strings, 'tower.done'),
      empty: opsSay(strings, 'tower.nothingDone'),
      rows: [
        if (work == null || work > 0)
          CountLine('work.done_today', work, tap: tap, tone: Signal.positive, how: false),
        // How many of them it is known to be true of.
        if (checked != null && (work ?? 0) > 0)
          RowTile(
            title: strings.plural('workforce.ops.tower.withResult', checked),
            onTap: checked == 0 ? null : tap(listOfCount('work.done_with_a_result')),
          ),
        if (projects > 0)
          CountLine('projects.finished_today', projects, tap: tap, tone: Signal.positive),
      ],
      foot: [
        if (tap('/workforce/day') case final open?) LinkLine(opsSay(strings, 'tower.toDay'), open),
      ],
    );
  }

  Widget _group(Strings strings, Json counts, String group) => RowsCard(
    title: opsSay(strings, 'counts.groups.$group'),
    rows: [
      for (final (index, name) in howItRuns[group]!.indexed)
        // Nought is good news or no news, and is left out but for what the group is about.
        if (index == 0 || countIn(counts, '$group.$name') != 0)
          CountLine('$group.$name', countIn(counts, '$group.$name'), tap: tap),
    ],
    foot: [
      if (howItRuns[group]!.skip(1).any((name) => countIn(counts, '$group.$name') == 0))
        QuietLine(opsPhone(strings, 'noughts')),
    ],
  );
}

// ─── The first of what needs somebody, read out ───

/// The rows behind the numbers, a few of each: the reader sees what it is without opening a list.
class _ReadOut extends StatelessWidget {
  const _ReadOut(this.needs, {required this.answer, required this.ops, required this.tap});

  final List<String> needs;
  final Json answer;
  final OpsRepository ops;
  final Tap tap;

  /// A list that does not come leaves the others where they are. Its number stands below all the same.
  Future<List<(String, Json)>> _told(List<String> read) async {
    ApiException? failed;
    final told = await Future.wait([
      for (final key in read)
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

  static bool _isClosed(String key, Json row) =>
      const {'work', 'quality', 'projects'}.contains(key.split('.').first) &&
      switch (row['title']) {
        null => true,
        final Map<String, dynamic> title => title['en'] == null && title['ar'] == null,
        _ => false,
      };

  /// So many of each number, and so many before somebody asks for the others.
  static const _ofEach = 3;
  static const _inView = 5;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final read = readOut(needs);

    return AsyncSection<List<(String, Json)>>(
      key: ValueKey('$read'),
      title: opsPhone(strings, 'needs'),
      beside: answer,
      load: () => _told(read),
      builder: (context, told) {
        final seen = <String>{};

        final rows = [
          for (final (key, list) in told)
            for (final row in rowsOf(list['data']).take(_ofEach))
              // What this reader may not see is counted, and not for them to act on. What is late and stuck is
              // one thing to do.
              if (!_isClosed(key, row) && seen.add('${key.split('.').first} ${row['id']}'))
                _Need(key, row, asOf: mapOf(list['meta'])['as_of'], tap: tap),
        ];

        return rows.isEmpty
            ? const SizedBox.shrink()
            : RowsCard(
                title: opsPhone(strings, 'needs'),
                note: opsPhone(strings, 'first'),
                most: _inView,
                rows: rows,
              );
      },
    );
  }
}

/// One thing that needs somebody: what it is and whose, why, how long it has been so, and what to do about it.
class _Need extends StatelessWidget {
  const _Need(this.count, this.row, {required this.asOf, required this.tap});

  final String count;
  final Json row;
  final Object? asOf;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final it = _read(context, strings);
    final open = tap(it.to);

    return RowTile(
      title: it.title,
      chips: [it.mark],
      children: [
        if (it.why case final why?) WarnLine(why),
        QuietLine(
          together(strings, [
            ?it.who,
            ?sinceSaid(context, it.since, asOf, isAfter: it.who != null),
          ]),
        ),
        if (open != null) LinkLine(opsPhone(strings, 'act.${it.act}'), open),
      ],
    );
  }

  ({String title, Widget mark, String? why, String? who, Object? since, String act, String? to})
  _read(BuildContext context, Strings strings) {
    String why(String key) => opsPhone(strings, 'why.$key');
    String? called(Object? who) => mapOrNull(who) == null ? null : calledWho(strings, who);

    switch (count.split('.').first) {
      case 'approvals':
        return (
          title: isolated(requestCalled(strings, row)),
          mark: StateMark(StateOf.approval, row['status']),
          why: why('forYou'),
          who: called(row['asked_by']),
          since: row['asked_at'],
          act: 'approvals',
          to: '/workforce/approvals/${row['id']}',
        );
      case 'schedules':
        final isProposed = row['state'] == 'proposed';
        final last = mapOrNull(row['last']);
        return (
          title: scheduleCalled(strings, row),
          mark: StateMark(StateOf.schedule, standsAs(row)),
          why:
              heldBy(strings, row) ??
              saidIn(strings, last?['why']) ??
              (isProposed ? why('proposed') : null),
          who: called(row['who']),
          since: isProposed ? null : last?['at'],
          act: !listOfActs(row).contains('turn_on')
              ? 'missed'
              : isProposed
              ? 'turnOn'
              : 'again',
          to: '/workforce/schedules/${row['id']}',
        );
      case 'quality' || 'projects':
        final isLook = count.startsWith('quality');
        final title = saidIn(strings, row['title']);
        return (
          title: title == null ? opsSay(strings, 'list.closedLook') : isolated(title),
          mark: StateMark(isLook ? StateOf.look : StateOf.project, row['state']),
          why: why(switch (count) {
            'projects.to_decide' => 'decide',
            'projects.late' => 'late',
            'projects.stuck' => 'project',
            _ => 'look',
          }),
          who: null,
          since: row['at'],
          act: isLook
              ? 'quality'
              : count == 'projects.to_decide'
              ? 'decide'
              : 'held',
          to: row['to'] as String?,
        );
      default:
        final title = row['title'] as String?;
        return (
          title: title == null ? opsSay(strings, 'list.closed') : isolated(title),
          mark: StateMark(StateOf.order, row['stage']),
          why:
              inLanguage(strings, mapOf(row['why'])['text'], mapOf(row['why'])['text_ar']) ??
              switch (count) {
                'work.late' => why('late'),
                'work.failed_today' => why('failed'),
                'work.at_risk' => why('soon'),
                _ => null,
              },
          who: called(row['who']),
          since: row['since'],
          act: switch (row['stage']) {
            'needs_answer' => 'answer',
            'needs_approval' => 'approval',
            'failed' => 'failed',
            _ => count == 'work.stuck' ? 'held' : 'late',
          },
          to: title == null ? null : row['to'] as String?,
        );
    }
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

    return SectionCard(
      title: t('rests'),
      child: Column(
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
      ),
    );
  }
}
