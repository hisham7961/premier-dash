/// What the company hangs on: what the center found and asks about, what a person says of each thing, and what
/// could take over.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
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
import '../../legal/legal_links.dart' show legalLink;
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import '../views/figures.dart' show ViewFigure;
import 'hours_without.dart';
import 'keep_parts.dart';

/// What was found: its name, what kind of thing it is, and the things or the ties an answer is about.
typedef _Asked = (String, String?, List<Json>, List<Json>);

class HangsOnScreen extends StatelessWidget {
  const HangsOnScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.things_we_need',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final keep = KeepRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 7,
          panel: true,
          load: keep.things,
          builder: (context, told) =>
              _Things(told, keep: keep, open: (link) => _opens(context, link)),
        ),
      ];
    },
  );

  VoidCallback? _opens(BuildContext context, String? link) =>
      enterpriseLink(context, link, auth: auth, filters: filters) ??
      legalLink(context, link, auth: auth, filters: filters);
}

/// What is missed first, with what nothing holds for or what the center asks about gripping into it; then every thing by
/// how much it matters.
class _Things extends StatefulWidget {
  const _Things(this.told, {required this.keep, required this.open});

  final Json told;
  final KeepRepository keep;
  final VoidCallback? Function(String? link) open;

  @override
  State<_Things> createState() => _ThingsState();
}

class _ThingsState extends State<_Things> {
  static const _weights = ['critical', 'important', 'helpful', null];

  /// So many stand on the first drawing: those that are missed first.
  static const _few = 4;
  bool _isWhole = false;

  KeepRepository get keep => widget.keep;
  List<Json> get _all => rowsOf(mapOf(widget.told['data'])['things']);
  List<Json> get _ties => rowsOf(mapOf(widget.told['data'])['ties']);
  List<Json> get _standing => [
    for (final one in _all)
      if (one['state'] == 'stands') one,
  ];
  bool get _mayKeep => mapOf(widget.told['meta'])['may_keep'] == true;
  bool get _mayRisk => mapOf(widget.told['meta'])['may_open_a_risk'] == true;

  String _nameOf(Strings strings, Json? one) => isolated(saidBy(strings, one?['name']) ?? '');
  String _name(Strings strings, Object? id) =>
      _nameOf(strings, _all.where((one) => one['id'] == id).firstOrNull);

  List<Json> _tiesOf(Json one, String how) => [
    for (final tie in _ties)
      if (tie['thing'] == one['id'] && tie['how'] == how && tie['state'] == 'stands') tie,
  ];

  bool _isCovered(Json one) => one['plan'] != null || _tiesOf(one, 'instead').isNotEmpty;

  static double _minutes(Json one) =>
      one['bears_minutes'] == null ? double.infinity : idOf(one['bears_minutes']).toDouble();

  static double? _share(Json one) => double.tryParse('${mapOf(one['share'])['value']}');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final standing = _standing..sort((a, b) => _minutes(a).compareTo(_minutes(b)));
    final ids = {for (final one in standing) one['id']};
    final asked = <_Asked>[
      for (final one in _all)
        if (one['state'] == 'proposed')
          (_nameOf(strings, one), saidBy(strings, one['kind_title']), [one], const []),
      for (final one in _ties)
        if (one['state'] == 'proposed' && ids.contains(one['thing']) && ids.contains(one['on']))
          (
            t('tieLine', {'thing': _name(strings, one['thing']), 'on': _name(strings, one['on'])}),
            null,
            const [],
            [one],
          ),
    ];
    // By how much it matters, and then by how soon it is missed.
    final bare = [
      for (final weight in _weights)
        for (final one in standing)
          if (one['weight'] == weight && !_isCovered(one)) one,
    ];
    final acts = _mayKeep
        ? [pressAct(t('look'), send: keep.look, done: t('looked')), _add(strings)]
        : const <PageAct>[];

    if (standing.isEmpty && asked.isEmpty) {
      return LeadWords(
        t('nothing'),
        name: t('standing'),
        below: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(t('nothingMeans')),
            if (_mayKeep) ActBar(first: acts.last, others: [acts.first], isStep: true),
          ],
        ),
      );
    }
    Widget lead(BuildContext context, Cuts? grip) => _lead(context, standing, grip);
    Widget? below(BuildContext context, Cuts? grip) => asked.isNotEmpty
        ? _question(context, asked, grip)
        : bare.isNotEmpty
        ? _bare(context, bare, grip)
        : null;

    // What is critical stands under what is missed first, and the rest beside both.
    Widget placed(String? weight, Widget panel) => weight == 'critical' ? panel : Aside(panel);

    return Sides([
      if ((asked.isNotEmpty || bare.isNotEmpty) && Gripping.isFor(context))
        Gripping(above: (grip) => lead(context, grip), below: (grip) => below(context, grip)!)
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(context, null), ?below(context, null)],
        ),
      if (asked.length > 1)
        RowPanel(
          title: t('found'),
          about: t('foundSays'),
          foot: _mayKeep
              ? ActBar(
                  others: [
                    pressAct(
                      t('confirmAll'),
                      send: () => keep.decide(
                        isYes: true,
                        things: [for (final (_, _, things, _) in asked) ...things],
                        ties: [
                          for (final one in _ties)
                            if (one['state'] == 'proposed') one,
                        ],
                      ),
                      done: t('confirmed'),
                    ),
                  ],
                )
              : null,
          children: [
            for (final (name, kind, things, ties) in asked.skip(1))
              if (_mayKeep)
                FoldRow(
                  name: name,
                  about: kind,
                  isOpen: true,
                  within: (context) => _yesOrNo(strings, things: things, ties: ties),
                )
              else
                EntryRow(name: name, about: kind),
          ],
        ),
      for (final weight in _weights)
        if ([
              for (final one in standing)
                if (one['weight'] == weight) one,
            ]
            case final its when its.isNotEmpty)
          placed(
            weight,
            RowPanel(
              title: weight == null
                  ? t('weightUnsaid')
                  : saidBy(strings, its.first['weight_title']) ?? t('weights.$weight'),
              children: [for (final one in its) _thing(context, one)],
            ),
          ),
      if (acts.isNotEmpty)
        Aside(
          Tile(
            title: t('addTitle'),
            child: ActBar(first: acts.last, others: [acts.first], firm: false),
          ),
        ),
    ]);
  }

  /// The time without the one that is missed first, over the line of those that follow.
  Widget _lead(BuildContext context, List<Json> standing, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final timed = [
      for (final one in standing)
        if (_minutes(one).isFinite && _minutes(one) > 0) one,
    ];
    final untimed = [
      for (final one in standing)
        if (!timed.contains(one)) _nameOf(strings, one),
    ];

    return Tile(
      title: t('howLong'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (timed.isEmpty)
              ProseText(
                t(standing.isEmpty ? 'nothing' : 'noTimes'),
                style: FigureSize.head.words(context),
              )
            else ...[
              SpanLead(timed.first['bears_minutes']),
              HoursWithout([
                for (final one in _isWhole ? timed : timed.take(_few))
                  (
                    name: saidBy(strings, one['name']) ?? '',
                    minutes: idOf(one['bears_minutes']),
                    share: _share(one),
                    isCovered: _isCovered(one),
                  ),
              ]),
            ],
            if (timed.isNotEmpty && untimed.isNotEmpty)
              ProseText(t('noTimeFor', {'names': listed(strings, untimed)})),
            AboveGrip(
              grip,
              child: timed.length > _few
                  ? Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: WordLink.folds(
                        strings('legal.inbox.showAll'),
                        isOpen: _isWhole,
                        onPressed: () => setState(() => _isWhole = !_isWhole),
                      ),
                    )
                  : null,
            ),
          ],
        ),
      ),
    );
  }

  /// What the center found first and nobody confirmed, answered where it stands.
  Widget _question(BuildContext context, List<_Asked> asked, Cuts? grip) {
    final strings = Strings.of(context);
    final (name, kind, things, ties) = asked.first;

    return Tile(
      rank: _mayKeep ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(keepSay(strings, 'found'))),
            ProseText(name, style: FigureSize.head.words(context)),
            if (kind != null) Text(kind),
            if (asked.length == 1) ProseText(keepSay(strings, 'foundSays')),
            if (_mayKeep) _yesOrNo(strings, things: things, ties: ties, isFirm: true),
          ],
        ),
      ),
    );
  }

  /// What matters most of all that neither a plan nor anything else holds for.
  Widget _bare(BuildContext context, List<Json> bare, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final first = bare.first;

    return Tile(
      rank: _mayKeep ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(t('bareTitle'))),
            ProseText(_nameOf(strings, first), style: FigureSize.head.words(context)),
            Text(
              listed(strings, [
                ?saidBy(strings, first['kind_title']),
                ?saidBy(strings, first['weight_title']),
                if (bare.length > 1) t('andMoreBare', {'n': bare.length - 1}),
              ]),
            ),
            if (_mayKeep && first['plan'] == null)
              ActBar(
                first: PlanForm(strings, keep).begin(_choices(strings), thing: idOf(first['id'])),
              ),
          ],
        ),
      ),
    );
  }

  Widget _thing(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final hangs = rowsOf(one['hangs']);
    final share = mapOrNull(one['share']);
    final risk = widget.open(one['risk'] as String?);
    final plan = widget.open(
      one['plan'] == null ? null : '/enterprise/excellence/plans/${one['plan']}',
    );
    final weak = [for (final its in rowsOf(one['weak'])) ?saidBy(strings, its['says'])];

    return FoldRow(
      name: saidBy(strings, one['name']) ?? '',
      about: saidBy(strings, one['kind_title']),
      state: _isCovered(one) ? null : NewsMark(t('bareKey'), news: News.watch),
      figureText: one['bears_minutes'] == null
          ? null
          : isolated(span(strings, one['bears_minutes'])),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          for (final words in [
            if (one['note'] != null) isolated('${one['note']}'),
            if (one['bears_minutes'] != null)
              t('bears', {'span': span(strings, one['bears_minutes'])})
            else
              t('nobodySaid'),
            if (_tiesOf(one, 'needs') case final needs when needs.isNotEmpty)
              t('needs', {'what': listed(strings, needs.map((tie) => _name(strings, tie['on'])))}),
            if (hangs.isNotEmpty)
              t('hangs', {'what': listed(strings, hangs.map((each) => _nameOf(strings, each)))}),
            for (final tie in _tiesOf(one, 'instead'))
              t('instead', {
                'what': _name(strings, tie['on']),
                'how': saidBy(strings, tie['readiness_title']),
              }),
            ...weak,
          ])
            ProseText(words),
          if (share != null)
            Pairs([
              (
                saidBy(strings, one['share_of_title']) ?? t('share'),
                ViewFigure(Metric.from(share)),
              ),
            ]),
          if (risk != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(t('openRisk'), onPressed: risk),
            )
          else if (one['has_risk'] == true)
            ProseText(t('hasRisk')),
          if (plan != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(t('openPlan'), onPressed: plan),
            ),
          if (_mayKeep)
            ActBar(
              firm: false,
              first: one['plan'] == null
                  ? PlanForm(strings, keep).begin(_choices(strings), thing: idOf(one['id']))
                  : null,
              others: [
                _change(strings, one),
                if (_standing.length > 1) _tie(strings, one),
                if (_mayRisk && one['has_risk'] != true) _risk(strings, one),
                if (one['plan'] == null)
                  pressAct(
                    t('drop'),
                    send: () => keep.decide(isYes: false, things: [one]),
                    done: t('dropped'),
                  ),
              ],
            ),
        ],
      ),
    );
  }

  Widget _yesOrNo(
    Strings strings, {
    List<Json> things = const [],
    List<Json> ties = const [],
    bool isFirm = false,
  }) => ActBar(
    firm: isFirm,
    isEven: isFirm,
    first: pressAct(
      keepSay(strings, 'confirm'),
      send: () => keep.decide(isYes: true, things: things, ties: ties),
      done: keepSay(strings, 'confirmed'),
    ),
    others: [
      pressAct(
        keepSay(strings, 'drop'),
        send: () => keep.decide(isYes: false, things: things, ties: ties),
        done: keepSay(strings, 'dropped'),
      ),
    ],
  );

  List<(String, String, String?)> _choices(Strings strings, {Object? but}) => [
    for (final one in _standing)
      if (one['id'] != but) ('${one['id']}', saidBy(strings, one['name']) ?? '', null),
  ];

  static List<(String, String, String?)> _of(Strings strings, String group, List<String> keys) => [
    for (final key in keys) (key, keepSay(strings, '$group.$key'), null),
  ];

  static List<FormAsk> _about(Strings strings, Json answers) {
    String t(String key) => keepSay(strings, key);

    return [
      FormAsk.choice(
        'weight',
        t('weight'),
        _of(strings, 'weights', const ['critical', 'important', 'helpful']),
      ),
      FormAsk.words('bears_minutes', t('bearsField'), hint: t('bearsHint'), number: true),
      FormAsk.words('share', t('share'), hint: t('shareHint'), number: true),
      if ('${answers['share'] ?? ''}'.trim().isNotEmpty)
        FormAsk.choice(
          'share_of',
          t('shareOf'),
          _of(strings, 'sharesOf', const ['sales', 'payments', 'parcels', 'purchases', 'work']),
          required: true,
        ),
      noteAsk('note', t('note'), required: false),
    ];
  }

  PageAct _add(Strings strings) {
    String t(String key) => keepSay(strings, key);

    return askAct(
      t('add'),
      title: t('addTitle'),
      body: t('addMeans'),
      mayWait: const {'share', 'note'},
      asks: () async =>
          (answers) => [
            FormAsk.choice(
              'kind',
              t('kind'),
              _of(strings, 'kinds', const [
                'process',
                'service',
                'supplier',
                'payer',
                'carrier',
                'store',
                'cloud',
                'app',
                'connection',
                'role',
              ]),
              required: true,
            ),
            FormAsk.words('name', t('name'), required: true),
            ..._about(strings, answers),
          ],
      send: (answers) => keep.add(saidIn(answers)),
      done: t('kept'),
    );
  }

  PageAct _change(Strings strings, Json one) {
    final share = mapOf(one['share']);
    final held = <String, dynamic>{
      for (final key in ['weight', 'share_of', 'note'])
        if (one[key] != null) key: one[key],
      if (one['bears_minutes'] != null) 'bears_minutes': '${one['bears_minutes']}',
      if (share['state'] == 'estimated') 'share': '${share['value']}',
    };

    return askAct(
      keepSay(strings, 'change'),
      title: keepSay(strings, 'changeTitle', {
        'what': isolated(saidBy(strings, one['name']) ?? ''),
      }),
      body: keepSay(strings, 'changeMeans'),
      action: keepSay(strings, 'keep'),
      held: held,
      asks: () async =>
          (answers) => _about(strings, answers),
      send: (answers) => keep.change(one, saidIn(answers, held: held)),
      done: keepSay(strings, 'kept'),
    );
  }

  PageAct _tie(Strings strings, Json one) {
    String t(String key) => keepSay(strings, key);

    return askAct(
      t('tie'),
      title: keepSay(strings, 'tieTitle', {'what': isolated(saidBy(strings, one['name']) ?? '')}),
      body: t('tieMeans'),
      action: t('tieDo'),
      held: const {'how': 'needs'},
      asks: () async =>
          (answers) => [
            FormAsk.choice(
              'how',
              t('how'),
              _of(strings, 'hows', const ['needs', 'instead']),
              required: true,
            ),
            FormAsk.choice('on', t('on'), _choices(strings, but: one['id']), required: true),
            if (answers['how'] == 'instead')
              FormAsk.choice(
                'readiness',
                t('readiness'),
                _of(strings, 'readinesses', const ['named', 'set_up', 'tried']),
                required: true,
              ),
            FormAsk.words('because', t('because')),
          ],
      send: (answers) => keep.tie(one, saidIn(answers)),
      done: t('kept'),
    );
  }

  PageAct _risk(Strings strings, Json one) {
    String t(String key) => keepSay(strings, key);

    return askAct(
      t('risk'),
      title: keepSay(strings, 'riskTitle', {'what': isolated(saidBy(strings, one['name']) ?? '')}),
      body: t('riskMeans'),
      action: t('riskDo'),
      asks: () async =>
          (_) => [
            FormAsk.choice(
              'severity',
              t('severity'),
              _of(strings, 'severities', const ['low', 'medium', 'high', 'critical']),
              required: true,
            ),
            FormAsk.choice(
              'likelihood',
              t('likelihood'),
              _of(strings, 'likelihoods', const [
                'rare',
                'unlikely',
                'possible',
                'likely',
                'almost_certain',
              ]),
              required: true,
            ),
          ],
      send: (answers) => keep.risk(one, saidIn(answers)),
      done: t('riskOpened'),
    );
  }
}
