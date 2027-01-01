/// What was tried in advertising. What did it show, and which one wants somebody now? Those that were read lead, each as the
/// span its difference lies in; the one that is over and unread grips in, then what runs along its days, and all of them by name.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/advertising_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../core/formats.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'experiment_parts.dart';
import 'trial_drawings.dart';

/// So many spans are read at a glance on a phone. The rest stand in the list.
const _most = 3;

const _states = ['running', 'ended', 'drafted', 'read'];

class ExperimentsScreen extends StatelessWidget {
  const ExperimentsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state`, as a link named it.
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.experiments',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final desk = AdvertisingRepository(subject.desk);
      final entity = subject.companies.single['id'];
      final acts = (auth.user?.can('enterprise.improve') ?? false)
          ? ExperimentActs(strings, desk)
          : null;
      String t(String key, [Map<String, Object?>? args]) => adSay(strings, key, args);
      VoidCallback? open(Json one) => enterpriseLink(
        context,
        '/enterprise/marketing/experiments/${one['id']}?entity=$entity',
        auth: auth,
        filters: filters,
      );

      return [
        Sides.led([
          AsyncSection<(Json, Json, Json)>(
            key: ValueKey('leads${subject.desk}'),
            rows: 5,
            panel: true,
            called: t('showed'),
            load: () => (
              desk.experiments(const {'state': 'read'}, 1),
              desk.experiments(const {'state': 'ended'}, 1),
              desk.experiments(const {'state': 'running'}, 1),
            ).wait,
            builder: (context, told) => _Leads(told.$1, told.$2, told.$3, acts: acts, open: open),
          ),
          CenterList(
            key: ValueKey('all${subject.desk}'),
            title: t('pages.experiments'),
            start: start,
            filters: [
              FormAsk.choice('state', t('state'), [
                for (final one in _states) (one, t('states.$one'), null),
              ]),
            ],
            ask: desk.experiments,
            counted: (_, total) => '${t('noun')}: $total',
            none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'nothingTried'),
            firstStep: (_) => acts == null
                ? ProseText(t('nothingTriedShows'))
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      ProseText(t('nothingTriedShows')),
                      ActBar(first: acts.write(), isStep: true),
                    ],
                  ),
            stays: ({required isMissing}) => switch (acts?.write()) {
              final write? => ActBar(others: [write], firm: false),
              _ => null,
            },
            together: (rows, _) => _All(rows, open: open, write: acts?.write()),
            row: (one) => const SizedBox.shrink(),
          ),
        ]),
      ];
    },
  );
}

/// What was shown, what waits to be read, and what runs. Nothing of it where there is nothing yet: the list says so.
class _Leads extends StatelessWidget {
  const _Leads(this.read, this.ended, this.running, {required this.acts, required this.open});

  final Json read;
  final Json ended;
  final Json running;
  final ExperimentActs? acts;
  final VoidCallback? Function(Json one) open;

  static List<Json> _those(Json told, String state) => [
    for (final one in rowsOf(told['data']))
      if (one['state'] == state) one,
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final today = Formats.apiDate(DateTime.now());
    final shown = [
      for (final one in _those(read, 'read'))
        if (isCompared(one) && one['verdict'] != 'too_little') one,
    ].take(_most).toList();
    final waits = _those(ended, 'ended').firstOrNull;
    final runs = _those(running, 'running').firstOrNull;
    if (shown.isEmpty && waits == null && runs == null) return const SizedBox.shrink();

    Widget lead(Cuts? grip) => shown.isEmpty
        ? _running(context, runs!, today, rank: Rank.lead, grip: grip)
        : _shown(context, shown, grip);
    Widget waiting(Cuts? grip) => NextOfTrial(
      waits!,
      today: today,
      acts: acts,
      link: null,
      title: adSay(strings, 'endedNotRead'),
      onOpen: open(waits),
      grip: grip,
    );
    final hasLead = shown.isNotEmpty || runs != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (hasLead && waits != null && Gripping.isFor(context))
          Gripping(above: lead, below: waiting)
        else ...[
          if (hasLead) lead(null),
          if (waits != null) waiting(null),
        ],
        if (runs != null && shown.isNotEmpty) _running(context, runs, today),
      ],
    );
  }

  Widget _shown(BuildContext context, List<Json> shown, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => adSay(strings, key, args);
    final scale = SpanScale(shown);
    final all = int.tryParse('${mapOf(read['meta'])['total']}') ?? shown.length;

    return Tile(
      title: t('showed'),
      about: all > shown.length ? t('latestOf', {'n': shown.length, 'all': all}) : null,
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in shown)
              EntryRow(
                name: isolated('${one['title']}'),
                about: t('verdicts.${one['verdict']}'),
                figure: differenceOf(context, one),

                beneath: Padding(
                  padding: const EdgeInsets.only(top: Space.two),
                  child: SpanLane(one, scale),
                ),
                onTap: open(one),
              ),
            SpanAxis(scale),
            AboveGrip(
              grip,
              child: Padding(
                padding: const EdgeInsets.only(top: Space.three),
                child: HowCompared(shown),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _running(
    BuildContext context,
    Json one,
    String today, {
    Rank rank = Rank.usual,
    Cuts? grip,
  }) => Tile(
    title: adSay(Strings.of(context), 'runsNow'),
    rank: rank,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          EntryRow(name: isolated('${one['title']}'), goesOn: true, onTap: open(one)),
          DaysOfTrial(one, today: today),
          if (grip != null) AboveGrip(grip),
        ],
      ),
    ),
  );
}

/// All of them by name: when, how they were compared and what was seen. The state most of them share is said once.
class _All extends StatelessWidget {
  const _All(this.rows, {required this.open, required this.write});

  final List<Json> rows;
  final VoidCallback? Function(Json one) open;
  final PageAct? write;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => adSay(strings, key);
    final usual = _states
        .where((state) => rows.where((one) => one['state'] == state).length * 2 > rows.length)
        .where((_) => rows.length > 2)
        .firstOrNull;

    return RowPanel(
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(
            [
              if (usual != null)
                strings('enterprise.ground.usualRow', {
                  'label': t('state'),
                  'value': t('states.$usual'),
                }),
              t('chanceOnly'),
            ].join(' '),
            style: context.type.bodySmall,
          ),
          if (write != null) ActBar(others: [write!]),
        ],
      ),
      children: [
        for (final one in rows)
          EntryRow(
            name: isolated('${one['title']}'),
            about: [
              tryDays(context, one),
              together(strings, [
                t(
                  one['result'] == null ? 'controls.${one['control']}' : 'results.${one['result']}',
                ),
                if (one['verdict'] != null) amidLine(t('verdicts.${one['verdict']}')),
              ]),
              if (hasEndedEarly(one)) t('endedBefore'),
            ].join('\n'),
            state: one['state'] == usual
                ? null
                : NewsMark(
                    t('states.${one['state']}'),
                    news: one['state'] == 'ended' ? News.watch : News.calm,
                  ),
            goesOn: true,
            onTap: open(one),
          ),
      ],
    );
  }
}
