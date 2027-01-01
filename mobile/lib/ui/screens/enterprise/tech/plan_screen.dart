/// One plan: every item a house as wide as it weighs and as high as the steps it has to come through, under how far they
/// are together. What waits for somebody grips in, and under both the items stand one by one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/technology_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_page.dart';
import 'skyline.dart';
import 'tech_parts.dart';

class PlanScreen extends StatelessWidget {
  const PlanScreen(this.plan, {super.key, required this.auth, required this.filters});

  final int plan;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.project_plan',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        key: ValueKey('${subject.desk} $plan'),
        rows: 6,
        panel: true,
        load: () => TechnologyRepository(subject.desk).plan(plan),
        builder: (context, told) => _Plan(
          mapOf(told['data']),
          its: TechnologyRepository(subject.desk),
          mayPropose: mapOf(told['meta'])['may_propose'] == true,
          approvals: approvalsLink(
            context,
            subject.companies.single['id'],
            auth: auth,
            filters: filters,
          ),
        ),
      ),
    ],
  );
}

/// What somebody has to do next: say yes, say they saw it at work, or nothing here, since what would show it was never named.
enum _Next { answer, seen, named }

class _Plan extends StatefulWidget {
  const _Plan(this.one, {required this.its, required this.mayPropose, required this.approvals});

  final Json one;
  final TechnologyRepository its;
  final bool mayPropose;
  final VoidCallback? approvals;

  @override
  State<_Plan> createState() => _PlanState();
}

class _PlanState extends State<_Plan> {
  /// So many items are named beside the drawing.
  static const _most = 3;

  /// The house the finger is on.
  int? _at;

  Json get one => widget.one;
  late Strings strings;
  String t(String key, [Map<String, Object?>? args]) => techWord(strings, key, args);

  List<Json> get items => rowsOf(one['items']);
  bool get holds => stateOf(one) == 'holds';
  bool get mayAct => widget.mayPropose && holds;

  /// Done only once somebody saw it at work, and nobody has said so. What weighs most first.
  List<Json> get unseen => [
    for (final item in items)
      if (mapOf(item['needs'])['value'] == 'seen' &&
          item['seen'] == null &&
          item['is_done'] != true)
        item,
  ]..sort((a, b) => weightOf(b).compareTo(weightOf(a)));

  List<Json> get unnamed => [
    for (final item in items)
      if ((item['shown_by'] as List? ?? const []).isEmpty && item['is_done'] != true) item,
  ];

  static double weightOf(Json item) => double.tryParse('${item['weight']}') ?? 1;

  static FloorLook lookOf(Json step) => switch ((step['is_shown'], step['is_inferred'])) {
    (null, _) => FloorLook.untold,
    (true, true) => FloorLook.follows,
    (true, _) => FloorLook.shown,
    _ => FloorLook.open,
  };

  static const _words = {
    FloorLook.shown: 'shown',
    FloorLook.follows: 'inferred',
    FloorLook.open: 'not',
    FloorLook.untold: 'untold',
  };

  String stateOfItem(Json item) => t(switch (item['is_done']) {
    true => 'isDone',
    false => 'isOpen',
    _ => 'isUntold',
  });

  /// The steps of an item, those of one kind together.
  List<String> stepsOf(Json item) => [
    for (final MapEntry(key: look, value: word) in _words.entries)
      if ([
            for (final step in rowsOf(item['steps']))
              if (lookOf(step) == look) saidTitle(strings, step),
          ]
          case final its when its.isNotEmpty)
        t('stepsAs', {
          'state': t('stepWords.$word'),
          'steps': its.join(strings.isArabic ? '، ' : ', '),
        }),
  ];

  @override
  Widget build(BuildContext context) {
    strings = Strings.of(context);
    final next = one['approval_id'] != null
        ? _Next.answer
        : holds && unseen.isNotEmpty
        ? _Next.seen
        : holds && unnamed.isNotEmpty
        ? _Next.named
        : null;
    // What all of them are is said once, over them.
    final states = {for (final item in items) stateOfItem(item)};
    final usual = items.length > 1 && states.length == 1 ? states.single : null;

    return Sides.led([
      if (next == null)
        _lead(context, null)
      else if (Gripping.isFor(context))
        Gripping(
          above: (grip) => _lead(context, grip),
          below: (grip) => _waits(context, next, grip),
        )
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [_lead(context, null), _waits(context, next, null)],
        ),
      RowPanel(
        title: t('itemsOf', {'n': isolated('${items.length}')}),
        about: usual,
        children: [for (final item in items) _item(context, item, usual == null)],
      ),
      if (next != _Next.answer) _about(context),
    ]);
  }

  Widget _lead(BuildContext context, Cuts? grip) {
    final far = Metric.from(one['progress']);
    final isKnown = far.isRange || far.isAvailable;
    final basis = strings.isArabic
        ? far.basisAr ?? far.basis ?? far.detailAr ?? far.detail
        : far.basis ?? far.detail;
    String floorOf(Json item) => '${mapOf(item['needs'])['value']}';
    final steps = items.isEmpty ? const <Json>[] : rowsOf(items.first['steps']);
    final highest = [
      for (final item in items) steps.indexWhere((step) => step['key'] == floorOf(item)) + 1,
    ].fold(0, (most, own) => own > most ? own : most);
    final houses = [
      for (final item in items)
        (
          name: '${item['code']}',
          weight: weightOf(item),
          floors: [
            for (final step in rowsOf(
              item['steps'],
            ).take(steps.indexWhere((step) => step['key'] == floorOf(item)) + 1))
              lookOf(step),
          ],
          says: [isolated(_called(item)), stateOfItem(item), ...stepsOf(item)].join('. '),
        ),
    ];
    final looks = {for (final house in houses) ...house.floors};
    final read = _at == null || _at! >= items.length ? null : items[_at!];

    return Tile(
      title: t('built'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                NameText('${one['name']}', style: context.type.titleMedium),
                Text(
                  '${mapOf(one['project'])['name']}',
                  textDirection: directionOf('${mapOf(one['project'])['name']}'),
                  textAlign: readersEdge(context),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ],
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: AlignmentDirectional.centerStart,
                  child: Text(
                    isKnown ? farAs(far, strings: strings) : t('isUntold'),
                    // Drawn close, the last word of an Arabic line would fall into a second one.
                    style:
                        (isKnown ? FigureSize.lead.style(context) : FigureSize.lead.words(context))
                            .copyWith(letterSpacing: 0),
                    maxLines: 1,
                  ),
                ),
                if (basis != null && basis.isNotEmpty)
                  Text(basis, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
              ],
            ),
            if (highest > 0)
              Skyline(
                houses,
                floors: [for (final step in steps.take(highest)) saidTitle(strings, step)],
                chosen: _at,
                onChoose: (at) => setState(() => _at = at),
              ),
            if (read != null)
              Semantics(
                liveRegion: true,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    NameText('${read['title']}', style: context.type.titleSmall),
                    Text(
                      [stateOfItem(read), _needs(read)].join(' · '),
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                  ],
                ),
              ),
            AboveGrip(
              grip,
              child: looks.isEmpty
                  ? null
                  : FloorKey([
                      for (final MapEntry(key: look, value: word) in _words.entries)
                        if (looks.contains(look)) (look, t('stepWords.$word')),
                    ]),
            ),
          ],
        ),
      ),
    );
  }

  static String _called(Json item) => '${item['code']} ${item['title']}';

  String _needs(Json item) => [
    t('doneAt', {'step': saidTitle(strings, item['needs'])}),
    t('weightOf', {'n': isolated('${item['weight']}')}),
  ].join(' · ');

  Widget _waits(BuildContext context, _Next next, Cuts? grip) {
    final way = widget.approvals;
    final isMine = switch (next) {
      _Next.answer => way != null,
      _Next.seen => mayAct,
      _Next.named => false,
    };
    final named = switch (next) {
      _Next.answer => const <Json>[],
      _Next.seen => unseen,
      _Next.named => unnamed,
    };

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) {
          final body = context.type.bodyMedium;
          final small = context.type.bodySmall;
          // One more than that is named as well, and not counted.
          final beside = named.length > _most + 1 ? _most - 1 : _most;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(
                grip,
                child: Headline(switch (next) {
                  _Next.answer => saidTitle(strings, one['state']),
                  _Next.seen => t('nextUnseen'),
                  _Next.named => t('nothingNamed'),
                }),
              ),
              if (next == _Next.answer) ...[
                ProseText(isolated('${one['why']}'), style: body),
                Text(
                  [
                    ...signedBy(context, one),
                    t('version', {'n': isolated('${one['version']}')}),
                  ].join('\n'),
                  style: small,
                ),
                if (way != null)
                  Act(strings('legal.shared.openApprovals'), kind: ActKind.main, onPressed: way),
              ] else ...[
                if (named.isNotEmpty)
                  NameText('${named.first['title']}', style: FigureSize.head.words(context)),
                for (final item in named.skip(1).take(beside))
                  NameText('${item['title']}', style: body),
                if (named.length > beside + 1)
                  Text(t('andMore', {'n': isolated('${named.length - beside - 1}')}), style: small),
                if (next == _Next.seen && mayAct) ActBar(first: _see(named.first)),
                if (next == _Next.named || mayAct)
                  Text(t(next == _Next.seen ? 'seenMeans' : 'nothingNamedMeans'), style: small),
              ],
            ],
          );
        },
      ),
    );
  }

  /// An item: what is to be there, and under it how it came so far and who saw it.
  Widget _item(BuildContext context, Json item, bool saysState) {
    final seen = item['seen'];
    final shownBy = [
      for (final key in item['shown_by'] as List? ?? const [])
        if ('$key'.split(':') case [final kind, ...final which])
          '${t('kinds.$kind')} ${isolated(which.join(':'))}',
    ];
    final isDone = item['is_done'] == true;

    return FoldRow(
      name: '${item['title']}',
      about: [
        isolated('${item['code']}'),
        t('weightOf', {'n': isolated('${item['weight']}')}),
      ].join(' · '),
      state: saysState
          ? NewsMark(stateOfItem(item), news: isDone ? News.good : News.calm, isQuiet: isDone)
          : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Text(
            t('doneAt', {'step': saidTitle(strings, item['needs'])}),
            style: context.type.titleSmall,
          ),
          Text(stepsOf(item).join('\n'), style: context.type.bodyMedium),
          Text(
            shownBy.isEmpty
                ? t('nothingShows')
                : t('shownWith', {'what': shownBy.join(strings.isArabic ? '، ' : ', ')}),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
          if (seen != null)
            ProseText(
              t('seenBy', {
                'name': isolated('${mapOf(seen)['by']}'),
                'day': dayIn(context, mapOf(seen)['at']),
                'how': isolated('${mapOf(seen)['how']}'),
              }),
              style: context.type.bodyMedium,
            ),
          if (mayAct && seen == null) ActBar(others: [_see(item)], firm: false),
        ],
      ),
    );
  }

  /// Why there is this plan, since when, by whom, and the end of it.
  Widget _about(BuildContext context) => Tile(
    title: t('ofPlan'),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(isolated('${one['why']}'), style: context.type.bodyMedium),
          Text(
            [
              [
                saidTitle(strings, one['state']),
                t('version', {'n': isolated('${one['version']}')}),
                if (one['since'] != null) t('sinceDay', {'day': dayIn(context, one['since'])}),
                if (one['until'] != null) t('untilDay', {'day': dayIn(context, one['until'])}),
              ].join(' · '),
              ...signedBy(context, one),
            ].join('\n'),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
          if (mayAct) ActBar(others: [_end()], firm: false),
        ],
      ),
    ),
  );

  PageAct _see(Json item) => askAct(
    t('seenAct'),
    title: t('seenTitle'),
    record: isolated(_called(item)),
    body: t('seenMeans'),
    asks: () async =>
        (_) => [noteAsk('how', t('how'), hint: t('howHint'))],
    send: (answers) =>
        widget.its.saySeen(one['id'] as int, item['id'] as Object, '${answers['how']}'.trim()),
    done: t('seenSaid'),
  );

  PageAct _end() => askAct(
    t('end'),
    title: t('endTitle'),
    record: '${one['name']}',
    body: t('endPlanMeans'),
    danger: true,
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => widget.its.endPlan(one['id'] as int),
    done: t('ended'),
  );
}
