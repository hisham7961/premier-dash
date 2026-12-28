/// One piece of work, whoever has it, in the order of a person's questions: what it is, who has it, how it stands
/// and what it waits for, what came out, and what happened. It asks again only while something of it goes on by
/// itself, and shows no progress the server did not tell.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart' show RecordSection;
import '../academy/give_remark.dart';
import '../closed_office.dart' show listOfActs;
import '../cost/cost_parts.dart' show CostOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/amounts.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import '../parts/who.dart';
import '../parts/work.dart';
import '../talk/message_parts.dart' show MessagesAbout;
import '../workforce_page.dart';
import 'give_work.dart';
import 'order_acts.dart';
import 'order_parts.dart';
import 'work_quality.dart';
import 'work_words.dart';

class OrderScreen extends StatefulWidget {
  const OrderScreen(this.order, {super.key, required this.auth, required this.filters});

  final int order;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<OrderScreen> createState() => _OrderScreenState();
}

class _OrderScreenState extends State<OrderScreen> {
  final _foot = FootActs();

  /// What was seen of it last: words that hold however it stands by now go on from there.
  Object? _seen;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _tap(BuildContext context, String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.work.item',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final work = OrdersRepository(office.desk);

      return [
        RecordSection(
          missing: workSay(Strings.of(context), 'order.notThere'),
          load: () => work.order(widget.order),
          builder: (context, told) {
            final order = mapOf(told['order']);
            _seen = order['seen'];
            final acts = orderActs(
              Strings.of(context),
              work,
              order,
              seen: () => _seen,
              addPart: (page) => giveWork(
                page,
                auth: widget.auth,
                filters: widget.filters,
                about: {'parent': order['id']},
              ),
            );

            return SaysItsActs(
              _foot,
              acts: [for (final (_, act) in acts) act],
              // A question is answered in its place, and what only changes or halts it is no call to do so.
              isQuiet:
                  listOfActs(order).contains('answer') ||
                  !letsItGoOn.contains(acts.firstOrNull?.$1),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: _parts(context, office, work, told, order),
              ),
            );
          },
        ),
      ];
    },
  );

  /// The number of the last result this reader may read: what is said here is about that one.
  static int? _lastOf(List<Json> results) {
    final open = [
      for (final one in results)
        if (one['is_closed_to_you'] != true) one,
    ]..sort((a, b) => (b['number'] as num? ?? 0).compareTo(a['number'] as num? ?? 0));

    return open.isEmpty ? null : idOf(open.first['id']);
  }

  List<Widget> _parts(
    BuildContext context,
    OfficeSubject office,
    OrdersRepository work,
    Json told,
    Json order,
  ) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, 'order.$key', args);
    VoidCallback? tap(String? link) => _tap(context, link);
    final isClosed = order['is_closed_to_you'] == true;
    final byHand = mapOf(order['who'])['being'] == 'human';
    final (results, runs, run) = (
      rowsOf(told['results']),
      rowsOf(told['runs']),
      mapOrNull(told['run']),
    );
    final steps = rowsOf(run?['steps']);
    final (said, trail) = (rowsOf(order['said']), rowsOf(order['trail']));
    final elsewhere = [for (final link in rowsOf(order['links'])) ?tap(link['to'] as String?)];

    return [
      WhileUnderWay(isOn: isMoving(order)),
      _now(context, work, told, order),
      if (!isClosed)
        Card(
          clipBehavior: Clip.antiAlias,
          child: Folded(title: workPhone(strings, 'asked'), children: [AimOfIt(order)]),
        ),
      for (final open in elsewhere) LinkLine(t('elsewhere'), open),
      if (results.isNotEmpty || !byHand)
        RowsCard(
          title: t('results'),
          empty: t('noResults'),
          most: 4,
          rows: [for (final one in results) ResultRow(one, tap: tap, isOwn: true)],
          foot: [
            if ((told['withheld'] as num? ?? 0) > 0)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                child: QuietLine(
                  strings.plural(
                    'workforce.work.results.withheld',
                    (told['withheld'] as num).toInt(),
                  ),
                ),
              ),
          ],
        ),
      if (!isClosed)
        if (_lastOf(results) case final last?)
          GiveRemark(AcademyRepository(office.desk), order: widget.order, result: last),
      if (results.isNotEmpty && !isClosed)
        WorkQuality(work, order: widget.order, auth: widget.auth, filters: widget.filters),
      if (run != null || !byHand)
        SectionCard(
          title: t('steps'),
          child: steps.isEmpty ? QuietLine(t('stepsNone')) : RunSteps(steps),
        ),
      if (runs.length > 1)
        Card(
          clipBehavior: Clip.antiAlias,
          child: Folded(
            title: strings.plural('workforce.work.order.before', runs.length - 1),
            flush: true,
            children: [RunsBefore(runs.sublist(1))],
          ),
        ),
      if (said.isNotEmpty) RowsCard(title: t('said'), rows: [SaidOfIt(said)]),
      if (AroundIt.groupsOf(order).isNotEmpty) AroundIt(order, tap: tap),
      if (trail.isNotEmpty)
        RowsCard(
          title: t('trail'),
          rows: [EventLine(trail, most: 6, tap: tap)],
        ),
      if (!isClosed)
        MessagesAbout(
          {'kind': 'order', 'id': widget.order, 'name': order['title']},
          office: office,
          auth: widget.auth,
          filters: widget.filters,
        ),
      CostOf('order', widget.order, office: office, auth: widget.auth, filters: widget.filters),
    ];
  }

  /// What it is, who has it, where it stands and what it waits for. The answer to its question is written here.
  Widget _now(BuildContext context, OrdersRepository work, Json told, Json order) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    final isClosed = order['is_closed_to_you'] == true;
    final attempt = mapOf(order['run']);
    final waits = mapOrNull(order['waits_for']);
    final mayAnswer = listOfActs(order).contains('answer');
    final isRunning = const {'running', 'stopping'}.contains(attempt['state']);
    final counted = isRunning ? attempt : order;
    final due = dueTold(context, order);
    final waitsFor = switch (waits?['what']) {
      null => null,
      // The state above and its reason have said it.
      'work' when order['why'] != null => null,
      'moment' when waits!['at'] == null => null,
      'moment' => t('waits.moment', {'when': momentOf(context, waits!['at'])}),
      final what => strings.or('workforce.work.waits.$what', ''),
    };
    final live = switch (attempt['state']) {
      'left' => t('waits.late', {'when': momentOf(context, attempt['heard_at'])}),
      'queued' when mapOf(told['run'])['not_before'] != null => t('waits.notBefore', {
        'when': momentOf(context, mapOf(told['run'])['not_before']),
      }),
      _ => null,
    };
    final decided = mapOrNull(order['decided_at']);

    return SectionCard(
      title: isClosed ? t('closedTitle') : isolated('${order['title'] ?? t('pages.order')}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (isClosed)
            ProseText(t('order.closed'))
          else if (order['purpose'] case final String purpose when purpose.isNotEmpty)
            ProseText(isolated(purpose)),
          WhoLine(order['who'], onTap: _tap(context, Somebody.from(order['who'])?.to)),
          Wrap(
            spacing: 10,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              StateMark(StateOf.order, order['stage'], why: order['why']),
              ?priorityChip(strings, order['priority']),
            ],
          ),
          if (due != null) QuietLine(due),
          SinceWhen(since: order['since'], heard: isRunning ? attempt['heard_at'] : null),
          if (isRunning || counted['steps_known'] != null)
            StepsDone(
              done: (counted['steps_done'] as num?)?.toInt(),
              known: (counted['steps_known'] as num?)?.toInt(),
            ),
          if (waitsFor != null && waitsFor.isNotEmpty)
            ProseText(
              waits!['what'] == 'answer' && !mayAnswer
                  ? '$waitsFor. ${t('waits.another')}'
                  : waitsFor,
              style: Theme.of(context).textTheme.titleSmall,
            ),
          if (mapOrNull(order['hold']) case final hold?)
            WorkIsHeld(hold, tap: (link) => _tap(context, link)),
          if (rowsOf(order['ways']).isNotEmpty)
            WaysOut(order['ways'], tap: (link) => _tap(context, link)),
          if (live != null) ProseText(live),
          if (order['note'] case final String note when note.isNotEmpty && note != waits?['asked'])
            ProseText(isolated(note)),
          if (_tap(context, decided?['to'] as String?) case final open?)
            LinkLine(t('waits.open.${decided!['what']}'), open),
          if (waits?['what'] == 'answer')
            AnswerHere(
              key: ValueKey('${waits!['asked']}'),
              question: waits['asked'] as String?,
              fields: rowsOf(mapOf(told['asks'])['fields']),
              send: mayAnswer
                  ? (said, {required byField}) => work.act(
                      widget.order,
                      byField ? 'details' : 'answer',
                      order['seen'],
                      byField ? {'answers': said} : said,
                    )
                  : null,
            ),
        ],
      ),
    );
  }
}
