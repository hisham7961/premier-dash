/// What waits for the reader over all their offices: a line for each thing asked of them with the faces of whoever waits, the
/// first of it by itself with its act, and the others under it, office by office.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/last_answers.dart';
import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/said.dart' show sentenceOf;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/amounts.dart' show StepsDone;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../ops/ops_words.dart' show sinceSaid;
import '../parts/who.dart';
import '../parts/work.dart';
import '../workforce_page.dart';
import 'mine_acts.dart';
import 'work_words.dart';

class MineScreen extends StatefulWidget {
  const MineScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<MineScreen> createState() => _MineScreenState();
}

class _MineScreenState extends State<MineScreen> {
  static const _few = 20;
  static const _all = 50;
  int _most = _few;

  /// The kind whose work alone is shown. Null is everything.
  String? _chosen;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.mine',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, office) {
      final work = MyWorkRepository(office.desk);

      return [
        AsyncSection<List<Json>>(
          key: ValueKey(_most),
          rows: 5,
          load: () => work.groups(_most),
          builder: (context, groups) => _asked(context, work, groups),
        ),
      ];
    },
  );

  Widget _asked(BuildContext context, MyWorkRepository work, List<Json> groups) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('workforce.people.mine.$key', args);
    final full = [
      for (final one in groups)
        if ((one['total'] as num? ?? 0) > 0) one,
    ];
    if (full.isEmpty) {
      return Tile(
        child: Blank(sign: Signs.check, title: t('none')),
      );
    }

    final kinds = [
      for (final one in full)
        if (_chosen == null ||
            !full.any((kind) => kind['what'] == _chosen) ||
            one['what'] == _chosen)
          one,
    ];
    final all = <_Asked>[
      for (final kind in kinds)
        for (final order in rowsOf(kind['orders'])) (what: '${kind['what']}', order: order),
    ];
    final first = all.firstOrNull;
    final hidden = kinds.fold(
      0,
      (sum, one) => sum + (one['total'] as num).toInt() - rowsOf(one['orders']).length,
    );
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    final grips = first != null && !isWide && Gripping.isFor(context);

    Widget lead([Cuts? grip]) => _Kinds(
      full,
      chosen: _chosen,
      onChoose: full.length < 2
          ? null
          : (what) => setState(() => _chosen = _chosen == what ? null : what),
      grip: grip,
    );
    Widget now([Cuts? grip]) => _First(
      first!,
      kind: _chosen != null || full.length < 2
          ? null
          : full.where((kind) => kind['what'] == first.what).firstOrNull,
      acts: _acts(context, work, first),
      open: _open(context, first.order),
      grip: grip,
    );

    // The others, office by office in the order they come.
    final offices = <Object?, List<_Asked>>{};
    for (final one in all.skip(1)) {
      (offices[mapOf(one.order['office'])['id']] ??= []).add(one);
    }

    return Sides([
      if (grips) Gripping(above: lead, below: now) else ...[lead(), if (first != null) now()],
      for (final its in offices.values)
        Aside(
          RowPanel(
            title: isolated(
              inLanguage(
                    strings,
                    mapOf(its.first.order['office'])['name'],
                    mapOf(its.first.order['office'])['name_ar'],
                  ) ??
                  '',
            ),
            children: [for (final one in its) _row(context, work, one)],
          ),
        ),
      if (hidden > 0)
        Aside(
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              QuietLine(
                t('of', {
                  'n': countOf(context, all.length),
                  'of': countOf(context, all.length + hidden),
                }),
              ),
              if (_most < _all)
                Act(
                  strings('app.more'),
                  isWide: true,
                  onPressed: () => setState(() => _most = _all),
                ),
            ],
          ),
        ),
      // A kind with nothing in it has no number above, and is said to be empty here.
      if (full.length < groups.length)
        Aside(
          QuietLine(
            [
              for (final one in groups)
                if (!full.contains(one)) t('group.${one['what']}'),
            ].join(' '),
          ),
        ),
    ]);
  }

  /// The page of the work names its office, whichever is in view.
  VoidCallback? _open(BuildContext context, Json order) => order['to'] == null
      ? null
      : anywhere(
          context,
          '${order['to']}?office=${mapOf(order['office'])['id']}',
          auth: widget.auth,
          filters: widget.filters,
        );

  List<PageAct> _acts(BuildContext context, MyWorkRepository work, _Asked one) {
    final strings = Strings.of(context);
    final open = _open(context, one.order);

    return [
      // A result is read before anything is done with it, so that comes first.
      if (one.what == 'to_review' && open != null)
        PageAct.asking(strings('workforce.work.yours.act.to_review'), (_) async => open()),
      ...mineActs(strings, work, widget.auth, one.order),
    ];
  }

  Widget _row(BuildContext context, MyWorkRepository work, _Asked one) {
    final strings = Strings.of(context);
    final order = one.order;
    final isRead = one.what == 'to_review' && _open(context, order) != null;
    final acts = _acts(context, work, one);
    // The row opens what is to be read. A button that did the same would say it twice.
    final first = isRead ? null : acts.firstOrNull;
    final others = acts.skip(1).toList();

    return OrderRow(
      lineOf(strings, order),
      isOwn: one.what == 'yours',
      usualStage: isRead ? order['stage'] : null,
      usualWhy: _isUsual(order) ? sentenceOf(strings, order['why']) : null,
      since: _sinceOf(context, order),
      tap: (_) => _open(context, order),
      end: others.isEmpty ? null : ActsMark(others),
      children: [
        if (order['note'] case final String note when note.isNotEmpty) ProseText(isolated(note)),
        if (order['accepted_at'] != null)
          QuietLine(
            strings('workforce.people.mine.accepted', {
              'when': momentOf(context, order['accepted_at']),
            }),
          ),
        if (first != null)
          Padding(
            padding: const EdgeInsets.only(top: Space.one),
            child: ActBar(first: first, firm: false),
          ),
      ],
    );
  }
}

/// One piece of work and the kind it is asked under.
typedef _Asked = ({String what, Json order});

/// That somebody has to look at it is what every review is asked for. One that did not pass its checks says so.
bool _isUsual(Json order) => mapOrNull(order['why'])?['key'] == 'somebody_looks_at_it';

String? _sinceOf(BuildContext context, Json order) => order['since'] == null
    ? null
    : sinceSaid(
        context,
        order['since'],
        LastAnswers.now().toUtc().toIso8601String(),
        isAfter: true,
      );

// ─── What is asked, a line for each kind ───

class _Kinds extends StatelessWidget {
  const _Kinds(this.groups, {required this.chosen, required this.onChoose, this.grip});

  final List<Json> groups;
  final String? chosen;

  /// Null where there is one kind alone.
  final ValueChanged<String>? onChoose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    title: Strings.of(context)('workforce.people.mine.asked'),
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in groups) _line(context, one),
          if (grip case final cut?) AboveGrip(cut),
        ],
      ),
    ),
  );

  Widget _line(BuildContext context, Json group) {
    final strings = Strings.of(context);
    final what = '${group['what']}';
    final isBack = chosen != null && chosen != what && groups.any((one) => one['what'] == chosen);
    final waiting = <Object?, (Somebody, int)>{};
    if (what != 'yours') {
      for (final order in rowsOf(group['orders'])) {
        if (Somebody.from(order['who']) case final who?) {
          final id = mapOf(order['who'])['id'];
          waiting[id] = (who, (waiting[id]?.$2 ?? 0) + 1);
        }
      }
    }
    final hue = switch (what) {
      'asks_you' => context.hues.amber,
      'to_review' => context.hues.sky,
      'declined' || 'stands_still' => context.hues.coral,
      _ => context.hues.teal,
    };

    return Semantics(
      button: onChoose != null,
      selected: chosen == what,
      child: InkWell(
        onTap: onChoose == null ? null : () => onChoose!(what),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Opacity(
          opacity: isBack ? 0.45 : 1,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: [
                ConstrainedBox(
                  constraints: BoxConstraints(minWidth: MediaQuery.textScalerOf(context).scale(38)),
                  child: Text(
                    countOf(context, group['total']),
                    style: (groups.length == 1 ? FigureSize.lead : FigureSize.high).style(context),
                  ),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.two,
                    children: [
                      Text(
                        inLanguage(strings, group['label'], group['label_ar']) ?? '',
                        style: context.type.titleSmall,
                      ),
                      if (waiting.isNotEmpty)
                        Wrap(
                          spacing: Space.two,
                          runSpacing: Space.two,
                          children: [
                            for (final (who, count) in waiting.values)
                              Column(
                                mainAxisSize: MainAxisSize.min,
                                spacing: 4,
                                children: [
                                  Semantics(
                                    label: '${who.name(strings)}: $count',
                                    child: WhoFace(who, size: 38, isMarked: false),
                                  ),
                                  Row(
                                    mainAxisSize: MainAxisSize.min,
                                    spacing: 3,
                                    children: [
                                      for (var n = 0; n < count.clamp(1, 5); n++)
                                        Container(
                                          width: 6,
                                          height: 6,
                                          decoration: BoxDecoration(
                                            color: hue.hue,
                                            shape: BoxShape.circle,
                                          ),
                                        ),
                                    ],
                                  ),
                                ],
                              ),
                          ],
                        ),
                    ],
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

// ─── What comes first, with its act ───

class _First extends StatelessWidget {
  const _First(this.one, {required this.acts, required this.open, this.kind, this.grip});

  final _Asked one;

  /// What is asked of the reader here, where more than one kind waits.
  final Json? kind;
  final List<PageAct> acts;
  final VoidCallback? open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final order = lineOf(strings, one.order);
        final office = mapOf(order['office']);
        final who = Somebody.from(order['who']);
        final note = order['note'] as String?;
        final name = Headline(strings('workforce.people.mine.first'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: name) else name,
            InkWell(
              onTap: open,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(
                    isolated(inLanguage(strings, order['title'], order['title_ar']) ?? ''),
                    style: context.type.titleLarge,
                  ),
                  if (note != null && note.isNotEmpty)
                    ProseText(isolated(note), style: context.type.bodyLarge),
                  if (together(strings, [
                        ?inLanguage(strings, kind?['label'], kind?['label_ar']),
                        standsSaid(context, order, withStage: !_isUsual(order)),
                      ])
                      case final stands when stands.isNotEmpty)
                    Text(stands, style: context.type.bodyMedium),
                  if (!_isUsual(order))
                    if (sentenceOf(strings, order['why']) case final why?)
                      ProseText(why, style: context.type.bodyMedium),
                  Text(
                    [
                      together(strings, [
                        if (who != null && one.what != 'yours') isolated(who.name(strings)),
                        ?_sinceOf(context, order),
                      ]),
                      isolated(inLanguage(strings, office['name'], office['name_ar']) ?? ''),
                      if (order['accepted_at'] != null)
                        strings('workforce.people.mine.accepted', {
                          'when': momentOf(context, order['accepted_at']),
                        }),
                    ].where((line) => line.isNotEmpty).join('\n'),
                    style: context.type.bodySmall,
                  ),
                  if (order['steps_known'] != null)
                    StepsDone(
                      done: (order['steps_done'] as num?)?.toInt(),
                      known: (order['steps_known'] as num?)?.toInt(),
                    ),
                ],
              ),
            ),
            if (acts.isNotEmpty)
              ActBar(first: acts.first, others: acts.sublist(1))
            else if (open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  strings('workforce.people.mine.open'),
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
