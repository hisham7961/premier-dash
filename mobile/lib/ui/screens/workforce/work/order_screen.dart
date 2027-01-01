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
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart' show RecordSection;
import '../academy/give_remark.dart';
import '../closed_office.dart' show listOfActs;
import '../cost/cost_parts.dart' show CostOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import '../parts/who.dart';
import '../../strategy/parts/said.dart' show sentenceOf;
import '../../../../models/compliance.dart' show Signal;
import '../../../kit/kit.dart' hide openPage;
import '../ops/ops_words.dart' show opsSay;
import 'order_way.dart';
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
    hasSides: true,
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
              child: _whole(context, office, work, told, order),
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

  Widget _whole(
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
    final trail = rowsOf(order['trail']);
    final elsewhere = [for (final link in rowsOf(order['links'])) ?tap(link['to'] as String?)];
    final last = _lastOf(results);
    final came = results.where((one) => last != null && idOf(one['id']) == last).firstOrNull;
    final before = [
      for (final one in results)
        if (one != came) one,
    ];
    final asks = mapOf(order['waits_for'])['what'] == 'answer';
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    // The question that is open stands where it is answered, by whom and since when over it.
    final open = asks
        ? rowsOf(order['said'])
              .where((one) => one['kind'] == 'question' && one['open'] == null)
              .where((one) => one['said'] == mapOf(order['waits_for'])['asked'])
              .lastOrNull
        : null;
    final said = [
      for (final one in rowsOf(order['said']))
        if (open == null || one['id'] != open['id']) one,
    ];
    final withheld = (told['withheld'] as num? ?? 0).toInt();
    final isEmpty = results.isEmpty && !byHand && (run != null || isClosed) && withheld == 0;
    // What is not there yet is a line each under what was asked, no piece of its own.
    final asked = [
      if (!isClosed) FoldRow(name: workPhone(strings, 'asked'), within: (_) => AimOfIt(order)),
      if (isEmpty) EntryRow(name: t('results'), about: t('noResults')),
      if ((run != null || !byHand) && steps.isEmpty)
        EntryRow(name: t('steps'), about: t('stepsNone')),
    ];

    // Where the result is what waits, its review is opened from the piece that holds it.
    final decided = mapOrNull(order['decided_at']);
    final review =
        !asks && came != null && order['stage'] == 'in_review' && decided?['what'] == 'review'
        ? tap(decided!['to'] as String?)
        : null;

    Widget lead([Cuts? grip]) =>
        _Stands(told, order, tap: tap, grip: grip, isDecidedHere: review == null);
    final Widget Function([Cuts? grip])? second = asks
        ? ([grip]) => _Asks(
            told,
            order,
            asked: open,
            grip: grip,
            send: listOfActs(order).contains('answer')
                ? (said, {required byField}) => work.act(
                    widget.order,
                    byField ? 'details' : 'answer',
                    order['seen'],
                    byField ? {'answers': said} : said,
                  )
                : null,
          )
        : came != null
        ? ([grip]) => _Came(
            came,
            isFirst: order['stage'] == 'in_review',
            open: tap(came['to'] as String?),
            review: review,
            grip: grip,
          )
        : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        WhileUnderWay(isOn: isMoving(order)),
        Sides([
          if (second != null && !isWide && Gripping.isFor(context))
            Gripping(above: lead, below: second)
          else ...[
            lead(),
            ?second?.call(),
          ],
          if (asks && came != null) _Came(came, open: tap(came['to'] as String?)),
          if (asked.isNotEmpty) Aside(RowPanel(children: asked)),
          for (final open in elsewhere) Aside(Act(t('elsewhere'), isWide: true, onPressed: open)),
          if (before.isNotEmpty || withheld > 0)
            Aside(
              RowsCard(
                title: t('results'),
                empty: came == null ? t('noResults') : null,
                most: 4,
                rows: [for (final one in before) ResultRow(one, tap: tap, isOwn: true)],
                foot: [
                  if (withheld > 0)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                      child: QuietLine(strings.plural('workforce.work.results.withheld', withheld)),
                    ),
                ],
              ),
            ),
          if (!isClosed && last != null)
            GiveRemark(AcademyRepository(office.desk), order: widget.order, result: last),
          if (results.isNotEmpty && !isClosed)
            WorkQuality(work, order: widget.order, auth: widget.auth, filters: widget.filters),
          if (steps.isNotEmpty) Aside(Tile(title: t('steps'), child: RunSteps(steps))),
          if (runs.length > 1)
            Aside(
              RowPanel(
                children: [
                  FoldRow(
                    name: strings.plural('workforce.work.order.before', runs.length - 1),
                    within: (_) => RunsBefore(runs.sublist(1)),
                  ),
                ],
              ),
            ),
          if (said.isNotEmpty) RowsCard(title: t('said'), rows: [SaidOfIt(said)]),
          if (AroundIt.groupsOf(order).isNotEmpty) AroundIt(order, tap: tap),
          if (trail.isNotEmpty)
            Aside(
              RowsCard(
                title: t('trail'),
                rows: [EventLine(trail, most: 6, tap: tap)],
              ),
            ),
          if (!isClosed)
            MessagesAbout(
              {'kind': 'order', 'id': widget.order, 'name': order['title']},
              office: office,
              auth: widget.auth,
              filters: widget.filters,
            ),
          CostOf('order', widget.order, office: office, auth: widget.auth, filters: widget.filters),
        ]),
      ],
    );
  }
}

// ─── How it stands ───

class _Stands extends StatelessWidget {
  const _Stands(this.told, this.order, {required this.tap, this.grip, this.isDecidedHere = true});

  final Json told;
  final Json order;
  final VoidCallback? Function(String? link) tap;
  final Cuts? grip;

  /// The way to where it is decided stands here, and not on the piece beneath.
  final bool isDecidedHere;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
        final isClosed = order['is_closed_to_you'] == true;
        final attempt = mapOf(order['run']);
        final waits = mapOrNull(order['waits_for']);
        final isRunning = const {'running', 'stopping'}.contains(attempt['state']);
        final counted = isRunning ? attempt : order;
        final due = dueTold(context, order);
        final who = Somebody.from(order['who']);
        final waitsFor = switch (waits?['what']) {
          // An answer is asked for on a piece of its own.
          null || 'answer' => null,
          // The state above and its reason have said it.
          'work' || 'review' when order['why'] != null => null,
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
        final (signal, sign) = stateLook(StateOf.order, order['stage']);
        final hue = switch (signal) {
          Signal.danger => context.hues.coral,
          Signal.warning => context.hues.amber,
          Signal.info => context.hues.sky,
          Signal.positive => context.hues.teal,
          _ => null,
        };
        final why = sentenceOf(strings, order['why']);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(
                  isClosed ? t('closedTitle') : isolated('${order['title'] ?? t('pages.order')}'),
                  style: context.type.titleMedium,
                ),
                if (isClosed)
                  Text(t('order.closed'), style: context.type.bodyMedium)
                else if (order['purpose'] case final String purpose when purpose.isNotEmpty)
                  ProseText(
                    isolated(purpose),
                    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                  ),
              ],
            ),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    color: hue?.hue ?? context.shades.up,
                    shape: BoxShape.circle,
                  ),
                  child: UprightIcon(sign, size: 22, color: hue?.on ?? context.shades.text),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      Text(
                        stateWord(strings, StateOf.order, order['stage']),
                        style: context.type.headlineMedium,
                      ),
                      if (why != null) ProseText(why, style: context.type.bodyMedium),
                      ?priorityChip(strings, order['priority']),
                    ],
                  ),
                ),
              ],
            ),
            if (who != null)
              InkWell(
                onTap: tap(who.to),
                borderRadius: BorderRadius.circular(Corner.inner),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 48),
                  child: Row(
                    spacing: Space.three,
                    children: [
                      Semantics(
                        label: who.being(strings),
                        child: WhoFace(who, size: 44, isMarked: false),
                      ),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(isolated(who.name(strings)), style: context.type.titleSmall),
                            if (together(strings, [who.title(strings), who.department(strings)])
                                case final does when does.isNotEmpty)
                              Text(does, style: context.type.bodySmall),
                            if (due != null) ProseText(due, style: context.type.bodySmall),
                            SinceWhen(
                              since: order['since'],
                              heard: isRunning ? attempt['heard_at'] : null,
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              )
            else ...[
              Text(strings('workforce.parts.nobody'), style: context.type.bodyMedium),
              if (due != null) ProseText(due, style: context.type.bodySmall),
              SinceWhen(since: order['since']),
            ],
            if (isRunning ||
                counted['steps_known'] != null ||
                rowsOf(mapOf(told['run'])['steps']).isNotEmpty)
              StepBeads(
                isRunning: isRunning,
                steps: rowsOf(mapOf(told['run'])['steps']),
                done: (counted['steps_done'] as num?)?.toInt(),
                known: (counted['steps_known'] as num?)?.toInt(),
              ),
            if (waitsFor != null && waitsFor.isNotEmpty)
              ProseText(waitsFor, style: context.type.titleSmall),
            if (mapOrNull(order['hold']) case final hold?) WorkIsHeld(hold, tap: tap),
            if (rowsOf(order['ways']).isNotEmpty) WaysOut(order['ways'], tap: tap),
            if (live != null) ProseText(live, style: context.type.bodyMedium),
            if (order['note'] case final String note
                when note.isNotEmpty && note != waits?['asked'])
              ProseText(isolated(note), style: context.type.bodyMedium),
            if (isDecidedHere)
              if (tap(decided?['to'] as String?) case final open?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(t('waits.open.${decided!['what']}'), onPressed: open),
                ),
            if (grip case final cut?) AboveGrip(cut),
          ],
        );
      },
    ),
  );
}

// ─── What it asks ───

class _Asks extends StatelessWidget {
  const _Asks(this.told, this.order, {required this.send, this.asked, this.grip});

  /// The question among what was said, so that who asked and when stand with it; null where it is not told.
  final Json? asked;
  final Json told;
  final Json order;
  final Future<void> Function(Json said, {required bool byField})? send;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final waits = mapOf(order['waits_for']);
        final words = strings.or('workforce.work.waits.answer', '');
        final name = Headline(
          send == null ? '$words. ${workSay(strings, 'waits.another')}' : words,
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: name) else name,
            if (asked case final one?)
              Text(
                together(strings, [
                  if (Somebody.from(one['by']) case final who?) isolated(who.name(strings)),
                  momentOf(context, one['at']),
                ]),
                style: context.type.bodySmall,
              ),
            AnswerHere(
              key: ValueKey('${waits['asked']}'),
              question: waits['asked'] as String?,
              fields: rowsOf(mapOf(told['asks'])['fields']),
              send: send,
            ),
          ],
        );
      },
    ),
  );
}

// ─── What came of it ───

class _Came extends StatelessWidget {
  const _Came(this.result, {required this.open, this.review, this.isFirst = false, this.grip});

  /// A line of its `results`: the last this reader may read.
  final Json result;
  final VoidCallback? open;

  /// Where somebody says whether it holds; the result itself is the second way then.
  final VoidCallback? review;

  /// It waits to be read, and that is what the page is for.
  final bool isFirst;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: isFirst ? Rank.signal : Rank.usual,
    block: isFirst ? null : (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final says = mapOf(result['first_line']);
        final name = Headline(workSay(strings, 'results.number', {'n': result['number']}));
        final why = sentenceOf(strings, result['why']);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: name) else name,
            if (inLanguage(strings, says['text'], says['text_ar']) case final words?)
              ProseText(amountsWhole(context, words), style: context.type.titleLarge),
            Text(
              [
                together(strings, [
                  stateWord(strings, StateOf.result, result['state']),
                  strings.or('workforce.work.form.${result['form']}', ''),
                  if (result['is_of_a_former_aim'] == true) workSay(strings, 'results.former'),
                  if (result['at'] != null) momentOf(context, result['at']),
                ]),
                ?why,
              ].join('\n'),
              style: context.type.bodySmall,
            ),
            if (review != null)
              Wrap(
                spacing: Space.four,
                runSpacing: Space.two,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Act(workSay(strings, 'waits.open.review'), kind: ActKind.main, onPressed: review),
                  if (open != null) WordLink.on(opsSay(strings, 'day.result'), onPressed: open),
                ],
              )
            else if (open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  isFirst
                      ? strings('workforce.work.yours.act.to_review')
                      : opsSay(strings, 'day.result'),
                  kind: ActKind.main,
                  onPressed: open,
                ),
              ),
          ],
        );
      },
    ),
  );
}
