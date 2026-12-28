/// One plan: the version that is shown with how it stands and what can be done with it, and beneath it what
/// it is about, its goals, its work, what it takes for granted, its reviews, what hangs on it, its versions.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/listing.dart' show CenterTabs;
import '../parts/record.dart';
import '../strategy_page.dart';
import '../../workforce/parts/behind_it.dart' show BehindIt;
import 'goals_part.dart';
import 'plan_beside.dart';
import 'plan_frame.dart';
import 'plan_versions.dart';
import 'plans_words.dart';
import 'work_part.dart';

const _tabs = ['about', 'goals', 'work', 'doubts', 'reviews', 'links', 'versions'];

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'top.$key', args);

/// Another version of the same plan, and the part of the page it opens on.
typedef ShowVersion = void Function(int version, {String? tab});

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
  late String _tab = _tabs.contains(widget.at['tab']) ? widget.at['tab']! : _tabs.first;

  void _show(int version, {String? tab}) => setState(() {
    _version = version;
    _tab = tab ?? _tab;
  });

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.plan',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = PlansDesk(widget.auth, widget.filters, subject);

      return [
        RecordSection(
          key: ValueKey(_version),
          load: () => _read(desk),
          builder: (context, read) => _Plan(
            mapOf(read['plan']),
            difference: mapOrNull(read['difference']),
            desk: desk,
            tab: _tab,
            onTab: (tab) => setState(() => _tab = tab),
            onShow: _show,
          ),
        ),
      ];
    },
  );

  /// The version, and what it changes where it would take the place of another: a yes is never offered
  /// before it is known whether it makes a target easier.
  Future<Json> _read(PlansDesk desk) async {
    final plan = await desk.repository.plan(widget.id, version: _version);
    final from = besideOf(plan);
    if (from == null) return {'plan': plan};
    try {
      return {
        'plan': plan,
        'difference': await desk.repository.difference(widget.id, from: from, to: _shownOf(plan)),
      };
    } on ApiException {
      return {'plan': plan};
    }
  }
}

int _shownOf(Json plan) => (mapOf(plan['version'])['version'] as num).toInt();

/// The version in force, where the one on the screen would take its place.
int? besideOf(Json plan) {
  final force = (plan['version_in_force'] as num?)?.toInt();
  final version = mapOf(plan['version']);

  return const {'draft', 'waiting'}.contains(codeOf(version['state'])) &&
          force != version['version']
      ? force
      : null;
}

class _Plan extends StatelessWidget {
  const _Plan(
    this.plan, {
    required this.difference,
    required this.desk,
    required this.tab,
    required this.onTab,
    required this.onShow,
  });

  final Json plan;

  /// Against what is in force. Null where nothing is, or where it could not be read.
  final Json? difference;
  final PlansDesk desk;
  final String tab;
  final ValueChanged<String> onTab;
  final ShowVersion onShow;

  int get _id => (plan['id'] as num).toInt();
  Json get _version => mapOf(plan['version']);

  bool get _isInForce =>
      codeOf(plan['state']) == 'in_force' && codeOf(_version['state']) == 'in_force';

  /// What happened is noted on the version in force alone.
  bool get _notes => _isInForce && desk.mayPrepare;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      BehindIt.of(
        'plan',
        idOf(plan['id']),
        auth: desk.auth,
        filters: desk.filters,
        child: _top(context),
      ),
      CenterTabs(
        tabs: [for (final one in _tabs) (one, say(context, 'tabs.$one'))],
        value: tab,
        onChanged: onTab,
      ),
      ...switch (tab) {
        'goals' => _goals(context),
        'work' => [_work(context)],
        'doubts' => [PlanDoubts(plan, desk: desk)],
        'reviews' => [PlanReviews(plan, desk: desk, onShow: onShow)],
        'links' => [PlanLinks(plan, desk: desk)],
        'versions' => [PlanVersions(plan, difference: difference, desk: desk, onShow: onShow)],
        _ => [PlanFrame(plan, desk: desk)],
      },
    ],
  );

  List<Widget> _goals(BuildContext context) {
    final themes = rowsOf(_version['themes']);
    final objectives = rowsOf(_version['objectives']);

    return [
      RowsCard(
        title: say(context, 'goals.themes'),
        empty: say(context, 'goals.noThemes'),
        rows: [
          for (final one in themes)
            RowTile(
              title: asSaid(one['name']) ?? '',
              lines: [
                if (one['priority'] case final num first)
                  '${say(context, 'form.priority')}: '
                      '${say(context, 'form.priorities.${first.toInt()}')}',
                asSaid(one['why']),
              ],
            ),
        ],
      ),
      if (objectives.isEmpty)
        SectionCard(
          title: say(context, 'goals.title'),
          child: ProseText(
            _version['withheld'] == true ? withheldNote(context) : say(context, 'goals.none'),
          ),
        )
      else
        AsyncSection<Json>(
          key: ValueKey('goals/${_version['version']}'),
          rows: 6,
          load: () => desk.repository.scorecard(_id, _version['version']),
          builder: (context, card) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (sentence(context, card['note']) case final note?) PageNote(note),
              GoalCards(
                objectives: objectives,
                scorecard: card,
                themes: themes,
                plan: _id,
                version: _version['version'],
                desk: desk,
                notes: _notes,
              ),
            ],
          ),
        ),
    ];
  }

  Widget _work(BuildContext context) => AsyncSection<Json>(
    key: ValueKey('work/${_version['version']}'),
    rows: 6,
    load: () => desk.repository.roadmap(_id, _version['version']),
    builder: (context, roadmap) {
      // The version holds the whole of a calculation, with what each lever would change. The roadmap has
      // its cases alone.
      final whole = {for (final one in rowsOf(_version['initiatives'])) one['key']: one['figures']};

      return WorkRows(
        [
          for (final line in rowsOf(roadmap['lines']))
            {...line, 'figures': whole[line['key']] ?? line['figures']},
        ],
        title: say(context, 'work.title'),
        note: say(context, 'work.subtitle'),
        empty: say(context, 'work.none'),
        plan: _id,
        desk: desk,
        themes: rowsOf(_version['themes']),
        objectives: rowsOf(_version['objectives']),
        isWithheld: isWithheld(roadmap['withheld']),
        notes: _notes,
        today: roadmap['today'],
      );
    },
  );

  // How the version stands, and what can be done with it.

  List<Json> get _easier => rowsOf(difference?['easier_targets']);

  /// Goals under the same name that are not the same goal any more.
  List<Json> get _otherwise => rowsOf(difference?['measured_otherwise']);

  /// It would take the place of another, and what it changes could not be read.
  bool get _isUnread => besideOf(plan) != null && difference == null;

  /// `12000 2027-06-30`, as the server compares two targets, in the words of the page.
  String _goal(BuildContext context, Object? key, Object? told) {
    final [amount, ...rest] = '$told'.split(' ');

    return _t(context, 'goal', {
      'amount': amountOf(amount, goalOf(_version, key)) ?? notKnown(context),
      'day': isolated(dayOf(context, rest.firstOrNull) ?? notKnown(context)),
    });
  }

  Widget _top(BuildContext context) {
    final version = _version;
    final state = codeOf(version['state']);
    final may = mapOf(version['may']);
    final ended = mapOrNull(plan['ended']);
    final origin = mapOf(version['origin']);
    final madeAt = moment(context, version['made_at']);
    final madeBy = asSaid(version['made_by']);
    final (first, others) = _acts(context);
    final isTheirs = may['is_among_its_writers'] == true && !desk.isOwner;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Semantics(
            header: true,
            child: ProseText(
              asSaid(version['name']) ?? '',
              style: Theme.of(context).textTheme.headlineSmall,
            ),
          ),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              StateChip(
                _t(context, 'planIs', {'state': codeSaid(context, plan['state'])}),
                signalOfVersion(codeOf(plan['state'])),
              ),
              if (state != codeOf(plan['state']))
                StateChip(
                  _t(context, 'versionIs', {'state': codeSaid(context, version['state'])}),
                  signalOfVersion(state),
                ),
            ],
          ),
          PageNote(
            formatsOf(context).facts([
              _t(context, 'version', {'n': isolated('${version['version']}')}),
              if (origin['value'] != 'person') codeSaid(context, origin),
              if (madeBy != null)
                _t(context, 'madeBy', {'name': madeBy, 'at': isolated(madeAt ?? '')})
              else if (madeAt != null)
                isolated(madeAt),
            ]),
          ),
          for (final (label, other) in _others(context)) LinkLine(label, () => onShow(other)),
          if (asSaid(version['decided_by']) case final name?) ...[
            PageNote(
              _t(context, 'decided', {
                'name': name,
                'at': isolated(moment(context, version['decided_at']) ?? notKnown(context)),
              }),
            ),
            if (version['decision_note'] case final String note when note.isNotEmpty)
              QuoteText(note),
          ],
          if (ended != null) ...[
            PageNote(
              _t(context, 'endedBy', {
                'name': asSaid(ended['by']) ?? notKnown(context),
                'at': isolated(moment(context, ended['at']) ?? notKnown(context)),
              }),
            ),
            if (ended['because'] case final String why when why.isNotEmpty) QuoteText(why),
          ],
          if (version['withheld'] == true)
            NoteBox(tone: Urgency.info, lines: [_t(context, 'withheld')]),
          ..._warnings(context),
          if (may['answer'] == true && isTheirs) PageNote(_t(context, 'oneOfTheWriters')),
          if (state == 'waiting' && desk.mayApprove && version['digest'] == null)
            PageNote(_t(context, 'cannotSeeAll')),
          if (first != null || others.isNotEmpty)
            ActBar(
              key: ValueKey('${version['version']}/$state/${version['revision']}'),
              first: first,
              others: others,
            ),
        ],
      ),
    );
  }

  /// What a yes would do to the goals. It stands on the page and over the button again.
  List<Widget> _warnings(BuildContext context) => [
    if (_easier.isNotEmpty)
      NoteBox(
        tone: Urgency.warning,
        title: _t(context, 'easier'),
        lines: [
          for (final one in _easier)
            _t(context, 'easierOne', {
              'name': asSaid(one['name']),
              'was': _goal(context, one['key'], one['was']),
              'now': _goal(context, one['key'], one['now']),
            }),
        ],
      ),
    if (_otherwise.isNotEmpty)
      NoteBox(
        tone: Urgency.warning,
        title: _t(context, 'otherwise'),
        lines: [
          for (final one in _otherwise)
            _t(context, 'otherwiseOne', {
              'name': asSaid(one['name']),
              'what': listed(context, [
                for (final field in listOf(one['fields'])) say(context, 'difference.fields.$field'),
              ]),
            }),
        ],
      ),
    if (difference?['withheld'] == true)
      NoteBox(tone: Urgency.warning, lines: [_t(context, 'differenceWithheld')]),
    if (_isUnread) NoteBox(tone: Urgency.warning, lines: [_t(context, 'differenceUnread')]),
  ];

  List<(String, int)> _others(BuildContext context) {
    final shown = _shownOf(plan);
    final draft = rowsOf(plan['versions'])
        .where((one) => codeOf(one['state']) == 'draft' && one['version'] != shown)
        .firstOrNull;

    return [
      for (final (key, other) in [
        ('toForce', plan['version_in_force']),
        ('toWaiting', plan['waiting_version']),
        ('toDraft', draft?['version']),
      ])
        if (other is num && other != shown) (_t(context, key), other.toInt()),
    ];
  }

  (PageAct?, List<PageAct>) _acts(BuildContext context) {
    final version = _version;
    final may = mapOf(version['may']);
    final number = version['version'];
    final repository = desk.repository;
    final isOver = const {'ended', 'replaced'}.contains(codeOf(plan['state']));
    final hasDraft = rowsOf(plan['versions']).any((one) => codeOf(one['state']) == 'draft');
    final digest = version['digest'];
    String t(String key, [Map<String, Object?>? args]) => _t(context, key, args);

    PageAct act(
      String key,
      Future<Json> Function(Json answers) send, {
      required String done,
      String? title,
      String? body,
      List<Widget> head = const [],
      bool danger = false,
      String? asks,
    }) {
      // What was just written or approved is what stands on the screen next.
      Object? next;

      return askAct(
        t(key),
        title: title,
        body: body,
        head: head,
        danger: danger,
        asks: () async =>
            (_) => [
              if (asks != null)
                noteAsk(
                  'because',
                  asks,
                  hint: Strings.of(context)('strategy.parts.decision.reasonHint'),
                ),
            ],
        send: (answers) async => next = mapOf((await send(answers))['version'])['version'],
        done: t(done),
        after: () {
          if (next case final num shown when shown != number) onShow(shown.toInt());
        },
      );
    }

    final why = Strings.of(context)('strategy.parts.decision.reason');
    String because(Json answers) => typedIn(answers['because']) ?? '';

    final yes =
        may['answer'] == true &&
            digest is String &&
            (may['is_among_its_writers'] != true || desk.isOwner)
        ? act(
            'approve',
            (_) => repository.approve(_id, number, digest: digest),
            title: t('approveTitle', {'name': asSaid(version['name'])}),
            body: t('approveBody'),
            head: _warnings(context),
            done: 'approved',
          )
        : null;
    final submit = may['write'] == true
        ? act(
            'submit',
            (_) => repository.submit(_id, number, revision: version['revision']),
            body: t('submitBody'),
            done: 'submitted',
          )
        : null;

    return (
      yes ?? submit,
      [
        if (may['answer'] == true && digest is String)
          act(
            'refuse',
            (answers) => repository.refuse(_id, number, digest: digest, note: because(answers)),
            danger: true,
            asks: why,
            done: 'refused',
          ),
        if (may['withdraw'] == true)
          act(
            'withdraw',
            (_) => repository.withdraw(_id, number),
            body: t('withdrawBody'),
            done: 'withdrawn',
          ),
        if (desk.mayPrepare && !isOver && !hasDraft && may['write'] != true)
          act('draft', (_) => repository.draft(_id, number), body: t('draftBody'), done: 'drafted'),
        if (may['write'] == true)
          act(
            'leave',
            (_) => repository.leave(_id, number),
            danger: true,
            body: t('leaveBody'),
            done: 'left',
          ),
        if (desk.mayApprove && !isOver)
          act(
            'end',
            (answers) => repository.end(_id, because(answers)),
            danger: true,
            body: t('endBody'),
            asks: why,
            done: 'ended',
          ),
      ],
    );
  }
}
