/// One plan for the day something is gone. What do we do now, who does it, and does it work? It is read in a fright: how
/// soon work goes on and the first three steps lead, what the plan wants next grips into them, and whoever is called comes
/// after. What a new version would change, the trials, and what is needed once a year follow.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import 'keep_parts.dart';
import 'plan_acts.dart';
import 'plan_parts.dart';

class PlanScreen extends StatelessWidget {
  const PlanScreen(this.plan, {super.key, required this.auth, required this.filters});

  final int plan;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.plan',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final keep = KeepRepository(subject.desk);
      final company = subject.companies.firstOrNull?['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$plan'),
          rows: 8,
          panel: true,
          load: () => keep.plan(plan),
          builder: (context, told) => _Plan(
            told,
            keep: keep,
            open: (link) => legalLink(context, link, auth: auth, filters: filters),
            approvals: approvalsLink(context, company, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

/// What the plan wants next: its name, the sentence, what is said beside it, and the acts.
typedef _Wants = ({
  String title,
  String says,
  String? more,
  PageAct? act,
  List<PageAct> others,
  VoidCallback? way,
  HueStep Function(Spectrum hues)? block,
  String? figure,
});

class _Plan extends StatelessWidget {
  const _Plan(this.one, {required this.keep, required this.open, required this.approvals});

  final Json one;
  final KeepRepository keep;
  final VoidCallback? Function(String? link) open;
  final VoidCallback? approvals;

  List<Json> get _versions => rowsOf(one['versions']);
  List<Json> get _trials => rowsOf(one['exercises']);
  bool get _isOver => one['is_over'] == true;
  bool get _mayKeep => one['may_keep'] == true && !_isOver;
  bool get _mayTry => _mayKeep && _versions.any((its) => its['from'] != null);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final now = versionThat(one, 'in_force');
    final (draft, waiting) = (versionThat(one, 'draft'), versionThat(one, 'waiting'));
    final coming = waiting ?? draft;
    final shown = now ?? coming;
    final (acts, form) = (PlanActs(strings, keep, one), PlanForm(strings, keep));
    final isDue = one['is_due'] == true;
    final undecided = _trials.where((its) => its['may_decide'] == true).firstOrNull;
    final wants = _wants(strings, acts, form);
    final isTrying = wants?.act?.label == t('trialDo');
    final isAsking = wants?.act?.label == t('askDo');
    final isDeciding = wants?.act?.label == t('decideDo');
    // Where something else waits first, a draft beside which nothing holds keeps its acts and its reason below.
    final isAside = draft != null && now == null && wants?.title != _draftOf(strings, draft);
    final steps = rowsOf(shown?['steps']);
    final others = [
      for (final its in _versions)
        if (its['id'] != shown?['id'] && its['id'] != coming?['id']) its,
    ];
    final rest = [
      if (_mayTry && !isTrying && _trials.isEmpty) acts.tried(),
      if (_mayKeep && coming == null && !(isDue && wants?.act != null && !isDeciding))
        form.write(one, now, isDraft: false),
      if (_mayKeep && isAside) ...[acts.ask(draft), form.write(one, draft, isDraft: true)],
      if (_mayKeep) ...[acts.handTo(), acts.end()],
    ];

    Widget lead(Cuts? grip) => shown == null
        ? LeadWords(
            isolated('${one['name']}'),
            name: _isOver ? saidBy(strings, one['state_title']) ?? t('pages.plan') : t('noneHolds'),
            about: _isOver ? _ended(strings) : null,
          )
        : WhatIsDone(
            shown,
            name: '${one['name']}',
            standing: now != null ? t('holds', {'n': '${now['version']}'}) : t('noneHolds'),
            isTried: now != null && one['is_tried'] == true,
            // What nobody tried is said beside it already where a trial is what comes next.
            state: now == null || one['is_tried'] == true || wants?.says == t('neverTriedMeans')
                ? null
                : NewsMark(t('neverTried'), news: News.watch),
            grip: grip,
          );

    return Sides.led([
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (wants != null && shown != null && Gripping.isFor(context))
            Gripping(above: lead, below: (grip) => _next(context, wants, grip))
          else ...[
            lead(null),
            // Of a plan that ended and has nothing in force the lead says all there is.
            if (wants != null && (shown != null || !_isOver)) _next(context, wants, null),
          ],
          if (WhoIsCalled.isFor(steps)) WhoIsCalled(steps),
        ],
      ),
      if (coming != null && now != null)
        WhatItChanges(
          coming,
          now,
          papers: _papersOf(strings, coming),
          acts: [
            if (_mayKeep && draft != null) ...[
              if (!isAsking) acts.ask(draft),
              form.write(one, draft, isDraft: true),
            ],
          ],
        ),
      if (_trials.isNotEmpty)
        Trials(
          _trials,
          versions: _versions,
          // How the last one went stands beside the steps already.
          isFirstOpen: wants?.block == null,
          papersOf: (its) => _papersOf(strings, its),
          decide: (its) =>
              its['may_decide'] == true && !(isDeciding && its['id'] == undecided?['id'])
              ? acts.decide(its)
              : null,
          write: _mayTry && !isTrying ? acts.tried() : null,
        ),
      _about(
        context,
        now,
        shown,
        rest,
        isDue: isDue && wants?.says != t('dueMeans'),
        aside: isAside ? draft : null,
      ),
      if (others.isNotEmpty) VersionsBefore(others),
    ]);
  }

  String _ended(Strings strings) => keepSay(strings, 'planOver', {
    'name': isolated('${one['ended_by'] ?? keepSay(strings, 'somebody')}'),
    'why': isolated('${one['ended_why']}'),
  });

  static String _draftOf(Strings strings, Json draft) =>
      keepSay(strings, 'draftOf', {'n': '${draft['version']}'});

  /// A step that waits for somebody comes before the day to look again, and that before a trial.
  _Wants? _wants(Strings strings, PlanActs acts, PlanForm form) {
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final now = versionThat(one, 'in_force');
    final (draft, waiting) = (versionThat(one, 'draft'), versionThat(one, 'waiting'));
    final undecided = _trials.where((its) => its['may_decide'] == true).firstOrNull;
    final last = _trials.firstOrNull;
    _Wants wants(
      String title,
      String says, {
      String? more,
      PageAct? act,
      List<PageAct> others = const [],
      VoidCallback? way,
      HueStep Function(Spectrum hues)? block,
      String? figure,
    }) => (
      title: title,
      says: says,
      more: more,
      act: act,
      others: others,
      way: way,
      block: block,
      figure: figure,
    );

    if (_isOver) {
      return wants(saidBy(strings, one['state_title']) ?? '', _ended(strings));
    }
    if (waiting != null) {
      return wants(
        saidBy(strings, waiting['standing_title']) ?? '',
        t('versionWaits', {'n': '${waiting['version']}'}),
        more: [
          if (now == null) t('becauseLine', {'text': isolated('${waiting['because']}')}),
          if (waiting['written_by'] != null)
            t('writtenBy', {'name': isolated('${waiting['written_by']}')}),
        ].join('\n'),
        way: approvals,
      );
    }
    if (undecided != null) {
      return wants(
        saidBy(strings, undecided['outcome_title']) ?? '',
        t('toDecide'),
        more: undecided['follows'] == null
            ? t('foundLine', {'text': isolated('${undecided['found']}')})
            : t('followsLine', {'text': isolated('${undecided['follows']}')}),
        act: acts.decide(undecided),
      );
    }
    if (one['is_due'] == true) {
      return wants(
        dayIn(strings, now?['review_on'] ?? one['review_on']) ?? t('reviewOn'),
        t('dueMeans'),
        act: !_mayKeep
            ? null
            : draft == null
            ? form.write(one, now, isDraft: false)
            : acts.ask(draft),
      );
    }
    if (draft != null) {
      return wants(
        _draftOf(strings, draft),
        t('draftSays'),
        more: now == null ? t('becauseLine', {'text': isolated('${draft['because']}')}) : null,
        act: _mayKeep ? acts.ask(draft) : null,
        others: [if (_mayKeep && now == null) form.write(one, draft, isDraft: true)],
      );
    }
    if (now != null && one['is_tried'] != true) {
      return wants(
        saidBy(strings, one['state_title']) ?? t('trials'),
        t('neverTriedMeans'),
        act: _mayTry ? acts.tried() : null,
      );
    }
    if (last == null) return null;

    return wants(
      saidBy(strings, last['outcome_title']) ?? '',
      listed(strings, [
        saidBy(strings, last['kind_title']) ?? '',
        dayIn(strings, last['on_day']) ?? '',
      ]),
      figure: last['took_minutes'] == null ? null : span(strings, last['took_minutes']),
      more: t('foundLine', {'text': isolated('${last['found']}')}),
      block: hueOfOutcome(last['outcome']),
    );
  }

  Widget _next(BuildContext context, _Wants wants, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: wants.act != null || wants.way != null ? Rank.signal : Rank.usual,
      block: wants.block,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(wants.title)),
            if (wants.figure case final figure?)
              Text(figure, style: FigureSize.high.words(context)),
            ProseText(
              wants.says,
              style: wants.figure == null ? FigureSize.head.words(context) : null,
            ),
            if (wants.more case final more? when more.isNotEmpty) ProseText(more),
            if (wants.way case final way?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  strings('legal.shared.openApprovals'),
                  kind: ActKind.main,
                  onPressed: way,
                ),
              ),
            if (wants.act != null || wants.others.isNotEmpty)
              ActBar(first: wants.act, others: wants.others),
          ],
        ),
      ),
    );
  }

  List<Widget> _papersOf(Strings strings, Json version) => [
    for (final paper in rowsOf(version['papers']))
      if (open(paper['link'] as String?) case final open?)
        EntryRow(
          name: paperNamed(strings, paper),
          about: keepSay(strings, 'papers'),
          goesOn: true,
          onTap: open,
        )
      else
        EntryRow(name: paperNamed(strings, paper), about: keepSay(strings, 'papers')),
  ];

  /// What is needed once a year: what for, whose, since when and until when, in whose words and by which papers.
  Widget _about(
    BuildContext context,
    Json? now,
    Json? shown,
    List<PageAct> rest, {
    required bool isDue,
    Json? aside,
  }) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);

    return Tile(
      title: t('whatHolds'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          Pairs([
            (t('planFor'), isolated(saidBy(strings, one['for']) ?? '')),
            if (one['owner'] != null) (t('owner'), isolated('${one['owner']}')),
            if (now != null) ...[
              (t('since'), dayIn(strings, now['from']) ?? ''),
              (t('reviewOn'), dayIn(strings, now['review_on']) ?? ''),
              if (now['decided_by'] != null) (t('approvedBy'), isolated('${now['decided_by']}')),
              if (now['because'] != null) (t('whyWritten'), isolated('${now['because']}')),
            ],
          ]),
          if (isDue) ProseText(t('dueMeans')),
          if (aside != null)
            ProseText(
              [
                '${_draftOf(strings, aside)}. ${t('draftSays')}',
                t('becauseLine', {'text': isolated('${aside['because']}')}),
              ].join('\n'),
            ),
          if (shown?['says'] != null) ProseText('${shown!['says']}'),
          if (shown != null) ..._papersOf(strings, shown),
          Text(t('peopleDoIt'), style: context.type.bodySmall),
          if (rest.isNotEmpty) ActBar(others: rest),
        ],
      ),
    );
  }
}
