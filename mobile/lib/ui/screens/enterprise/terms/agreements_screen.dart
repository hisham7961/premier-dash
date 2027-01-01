/// Every term of the contracts of a company the reader may open: drafts first, then what holds, then what held.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/terms_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show ChoiceField, FormAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show Choice;
import '../../strategy/parts/asked_acts.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'stair_of_ends.dart';
import 'term_words.dart';

class AgreementsScreen extends StatelessWidget {
  const AgreementsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.agreements',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final terms = TermsRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          panel: true,
          load: terms.all,
          builder: (context, told) => _Promises(
            told,
            terms,
            opens: (term) => enterpriseLink(
              context,
              '/enterprise/agreements/$term',
              auth: auth,
              filters: filters,
            ),
            approvals: approvalsLink(
              context,
              subject.companies.single['id'],
              auth: auth,
              filters: filters,
            ),
          ),
        ),
      ];
    },
  );
}

/// What holds as a stair of its last days, with what waits for somebody gripping into it; then each promise by its figure,
/// those with suppliers apart from those on selling.
class _Promises extends StatefulWidget {
  const _Promises(this.told, this.terms, {required this.opens, required this.approvals});

  final Json told;
  final TermsRepository terms;
  final Future<void> Function()? Function(Object? term) opens;
  final VoidCallback? approvals;

  @override
  State<_Promises> createState() => _PromisesState();
}

class _PromisesState extends State<_Promises> {
  /// The day of the stair that is read over it.
  int _step = 0;

  /// The most promises the stair shows; the rest end later and are counted under it.
  static const _most = 10;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final (all, meta) = (rowsOf(widget.told['data']), mapOf(widget.told['meta']));
    final papers = <Choice>[
      for (final one in rowsOf(meta['papers'])) ('${one['id']}', isolated('${one['title']}'), null),
    ];
    final keeps = meta['may_keep'] == true && papers.isNotEmpty;
    List<Json> of(List<String> states) => [
      for (final one in all)
        if (states.contains(mapOf(one['state'])['value'])) one,
    ];
    final holds = of(const ['verified']);
    // A second person first, then the draft that lacks least.
    final waits = [
      ...of(const ['asked']),
      ...of(const ['draft'])
        ..sort((a, b) => rowsOf(a['lacks']).length.compareTo(rowsOf(b['lacks']).length)),
    ];
    final read = keeps ? _read(strings, widget.terms, papers) : null;

    if (all.isEmpty) {
      return LeadWords(
        t('none'),
        name: t('holds'),
        below: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(t(papers.isEmpty ? 'noContract' : 'noneMeans')),
            if (read != null) ActBar(first: read, isStep: true),
          ],
        ),
      );
    }

    // What all that hold agree on is said once, under them.
    bool isShared(Object? Function(Json one) said) =>
        holds.length > 1 && holds.every((one) => said(one) == said(holds.first));
    final paper = isShared((one) => mapOf(one['paper'])['id'])
        ? mapOrNull(holds.first['paper'])
        : null;
    final from = isShared((one) => one['from']) ? holds.first['from'] : null;
    final shared = [
      if (paper != null) t('allIn', {'paper': isolated('${paper['title']}')}),
      if (from != null) t('allFrom', {'from': isolated(dayIn(strings, from) ?? '')}),
    ].join(' ');
    final sides = [
      for (final side in const ['supply', 'commerce'])
        if ([
              for (final (_, its) in byLastDay(holds))
                for (final one in its)
                  if (one['of'] == side) one,
            ]
            case final its when its.isNotEmpty)
          (side, its),
    ];

    return Sides.led([
      if (holds.isNotEmpty)
        if (waits.isNotEmpty && Gripping.isFor(context))
          Gripping(
            above: (grip) => _stair(context, holds, grip),
            below: (grip) => _waiting(context, waits.first, grip),
          )
        else
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              _stair(context, holds, null),
              if (waits.isNotEmpty) _waiting(context, waits.first, null),
            ],
          )
      else if (waits.isNotEmpty)
        _waiting(context, waits.first, null),
      if (waits.length > 1)
        RowPanel(
          title: t('groups.drafts'),
          about: t('draftsMean'),
          children: [for (final one in waits.skip(1)) _row(context, one)],
        ),
      for (final (at, (side, its)) in sides.indexed)
        RowPanel(
          title: t('sides.$side'),
          foot: shared.isEmpty || at < sides.length - 1
              ? null
              : Text(shared, style: context.type.bodySmall),
          children: [
            for (final one in its)
              _row(context, one, saysPaper: paper == null, saysFrom: from == null),
          ],
        ),
      if (keeps)
        RowPanel(
          title: t('contract'),
          about: t('readMeans'),
          foot: ActBar(others: [read!]),
          children: [_Contract(widget.terms, papers, meta)],
        ),
      for (final (group, states) in const [
        ('over', ['replaced', 'ended']),
        ('aside', ['dropped']),
      ])
        if (of(states) case final its when its.isNotEmpty)
          Tile(
            child: FoldRow(
              name: t('groups.$group'),
              figureText: '${its.length}',
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final one in its) _row(context, one)],
              ),
            ),
          ),
    ]);
  }

  /// The day the first of them ends, or the one that was pressed, with what ends then.
  Widget _stair(BuildContext context, List<Json> holds, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final steps = <(String?, List<Json>)>[];
    var shown = 0;
    for (final one in byLastDay(holds)) {
      if (shown >= _most) break;
      steps.add(one);
      shown += one.$2.length;
    }
    final step = _step.clamp(0, steps.length - 1);
    final (day, ending) = steps[step];

    return Tile(
      title: t('holds'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerStart,
              child: Text(
                day == null ? t('noLastDay') : isolated(dayIn(strings, day) ?? ''),
                // Drawn close, the last word of an Arabic line would fall into a second one.
                style: FigureSize.lead.words(context).copyWith(letterSpacing: 0),
              ),
            ),
            Text(
              '${day == null ? t('noneEnds') : strings.plural('enterprise.terms.firstEnds', ending.length)}\n'
              '${ending.map((one) => nameOfTerm(strings, one)).join(strings.isArabic ? '، ' : ', ')}',
              style: context.type.bodyMedium,
            ),
            StairOfEnds(steps, chosen: step, onChoose: (at) => setState(() => _step = at)),
            AboveGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.one,
                children: [
                  for (final side in const ['supply', 'commerce'])
                    if (holds.any((one) => one['of'] == side))
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        spacing: Space.two,
                        children: [
                          HueMark(hueOfSide(side)),
                          Flexible(child: Text(t('sides.$side'), style: context.type.bodySmall)),
                        ],
                      ),
                  if (holds.length > shown)
                    Text(
                      strings.plural('enterprise.terms.laterOnes', holds.length - shown),
                      style: context.type.bodySmall,
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// What a second person has to look at, or the draft nobody was asked about yet.
  Widget _waiting(BuildContext context, Json one, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final isAsked = mapOf(one['state'])['value'] == 'asked';
    final mayStep = isAsked
        ? widget.approvals != null
        : mapOf(widget.told['meta'])['may_keep'] == true;
    final opens = widget.opens(one['id']);
    final gist = gistOf(context, one);
    final lacks = namesOf(strings, one['lacks']);

    return Tile(
      rank: mayStep ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Text(wordOf(strings, one['state']), style: context.type.titleSmall),
            ),
            Text(nameOfTerm(strings, one), style: context.type.titleLarge),
            if (gist.figure != null)
              Text(
                gist.figure!,
                style: gist.isWords
                    ? FigureSize.head.words(context)
                    : FigureSize.head.style(context),
              ),
            Text(
              [
                if (gist.says case final says when says.isNotEmpty) says,
                ?_days(strings, one),
                if (mapOrNull(one['paper']) case final paper?) isolated('${paper['title']}'),
              ].join('\n'),
            ),
            Text(
              [
                if (lacks.isNotEmpty) t('lacks', {'names': lacks}),
                t(isAsked || lacks.isNotEmpty ? 'askedMeans' : 'draftCounts'),
              ].join('\n'),
              style: context.type.bodySmall,
            ),
            if (isAsked && widget.approvals != null)
              Act(
                strings('legal.shared.openApprovals'),
                kind: ActKind.main,
                onPressed: widget.approvals,
              )
            else if (!isAsked && opens != null)
              Act(t('openDraft'), kind: mayStep ? ActKind.main : ActKind.usual, onPressed: opens),
            if (isAsked && opens != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(t('openDraft'), onPressed: opens),
              ),
          ],
        ),
      ),
    );
  }

  String? _days(Strings strings, Json one) => one['from'] == null
      ? null
      : one['last_day'] == null
      ? termSay(strings, 'since', {'from': dayIn(strings, one['from'])})
      : termSay(strings, 'days', {
          'from': dayIn(strings, one['from']),
          'to': dayIn(strings, one['last_day']),
        });

  /// A promise by its figure. What all of them share is left out, and stands under them once.
  Widget _row(BuildContext context, Json one, {bool saysPaper = true, bool saysFrom = true}) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
    final state = mapOf(one['state'])['value'];
    final gist = gistOf(context, one);
    final paper = saysPaper ? mapOrNull(one['paper']) : null;
    final opens = widget.opens(one['id']);

    return EntryRow(
      name: nameOfTerm(strings, one),
      figureText: gist.figure,
      state: const {'verified', 'draft', 'dropped'}.contains(state)
          ? null
          : NewsMark(
              wordOf(strings, one['state']),
              news: state == 'asked' ? News.watch : News.calm,
            ),
      about: [
        if (gist.says.isNotEmpty) gist.says,
        if (paper != null || one['section'] != null)
          [
            if (paper != null) isolated('${paper['title']}'),
            if (one['section'] != null) isolated('${one['section']}'),
          ].join(strings.isArabic ? '، ' : ', '),
        if (saysFrom || one['last_day'] == null)
          ?_days(strings, one)
        else
          '${t('to')}: ${isolated(dayIn(strings, one['last_day']) ?? '')}',
        if (rowsOf(one['lacks']).isNotEmpty) t('lacks', {'names': namesOf(strings, one['lacks'])}),
      ].join('\n'),
      goesOn: opens != null,
      onTap: opens,
    );
  }

  PageAct _read(Strings strings, TermsRepository terms, List<Choice> papers) {
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);

    return PageAct.asking(t('read'), (page) async {
      final told = await askedIn<Json>(
        page,
        'read',
        title: t('readTitle'),
        body: t('readMeans'),
        action: t('read'),
        held: {'paper': papers.length == 1 ? papers.single.$1 : null},
        asks: (_) => [FormAsk.choice('paper', t('contract'), papers, required: true)],
        send: (answers) => terms.read('${answers['paper']}'),
      );
      if (told == null || !page.mounted) return;
      final (made, known, left) = (
        idOf(told['made']),
        idOf(told['known']),
        idOf(told['thrown_away']),
      );
      await settledOn(
        page,
        [
          t(made > 0 ? 'found' : 'foundNothing', {'n': '$made'}),
          if (known > 0) t('foundKnown', {'n': '$known'}),
          if (left > 0) t('thrownAway', {'n': '$left'}),
        ].join(' '),
      );
    });
  }
}

/// One contract sentence by sentence, for a clause the rules did not find. It is read when it is asked for.
class _Contract extends StatefulWidget {
  const _Contract(this.terms, this.papers, this.meta);

  final TermsRepository terms;
  final List<Choice> papers;
  final Json meta;

  @override
  State<_Contract> createState() => _ContractState();
}

class _ContractState extends State<_Contract> {
  String? _paper;
  String _looked = '';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);

    return FoldRow(
      name: t('sentences'),
      about: t('sentencesMean'),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ChoiceField(
            label: t('contract'),
            value: _paper,
            choices: widget.papers,
            onChanged: (one) => setState(() {
              _paper = one;
              _looked = '';
            }),
          ),
          if (_paper case final paper?)
            AsyncSection<Json>(
              key: ValueKey(paper),
              rows: 4,
              called: t('sentences'),
              load: () => widget.terms.paper(paper),
              builder: (context, told) {
                final all = rowsOf(told['sentences']);
                final found = [
                  for (final one in all)
                    if ('${one['words']}'.toLowerCase().contains(_looked.trim().toLowerCase())) one,
                ];

                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (mapOrNull(told['why_not']) case final why?) ProseText('${why['said']}'),
                    if (all.length > 6)
                      FindField(
                        says: t('lookThrough'),
                        onChanged: (words) => setState(() => _looked = words),
                      ),
                    if (all.isNotEmpty && found.isEmpty)
                      Blank(title: t('noSentence'), room: Room.row),
                    // What a press on any of them does is said once, over all of them.
                    if (found.isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: Space.two),
                        child: Text(t('makeOne'), style: context.type.titleSmall),
                      ),
                    for (final one in found)
                      EntryRow(
                        name: isolated('${one['words']}'),
                        about: _placeOf(strings, one),
                        goesOn: true,
                        onTap: () => _write(strings, paper, one).form!(context),
                      ),
                  ],
                );
              },
            ),
        ],
      ),
    );
  }

  String? _placeOf(Strings strings, Json one) {
    final place = [
      if (one['section'] != null) isolated('${one['section']}'),
      if (one['page'] != null) termSay(strings, 'page', {'n': '${one['page']}'}),
      if (one['line'] != null) termSay(strings, 'line', {'n': '${one['line']}'}),
    ].join(strings.isArabic ? '، ' : ', ');

    return place.isEmpty ? null : place;
  }

  PageAct _write(Strings strings, String paper, Json one) {
    String t(String key) => termSay(strings, key);

    return askAct(
      t('makeOne'),
      title: t('writeTitle'),
      body: isolated('${one['words']}'),
      action: t('write'),
      about: one['at'],
      asks: () async =>
          (_) => [
            FormAsk.choice('kind', t('kind'), [
              for (final kind in rowsOf(widget.meta['kinds']))
                ('${kind['value']}', wordOf(strings, kind), null),
            ], required: true),
          ],
      send: (answers) => widget.terms.write(paper, {'at': one['at'], 'kind': answers['kind']}),
      done: t('kept'),
    );
  }
}
