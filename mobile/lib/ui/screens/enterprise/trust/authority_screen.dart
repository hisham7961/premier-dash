/// Whose figures count for each kind of data: all of them as strings of beads, the one that wants a look beneath with the step to another
/// source, what a change would do to a month, and what is expected of the data.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/trust_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/choosing.dart' show Choice, severalAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'believed.dart';
import 'trust_words.dart';

class AuthorityScreen extends StatelessWidget {
  const AuthorityScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.authority',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final trust = TrustRepository(subject.desk);
      final company = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}authorities'),
          rows: 6,
          panel: true,
          called: trustSay(strings, 'facts'),
          load: trust.authorities,
          builder: (context, told) => _Facts(
            [for (final one in rowsOf(told['data'])) Believed(one)],
            trust: trust,
            approvals: approvalsLink(context, company, auth: auth, filters: filters),
            connects: enterpriseLink(
              context,
              '/enterprise/integrations/catalogue?entity=$company',
              auth: auth,
              filters: filters,
            ),
          ),
        ),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}targets'),
          rows: 2,
          called: trustSay(strings, 'targets'),
          load: trust.targets,
          builder: (context, told) => _Targets(told, trust: trust),
        ),
      ];
    },
  );
}

/// The usual state has no word: what is approved, waits or was refused says so.
NewsMark _stateOf(Strings strings, Json one) => NewsMark(
  wordsOf(strings, one['state_title']),
  news: switch (one['state']) {
    'stands' => News.good,
    'proposed' => News.watch,
    _ => News.calm,
  },
  isQuiet: one['state'] == 'stands',
);

class _Facts extends StatefulWidget {
  const _Facts(this.all, {required this.trust, required this.approvals, required this.connects});

  final List<Believed> all;
  final TrustRepository trust;

  /// Where a change that waits is decided, and where a source is connected. Null where neither is this reader's.
  final Future<void> Function()? approvals;
  final Future<void> Function()? connects;

  @override
  State<_Facts> createState() => _FactsState();
}

class _FactsState extends State<_Facts> {
  String? _picked;

  /// What is about to be asked for, and what it would change.
  (Json asked, Json compared)? _looked;

  PageAct _change(Strings strings, Believed one) {
    String t(String key) => trustSay(strings, key);
    Choice choice(Json from) => ('${from['value']}', wordsOf(strings, from['title']), null);

    return askAct(
      t('change'),
      title: t('changeTitle'),
      record: one.name(strings),
      body: t('changeMeans'),
      action: t('showChange'),
      held: {
        'origins': [for (final from in one.counted) choice(from)],
      },
      mayWait: const {'to', 'month'},
      asks: () async =>
          (_) => [
            severalAsk('origins', t('sources'), [for (final from in one.choices) choice(from)]),
            FormAsk.day('from', t('from'), required: true),
            FormAsk.day('to', t('to'), hint: t('toHint')),
            FormAsk.words('month', t('month'), hint: t('monthHint')),
          ],
      send: (answers) async {
        final asked = {
          for (final MapEntry(:key, :value) in answers.entries)
            if (value != null && value != '') key: value,
          'origins': [
            for (final (value, _, _) in [...?(answers['origins'] as List<Choice>?)]) value,
          ],
          'fact': one.key,
        };
        final compared = await widget.trust.preview(asked);
        if (mounted) setState(() => _looked = (asked, compared));
      },
      done: t('wouldChange'),
    );
  }

  /// What a change would do, in the piece it was asked from, with the step that sends it to somebody else.
  List<Widget> _would(BuildContext context, Believed one, (Json, Json) looked) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);
    final (asked, compared) = looked;
    final chosen = [
      for (final (source, _) in one.sources)
        if ((asked['origins'] as List).contains('${source['value']}')) source,
    ];

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(t('wouldChange'), style: context.type.titleSmall),
          ProseText(
            together(strings, [
              chosen.isEmpty ? t('theUsual') : whoCounts(strings, chosen),
              ?holdsOn(context, asked),
            ]),
            style: context.type.bodyMedium,
          ),
          ProseText(
            t('inMonth', {'month': isolated('${compared['month']}')}),
            style: context.type.bodyMedium,
          ),
        ],
      ),
      BeforeAfter(compared),
      ActBar(
        first: askAct(
          t('askApproval'),
          title: t('askTitle'),
          record: one.name(strings),
          follows: t('askMeans'),
          asks: () async =>
              (_) => [noteAsk('because', t('because'))],
          send: (answers) => widget.trust.propose({...asked, 'because': answers['because']}),
          done: t('asked'),
          after: () => setState(() => _looked = null),
        ),
        others: [PageAct.taking(t('drop'), (_) async => setState(() => _looked = null))],
      ),
    ];
  }

  (Json, Json)? _lookedAt(Believed one) => _looked?.$1['fact'] == one.key ? _looked : null;

  /// The chosen one: who counts for it, how that choice stands, and the step to another.
  Widget _inHand(BuildContext context, Believed one, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => trustSay(strings, key);
    final decides = one.waits ? widget.approvals : null;

    return Tile(
      rank: one.mayChange ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(t('whoseCount'))),
            ProseText(one.name(strings), style: FigureSize.head.words(context)),
            if (_lookedAt(one) case final looked?)
              ..._would(context, one, looked)
            else ...[
              SourcesOf(one),
              if (one.isTold) _standing(context, one),
              if (one.waits) ProseText(t('waitsElsewhere'), style: context.type.titleSmall),
              if (decides != null)
                Act(
                  strings('legal.shared.openApprovals'),
                  kind: ActKind.main,
                  isWide: true,
                  onPressed: decides,
                ),
              if (one.mayChange)
                decides == null
                    ? ActBar(first: _change(strings, one))
                    : ActBar(others: [_change(strings, one)]),
            ],
          ],
        ),
      ),
    );
  }

  Widget _standing(BuildContext context, Believed one) => ProseText(
    together(Strings.of(context), [
      wordsOf(Strings.of(context), one.now['standing']),
      if (one.isApproved) ?holdsOn(context, one.now),
    ]),
    style: context.type.bodyMedium,
  );

  /// What was decided before and what waits, the latest first as the server tells it.
  List<Widget> _earlier(BuildContext context, Believed one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);

    return [
      for (final past in one.history)
        EntryRow(
          name: past['is_usual'] == true
              ? t('theUsual')
              : whoCounts(strings, rowsOf(past['origins'])),
          state: _stateOf(strings, past),
          about: [
            ?holdsOn(context, past),
            if (past['proposed_by'] != null || past['decided_by'] != null)
              together(
                strings,
                amidLines([
                  if (past['proposed_by'] != null)
                    t('proposedBy', {'name': isolated('${past['proposed_by']}')}),
                  if (past['decided_by'] != null)
                    t('decidedBy', {'name': isolated('${past['decided_by']}')}),
                ]),
              ),
            if (past['because'] != null) isolated('${past['because']}'),
          ].join('\n'),
          beneath: past['state'] == 'proposed' && rowsOf(mapOf(past['compared'])['rows']).isNotEmpty
              ? BeforeAfter(mapOf(past['compared']))
              : null,
        ),
    ];
  }

  Widget _row(BuildContext context, Believed one) {
    final strings = Strings.of(context);
    final waiting = one.history.where((past) => past['state'] == 'proposed').firstOrNull;

    return FoldRow(
      key: ValueKey('fact:${one.key}'),
      name: one.name(strings),
      about: one.isTold ? whoCounts(strings, one.counted) : trustSay(strings, 'notTold'),
      isAboutKept: false,
      state: waiting != null
          ? _stateOf(strings, waiting)
          : one.isApproved
          ? NewsMark(wordsOf(strings, one.now['standing']), news: News.good, isQuiet: true)
          : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (_lookedAt(one) case final looked?)
            ..._would(context, one, looked)
          else ...[
            SourcesOf(one),
            if (one.isApproved && !one.history.any((past) => past['state'] == 'stands'))
              _standing(context, one),
            ..._earlier(context, one),
            if (one.mayChange) ActBar(firm: false, others: [_change(strings, one)]),
          ],
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);
    final all = widget.all;
    if (all.every((one) => one.sources.isEmpty && one.history.isEmpty)) {
      return Blank(
        title: t('noneTold'),
        body: t('noneToldMeans'),
        act: widget.connects == null
            ? null
            : Act(t('connectOne'), kind: ActKind.main, onPressed: widget.connects),
      );
    }

    final chosen = all.where((one) => one.key == _picked).firstOrNull ?? Believed.firstOf(all)!;
    final others = [
      for (final one in all)
        if (one.key != chosen.key && (one.isTold || one.history.isNotEmpty)) one,
    ];
    final untold = [
      for (final one in all)
        if (one.key != chosen.key && !one.isTold && one.history.isEmpty) one,
    ];
    Widget lead(Cuts? grip) => BelievedLead(
      all,
      chosen: chosen,
      grip: grip,
      onChoose: (one) => setState(() => _picked = one.key),
    );

    return Sides.led([
      if (Gripping.isFor(context))
        Gripping(above: lead, below: (grip) => _inHand(context, chosen, grip))
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), _inHand(context, chosen, null)],
        ),
      if (chosen.history.isNotEmpty)
        RowPanel(
          title: t('earlierOf', {'fact': chosen.name(strings)}),
          children: _earlier(context, chosen),
        ),
      if (others.isNotEmpty || untold.isNotEmpty)
        RowPanel(
          title: t('factsFact'),
          children: [
            for (final one in others) _row(context, one),
            if (untold.length == 1)
              EntryRow(name: untold.single.name(strings), about: t('notTold'))
            else if (untold.isNotEmpty)
              FoldRow(
                name: t('notTold'),
                figureText: '${untold.length}',
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    for (final one in untold)
                      ProseText(one.name(strings), style: context.type.bodyMedium),
                  ],
                ),
              ),
          ],
        ),
    ]);
  }
}

class _Targets extends StatelessWidget {
  const _Targets(this.told, {required this.trust});

  final Json told;
  final TrustRepository trust;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);
    final meta = mapOf(told['meta']);
    final datasets = rowsOf(meta['datasets']);
    final expected = rowsOf(told['data']);

    return RowPanel(
      title: t('targets'),
      // What an expectation is made of is wanted most where there is none yet.
      about: t('targetsSay'),
      foot: meta['may_propose'] == true && datasets.isNotEmpty
          ? ActBar(others: [_expect(strings, datasets)])
          : null,
      children: [
        if (expected.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: ProseText(t('noTargets'), style: context.type.titleSmall),
          ),
        for (final one in expected)
          EntryRow(
            name: wordsOf(strings, one['title']),
            state: _stateOf(strings, one),
            about: [
              if (one['whole_from'] != null)
                t('wholeLine', {
                  'day': isolated(formatsOf(context).dayInList('${one['whole_from']}')),
                  'percent': _short(one['whole_percent'] ?? '100'),
                }),
              if (one['fresh_minutes'] != null)
                strings.plural('enterprise.trust.freshLine', idOf(one['fresh_minutes'])),
              if (one['tolerance_percent'] != null)
                t('toleranceLine', {'percent': _short(one['tolerance_percent'])}),
              if (one['because'] != null) isolated('${one['because']}'),
            ].join('\n'),
          ),
      ],
    );
  }

  PageAct _expect(Strings strings, List<Json> datasets) {
    String t(String key) => trustSay(strings, key);

    return askAct(
      t('expect'),
      follows: t('askMeans'),
      action: t('askApproval'),
      mayWait: const {'whole_percent', 'fresh_minutes', 'tolerance_percent'},
      asks: () async =>
          (_) => [
            FormAsk.choice('dataset', t('dataset'), [
              for (final one in datasets) ('${one['value']}', wordsOf(strings, one['title']), null),
            ], required: true),
            FormAsk.day('whole_from', t('wholeFrom')),
            FormAsk.words('whole_percent', t('wholePercent'), number: true),
            FormAsk.words('fresh_minutes', t('freshMinutes'), number: true),
            FormAsk.words('tolerance_percent', t('tolerance'), number: true),
            noteAsk('because', t('because')),
          ],
      send: (answers) => trust.expect({
        for (final MapEntry(:key, :value) in answers.entries)
          if (value != null && value != '') key: value,
      }),
      done: t('asked'),
    );
  }
}

/// `95.00` as it is written: `95`.
String _short(Object? percent) =>
    '$percent'.contains('.') ? '$percent'.replaceFirst(RegExp(r'\.?0+$'), '') : '$percent';
