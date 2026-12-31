/// One plan: how far it has come and what waits for this reader, then its goals and its work, and beside them what it is
/// about, what it rests on, what became of it and its versions.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/states.dart';
import '../../workforce/parts/behind_it.dart' show BehindIt;
import '../parts/record.dart';
import '../strategy_page.dart';
import 'goals_part.dart';
import 'plan_acts.dart';
import 'plan_beside.dart';
import 'plan_frame.dart';
import 'plan_lead.dart';
import 'plan_versions.dart';
import 'plans_words.dart';
import 'work_part.dart';

const _parts = ['goals', 'work', 'doubts', 'reviews', 'links', 'versions'];

class PlanScreen extends StatefulWidget {
  const PlanScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// `{'version': '2', 'tab': 'versions'}` as a link names them.
  final Map<String, String> at;

  @override
  State<PlanScreen> createState() => _PlanScreenState();
}

class _PlanScreenState extends State<PlanScreen> {
  late int? _version = int.tryParse(widget.at['version'] ?? '');

  /// The part a link or a press leads to: it comes directly after what leads, and stands open.
  late String? _part = _parts.contains(widget.at['tab']) ? widget.at['tab'] : null;

  /// How the goals of a version stand, asked for once by all who draw them.
  final _cards = <String, Future<Json>>{};

  void _show(int version, {String? tab}) => setState(() {
    _version = version;
    _part = tab;
  });

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.plan',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = PlansDesk(widget.auth, widget.filters, subject);

      return [
        RecordSection(
          key: ValueKey(_version),
          shape: const LeadShape(),
          load: () => _read(desk),
          builder: (context, read) => _whole(
            context,
            ShownPlan(
              mapOf(read['plan']),
              difference: mapOrNull(read['difference']),
              desk: desk,
              onShow: _show,
            ),
          ),
        ),
      ];
    },
  );

  /// The version, and what it changes where it would take the place of another: a yes is never offered
  /// before it is known whether it makes a target easier.
  Future<Json> _read(PlansDesk desk) async {
    _cards.clear();
    final plan = await desk.repository.plan(widget.id, version: _version);
    final from = besideOf(plan);
    if (from == null) return {'plan': plan};
    try {
      return {
        'plan': plan,
        'difference': await desk.repository.difference(widget.id, from: from, to: shownOf(plan)),
      };
    } on ApiException {
      return {'plan': plan};
    }
  }

  Future<Json> _cardOf(PlansDesk desk, Object? version) => _cards['$version'] ??= desk.repository
      .scorecard(widget.id, version)
      .onError((Object thrown, StackTrace trace) {
        // What failed is asked for again by whoever asks next.
        _cards.remove('$version');
        Error.throwWithStackTrace(thrown, trace);
      });

  Widget _whole(BuildContext context, ShownPlan shown) {
    final plan = shown.plan;
    final desk = shown.desk;
    final version = mapOf(plan['version']);
    final held = [
      for (final one in rowsOf(version['open']))
        if (one['is_in_the_way'] == true) one,
    ];
    final next = nextOf(context, shown, onPart: (part) => setState(() => _part = part));
    Widget lead([Cuts? grip]) =>
        PlanLead(plan, card: () => _cardOf(desk, version['version']), grip: grip);
    // What a press leads to takes the place of what asked for it.
    final isAsked = _part == 'reviews' && codeOf(version['state']) == 'in_force';
    final parts = {
      'goals': _goals(context, shown),
      'work': _work(context, shown),
      'doubts': PlanGrounds(plan, desk: desk, isOpen: _part == 'doubts'),
      'follow': RowPanel(
        title: Strings.of(context)('strategy.phone.plan.follow'),
        children: [
          FoldRow(
            name: say(context, 'reviews.title'),
            state: plan['has_open_review'] == true
                ? NewsMark(say(context, 'list.review'), news: News.watch)
                : null,
            isOpen: _part == 'reviews',
            within: (_) => PlanReviews(plan, desk: desk, onShow: _show),
          ),
          FoldRow(
            name: say(context, 'tabs.links'),
            about: say(context, 'links.subtitle'),
            isOpen: _part == 'links',
            within: (_) => PlanLinks(plan, desk: desk),
          ),
        ],
      ),
      'versions': PlanVersions(shown, isOpen: _part == 'versions'),
    };
    final first = switch (_part) {
      'reviews' || 'links' => 'follow',
      final part => part,
    };
    Widget kept(String part) =>
        KeyedSubtree(key: ValueKey('$part/${part == first ? _part : ''}'), child: parts[part]!);

    // What has to be settled comes before the step it holds up.
    final after = <Widget Function([Cuts?])>[
      if (held.isNotEmpty) ([grip]) => PlanHeld(held, grip: grip),
      if (!isAsked) ?next,
    ];
    // A version without work says so beside its goals, and has no panel of its own for that.
    final hasWork = rowsOf(version['initiatives']).isNotEmpty || version['withheld'] == true;

    return Sides([
      if (first == null && after.isNotEmpty && Gripping.isFor(context)) ...[
        Gripping(above: lead, below: after.first, share: 0.4),
        for (final one in after.skip(1)) one(),
      ] else ...[
        lead(),
        if (first != null) kept(first),
        for (final one in after) one(),
      ],
      for (final part in const ['goals', 'work'])
        if (part != first && (part == 'goals' || hasWork)) kept(part),
      Aside(
        BehindIt.of(
          'plan',
          idOf(plan['id']),
          auth: desk.auth,
          filters: desk.filters,
          child: PlanAbout(plan, desk: desk),
        ),
      ),
      for (final part in const ['doubts', 'follow', 'versions'])
        if (part != first) Aside(kept(part)),
    ]);
  }

  /// The objectives, each with a light for every key result it is known by. Open, it holds them on their lines.
  Widget _goals(BuildContext context, ShownPlan shown) {
    final desk = shown.desk;
    final version = mapOf(shown.plan['version']);
    final themes = rowsOf(version['themes']);
    final objectives = rowsOf(version['objectives']);
    final isInForce =
        codeOf(shown.plan['state']) == 'in_force' && codeOf(version['state']) == 'in_force';
    final ofThemes = themes.isEmpty
        ? EntryRow(name: say(context, 'goals.themes'), about: say(context, 'goals.noThemes'))
        : FoldRow(
            name: say(context, 'goals.themes'),
            about: listed(context, [for (final one in themes) asSaid(one['name'])]),
            isOpen: _part == 'goals',
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final one in themes)
                  EntryRow(
                    name: asSaid(one['name']) ?? '',
                    about: [
                      if (one['priority'] case final num first)
                        '${say(context, 'form.priority')}: '
                            '${say(context, 'form.priorities.${first.toInt()}')}',
                      ?asSaid(one['why']),
                    ].join('\n'),
                  ),
              ],
            ),
          );

    return objectives.isEmpty
        ? RowPanel(
            title: say(context, 'goals.title'),
            foot: PageNote(
              version['withheld'] == true
                  ? withheldNote(context)
                  : [
                      say(context, 'goals.none'),
                      if (rowsOf(version['initiatives']).isEmpty) say(context, 'work.none'),
                    ].join(' '),
            ),
            children: [ofThemes],
          )
        : AsyncSection<Json>(
            key: ValueKey('goals/${version['version']}'),
            rows: 3,
            panel: true,
            load: () => _cardOf(desk, version['version']),
            builder: (context, card) => RowPanel(
              title: say(context, 'goals.title'),
              foot: switch ([
                ?sentence(context, card['note']),
                if (isWithheld(card['withheld'])) withheldNote(context),
              ]) {
                [] => null,
                final said => PageNote(said.join('\n')),
              },
              children: [
                for (final one in objectives)
                  ObjectiveRow(
                    one,
                    scorecard: card,
                    themes: themes,
                    plan: widget.id,
                    version: version['version'],
                    desk: desk,
                    // What happened is noted on the version in force alone.
                    notes: isInForce && desk.mayPrepare,
                    isOpen: _part == 'goals',
                  ),
                ofThemes,
              ],
            ),
          );
  }

  Widget _work(BuildContext context, ShownPlan shown) {
    final desk = shown.desk;
    final version = mapOf(shown.plan['version']);
    final isInForce =
        codeOf(shown.plan['state']) == 'in_force' && codeOf(version['state']) == 'in_force';

    return AsyncSection<Json>(
      key: ValueKey('work/${version['version']}'),
      rows: 4,
      panel: true,
      load: () => desk.repository.roadmap(widget.id, version['version']),
      builder: (context, roadmap) {
        // The version holds the whole of a calculation, with what each lever would change. The roadmap has
        // its cases alone.
        final whole = {
          for (final one in rowsOf(version['initiatives'])) one['key']: one['figures'],
        };

        return WorkRows(
          [
            for (final line in rowsOf(roadmap['lines']))
              {...line, 'figures': whole[line['key']] ?? line['figures']},
          ],
          title: say(context, 'work.title'),
          note: say(context, 'work.subtitle'),
          empty: say(context, 'work.none'),
          plan: widget.id,
          desk: desk,
          themes: rowsOf(version['themes']),
          objectives: rowsOf(version['objectives']),
          isWithheld: isWithheld(roadmap['withheld']),
          notes: isInForce && desk.mayPrepare,
          today: roadmap['today'],
        );
      },
    );
  }
}
