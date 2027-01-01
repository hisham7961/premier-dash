/// What was found outside, one of them whole, and what is left out of research. How well something fits is
/// worked out; whether it is one of ours to follow is a person's answer.
library;

import 'dart:math';

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/look_repository.dart';
import '../../../../data/strategy/strategy_desk.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../kit/kit.dart' as kit show Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../know/brands_drawn.dart' show leading;
import '../parts/charts.dart';
import '../parts/lights.dart' show LargeSentence;
import '../parts/listing.dart';
import '../parts/words.dart' show PartsBelow;
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/statement.dart';
import '../parts/the_rest.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'finds_drawn.dart';
import 'look_words.dart';
import 'watched_drawn.dart' show WatchedRow;

class FindsScreen extends StatefulWidget {
  const FindsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<FindsScreen> createState() => _FindsScreenState();
}

class _FindsScreenState extends State<FindsScreen> with NamedByItsList {
  late String _strength = widget.at['strength'] ?? '';

  /// Only what one research found, which is of the company this page was opened on and of no other.
  late String? _run = widget.at['run_id'];
  StrategyDesk? _runIsOf;

  String? _runAt(StrategyDesk desk) => '${_runIsOf ??= desk}' == '$desk' ? _run : null;

  /// What the list is narrowed to, which another strength leaves as it is.
  late Map<String, String> _held = {
    for (final MapEntry(key: name, :value) in widget.at.entries)
      name == 'search' ? 'q' : name: value,
  };

  /// All that came so far of whoever is in view, by their number: what the lead draws, whatever the list under it is
  /// narrowed to. Null until the first answer, and empty where that failed.
  final _found = <String, Map<int, Json>>{};

  String _of(StrategyDesk desk) => '$desk ${_runAt(desk)}';

  Future<Json> _ask(StrategyDesk desk, Map<String, String> filters, int page) async {
    _held = filters;
    final whose = _of(desk);
    var answer = const <String, dynamic>{};
    try {
      return answer = await _read(desk, filters, page);
    } finally {
      if (mounted) {
        setState(() {
          final all = _found.putIfAbsent(whose, () => {});
          for (final one in rowsOf(answer['data'])) {
            all[idOf(one['id'])] = one;
          }
        });
      }
    }
  }

  Future<Json> _read(StrategyDesk desk, Map<String, String> filters, int page) => naming(
    desk,
    LookRepository(desk).finds({
      for (final MapEntry(key: name, :value) in filters.entries)
        name == 'q' ? 'search' : name: value,
      if (_strength.isNotEmpty) 'strength': _strength,
      'run_id': ?_runAt(desk),
    }, page),
  );

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.finds',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final words = LookWords(context);
      final repository = LookRepository(subject.desk);
      final named = namesOf(subject.desk);
      final run = _runAt(subject.desk);
      final strengths = rowsOf(named['strengths']);
      final all = strengths.fold<num>(0, (sum, one) => sum + (shareOf(one['count']) ?? 0));
      String tab(String name, Object? count) =>
          words('run.each', {'what': name, 'n': words.count(count)});
      VoidCallback? to(String address) =>
          centerTap(context, address, auth: widget.auth, filters: widget.filters);

      final may = widget.auth.user?.can(mayJudge) ?? false;
      final whose = _of(subject.desk);
      final came = _found[whose];
      final found = came == null
          ? const <Json>[]
          : (came.values.toList()..sort((one, other) => idOf(other['id']) - idOf(one['id'])));
      final waiting = [
        for (final one in found)
          if (saidTo(one) == Verdict.waits) one,
      ]..sort((one, other) => (fitOf(other) ?? -1).compareTo(fitOf(one) ?? -1));
      VoidCallback? open(Json one) => to('/strategy/finds/${one['id']}');
      final tabs = strengths.isEmpty || (all == 0 && _strength.isEmpty)
          ? null
          : Wrap(
              spacing: Space.two,
              children: [
                for (final (value, says) in [
                  ('', tab(words('finds.all'), all)),
                  for (final one in strengths)
                    ('${one['code']}', tab(words.said(one) ?? '', one['count'])),
                ])
                  kit.Choice(
                    says,
                    isOn: value == _strength,
                    onChange: (_) => value == _strength ? null : setState(() => _strength = value),
                  ),
              ],
            );
      Widget lead(Cuts? grip) =>
          FoundByFit(found, total: max(all.toInt(), found.length), strength: _strength, grip: grip);

      return [
        Sides.led([
          if (came == null)
            const LeadShape()
          else if (found.isNotEmpty)
            leading(
              context,
              lead,
              waiting.isEmpty
                  ? null
                  : (grip) => BestThatWaits(
                      waiting.first,
                      others: waiting.length - 1,
                      may: may,
                      onOpen: open(waiting.first),
                      grip: grip,
                    ),
            ),
          ?tabs,
          if (run != null)
            PartsBelow(spacing: 0, [
              ProseText(words('finds.ofOneRun')),
              WordLink(words('finds.ofAll'), onPressed: () => setState(() => _run = null)),
            ]),
          CenterList(
            // Another strength is another question, asked with the rest as it was chosen.
            key: ValueKey('$_strength $run'),
            title: words('finds.title'),
            search: words('finds.search'),
            start: _held,
            isNarrowed: _strength.isNotEmpty || run != null,
            ask: (filters, page) => _ask(subject.desk, filters, page),
            filters: [
              for (final (name, label, all) in [
                ('decision', words('finds.decision'), 'decisions'),
                ('kind', words('kind'), 'kinds'),
                ('closeness', words('finds.closeness'), 'closeness'),
              ])
                FormAsk.choice(name, label, choicesOrHeld(words.strings, named[all], _held[name])),
              FormAsk.choice('sort', words('finds.order'), [
                ('relevance', words('finds.best'), null),
              ], hint: words('finds.newest')),
            ],
            row: (one) => FoundPlaces([one], strengths: strengths, to: open),
            together: (rows, _) => FoundPlaces(rows, strengths: strengths, to: open),
            counted: (_, total) => words.counted('finds.count', total),
            firstStep: (_) => switch (to('/strategy/research')) {
              final open? => Act(words('finds.toResearch'), kind: ActKind.main, onPressed: open),
              null => null,
            },
            none: (filters, {required isNarrowed}) => nothingHere(
              words.strings,
              isNarrowed:
                  _strength.isNotEmpty || run != null || filters.keys.any((name) => name != 'sort'),
              otherwise: words('finds.none'),
            ),
          ),
          Tile(
            padding: Tile.room,
            child: PartsBelow(spacing: Space.two, [
              for (final (address, name) in const [
                ('/strategy/research', 'finds.toResearch'),
                ('/strategy/exclusions', 'pages.exclusions'),
              ])
                // Before the first find the register leads there itself.
                if (tabs != null || address != '/strategy/research')
                  if (to(address) case final open?)
                    EntryRow(name: words(name), goesOn: true, onTap: open),
              if (may)
                ActBar(
                  firm: false,
                  first: doesAtOnce(
                    words('finds.matchAgain'),
                    words('finds.matching'),
                    repository.matchAgain,
                  ),
                ),
            ]),
          ),
        ]),
      ];
    },
  );
}

/// One thing that was found: how well it fits and what is missing for saying more, what its pages say with
/// both sides where they disagree, what that rests on, and the answer a person gives.
class FindScreen extends StatelessWidget {
  const FindScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.find',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = LookRepository(subject.desk);

      return [
        RecordSection(
          load: () => repository.find(id),
          builder: (context, one) => Sides.led(_record(context, repository, one)),
        ),
      ];
    },
  );

  bool _may(String what) => auth.user?.can(what) ?? false;

  /// The answer of a person: while it waits with yes and no under the thumb, and once it is given who gave it and why.
  Widget _answer(BuildContext context, LookRepository repository, Json one, Cuts? grip) {
    final words = LookWords(context);
    final now = codeOf(one['decision']);
    final name = words.name(one);
    final (because, by) = (one['decided_because'], mapOrNull(one['decided_by']));
    final isAsked = saidTo(one) == Verdict.waits && _may(mayJudge);
    PageAct withReason(String how, String done) => asksFirst(
      words('find.$how'),
      title: words('find.${how}Title', {'name': name}),
      body: words('find.${how}Note'),
      done: words('find.$done'),
      danger: true,
      asks: (context, _) => [whyAsk(context)],
      send: (sent) => repository.decide(id, how, sent),
    );
    final confirm = _may(mayJudge) && now != 'confirmed'
        ? doesAtOnce(
            words('find.confirm'),
            words('find.confirmed'),
            () => repository.decide(id, 'confirm'),
          )
        : null;
    final follow =
        _may(mayWatch) && webAddress(one['address']) != null && listOf(one['followed']).isEmpty
        ? doesAtOnce(
            words('find.follow'),
            words('find.isFollowed'),
            () => repository.followFind(id),
          )
        : null;
    final others = [
      if (confirm != null) ?follow,
      if (_may(mayJudge)) ...[
        if (one['party_id'] != null)
          asksFirst(
            words('find.same'),
            title: words('find.sameTitle', {'name': name}),
            body: words('find.sameNote'),
            action: words('find.join'),
            done: words('find.isSame'),
            asks: (context, _) => [
              pickAsk(
                'party_id',
                words('find.sameWho'),
                hint: words('find.sameHint'),
                required: true,
                search: (typed) => partiesNamed(words, repository, typed, but: one['party_id']),
              ),
              whyAsk(context),
            ],
            send: (sent) => repository.join(id, sent),
          ),
        if (now != 'excluded') withReason('exclude', 'excluded'),
        if (now != 'rejected' && !isAsked) withReason('reject', 'rejected'),
      ],
    ];

    return Tile(
      rank: isAsked ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(words('find.answer'), style: context.type.titleSmall)),
          Row(
            spacing: Space.two,
            children: [
              if (!isAsked) VerdictMark(saidTo(one)),
              Expanded(
                child: MediaQuery.withClampedTextScaling(
                  maxScaleFactor: 1.25,
                  child: Text(words.said(one['decision']) ?? '', style: context.type.titleLarge),
                ),
              ),
            ],
          ),
          if (by != null)
            ProseText(
              words('find.decidedBy', {
                'name': words.name(by),
                'day': words.day(one['decided_at']),
              }),
              style: context.type.bodySmall,
            ),
          if (because != null) ProseText(isolated('$because')),
          if (codeOf(one['strength']) == 'weak') ProseText(words('finds.weak')),
          if (one['is_exploratory'] == true) ProseText(words('exploratory')),
          if (isAsked) ...[
            ActBar(isEven: true, first: confirm, others: [withReason('reject', 'rejected')]),
            if (others.isNotEmpty) ActBar(firm: false, isFolded: true, others: others),
          ] else if (confirm != null || follow != null || others.isNotEmpty)
            ActBar(firm: false, first: confirm ?? follow, others: others),
        ]),
      ),
    );
  }

  PageAct _joins(LookWords words, LookRepository repository, Json one, Json other) => asksFirst(
    words('find.thisOne'),
    title: words('find.sameTitle', {'name': words.name(one)}),
    body: words('find.sameWith', {'name': isolated('${other['name']}')}),
    action: words('find.join'),
    done: words('find.isSame'),
    asks: (context, _) => [whyAsk(context)],
    send: (sent) => repository.join(id, {...sent, 'party_id': other['party_id']}),
  );

  PageAct _corrects(LookWords words, LookRepository repository, Json evidence) => asksFirst(
    words('find.correct'),
    title: words('find.correctTitle'),
    body: words('find.correctNote'),
    done: words('find.corrected'),
    asks: (context, _) => [
      FormAsk.words('right', words('find.right'), hint: words('find.rightHint')),
      whyAsk(context),
    ],
    send: (sent) => repository.correct(id, {...sent, 'evidence_id': evidence['id']}),
  );

  List<Widget> _record(BuildContext context, LookRepository repository, Json one) {
    final words = LookWords(context);
    final strings = words.strings;
    final score =
        mapOrNull(one['score']) ?? {'value': one['relevance'], 'coverage': one['coverage']};
    final before = _before(words, one);
    final hasMoved = (shareOf(mapOf(one['trend'])['change']) ?? 1) != 0;
    final same = rowsOf(one['may_be_the_same']);
    final claims = [
      for (final claim in rowsOf(one['claims']))
        if (_saysSomething(claim)) claim,
    ];
    final followed = rowsOf(one['followed']);
    final toRun = one['last_run_id'] == null
        ? null
        : centerTap(
            context,
            '/strategy/research/runs/${one['last_run_id']}',
            auth: auth,
            filters: filters,
          );

    final places = listOf(one['places']);
    Widget lead(Cuts? grip) => ScoreCard(
      rank: Rank.lead,
      grip: grip,
      title: words.line([words.said(one['kind']), words.said(one['strength'])]),
      measure: words('find.fit'),
      about: [
        PartsBelow(spacing: 0, [
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: Builder(
              builder: (context) => NameText(words.name(one), style: context.type.headlineSmall),
            ),
          ),
          if (places.isNotEmpty)
            Builder(
              builder: (context) => Text(words.countries(places), style: context.type.bodySmall),
            ),
          if (places.isEmpty)
            Builder(
              builder: (context) =>
                  Text(words('find.placesUnknown'), style: context.type.bodySmall),
            ),
          if (webAddress(one['address']) case final address?) AddressLine(address),
        ]),
      ],
      score: score,
      partName: (key) =>
          sentenceOf(
            strings,
            rowsOf(score['parts']).where((part) => part['key'] == key).firstOrNull?['title'],
          ) ??
          key,
      confidence: mapOrNull(one['confidence']),
      asOf: score['worked_on'] as String?,
      foot: [
        // Where it stood before is news only where it stood elsewhere.
        if (before != null && hasMoved)
          Builder(builder: (context) => Text(before, style: context.type.bodySmall)),
      ],
    );
    final facts = [
      for (final (label, value) in [
        (words('kind'), words.said(one['kind'])),
        (words('finds.closeness'), words.said(one['closeness'])),
        (words('find.places'), places.isEmpty ? null : words.countries(places)),
        (words('find.foundOn'), words.day(one['found_on'])),
        (words('find.seenOn'), words.day(one['seen_on'])),
        (
          words('find.ofTheGroup'),
          mapOrNull(one['is_company_of_the_group']) == null
              ? null
              : words.name(one['is_company_of_the_group']),
        ),
      ])
        if (value != null && value.isNotEmpty) (label, value as Object),
    ];
    final evidence = mapOrNull(one['evidence']);

    return [
      leading(context, lead, (grip) => _answer(context, repository, one, grip)),
      if (listOf(one['why']).isNotEmpty || listOf(one['against']).isNotEmpty) ForAndAgainst(one),
      if (same.isNotEmpty)
        RowPanel(
          title: words('find.mayBeSame'),
          about: words('find.mayBeSameSubtitle'),
          children: [
            for (final other in same)
              EntryRow(
                name: isolated('${other['name']}'),
                about: sentencesOf(strings, other['why']).join(' '),
                beneath: _may(mayJudge)
                    ? ActBar(firm: false, first: _joins(words, repository, one, other))
                    : null,
              ),
          ],
        ),
      WhatPagesSay(claims),
      RowPanel(
        children: [
          FoldRow(
            name: words('find.evidence'),
            figureText: words.count(rowsOf(evidence?['rows']).length),
            within: (context) => PartsBelow(spacing: Space.two, [
              ProseText(words('find.evidenceSubtitle'), style: context.type.bodySmall),
              EvidenceList(
                evidence,
                actsOf: _may(mayJudge)
                    ? (row) => [
                        if (row['kind'] == 'public_observation' && row['stale'] == null)
                          _corrects(words, repository, row),
                      ]
                    : null,
              ),
            ]),
          ),
          if (followed.isNotEmpty)
            FoldRow(
              name: words('find.followed'),
              figureText: words.count(followed.length),
              within: (_) => PartsBelow(spacing: 0, [
                for (final item in followed)
                  WatchedRow(
                    item,
                    words: words,
                    withList: true,
                    onTap: centerTap(
                      context,
                      '/strategy/watched/${item['id']}',
                      auth: auth,
                      filters: filters,
                    ),
                  ),
              ]),
            ),
          FoldRow(
            name: words('find.about'),
            figureText: words.count(facts.length),
            within: (context) => PartsBelow(spacing: Space.two, [
              Pairs(facts),
              if (before != null && !hasMoved) Text(before, style: context.type.bodySmall),
            ]),
          ),
          if (toRun != null) EntryRow(name: words('find.runOf'), goesOn: true, onTap: toRun),
        ],
      ),
    ];
  }

  /// A name that only repeats what it is the name of says nothing.
  static bool _saysSomething(Json claim) {
    final values = rowsOf(claim['values']);

    return !(codeOf(claim['what']) == 'name' &&
        values.length == 1 &&
        values.single['value'] == claim['about']);
  }

  /// Where it stood before, once there are two that can be read beside one another.
  static String? _before(LookWords words, Json one) {
    final points = rowsOf(mapOf(one['trend'])['points']);
    if (points.length < 2) return null;
    final last = points[points.length - 2];
    final value = pointsText(words.strings, last['value']);

    return value == null
        ? null
        : words('find.before', {'value': isolated(value), 'day': words.day(last['on'])});
  }
}

/// Anybody else in the book, found by name among what was found.
Future<List<Choice>> partiesNamed(
  LookWords words,
  LookRepository repository,
  String typed, {
  Object? but,
}) async {
  final answer = await repository.finds({'search': typed}, 1);
  final seen = <Object?>{null, but};

  return [
    for (final one in rowsOf(answer['data']))
      if (seen.add(one['party_id']))
        ('${one['party_id']}', nameOf(words.strings, one) ?? '', one['host'] as String?),
  ];
}

/// What research never opens and never suggests: added here with a reason, or left out by the profile,
/// which is changed there.
class ExclusionsScreen extends StatelessWidget {
  const ExclusionsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.exclusions',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = LookRepository(subject.desk);

      return [
        AsyncSection<Json>(
          load: repository.exclusions,
          rows: 5,
          shape: const LeadShape(),
          builder: (context, answer) => WithTheRest(
            answer: answer,
            first: _of(answer),
            total: (mapOf(answer['meta'])['total'] as num?)?.toInt() ?? 0,
            page: (page) async => _of(await repository.exclusions(page)),
            builder: (all, rest) => _all(context, repository, answer, all, rest),
          ),
        ),
      ];
    },
  );

  static List<Json> _of(Json answer) => [
    for (final part in const ['in_force', 'lifted']) ...rowsOf(mapOf(answer['data'])[part]),
  ];

  Widget _all(
    BuildContext context,
    LookRepository repository,
    Json answer,
    List<Json> all,
    List<Widget> rest,
  ) {
    final words = LookWords(context);
    final may = auth.user?.can(mayWatch) ?? false;
    final strings = words.strings;
    final lifted = all.where((one) => one['lifted_at'] != null).toList();
    final barred = all.where((one) => one['lifted_at'] == null);
    final told = barred.where((one) => one['from'] == 'research').toList();
    final ofProfile = barred.where((one) => one['from'] != 'research').toList();
    final toProfile = centerTap(context, '/strategy/knowledge', auth: auth, filters: filters);

    // What is left out is left out of: the piece that adds one says it, to whoever may.
    final about = may ? null : words('exclusions.subtitle');

    Widget lead(Cuts? grip) => Tile(
      rank: Rank.lead,
      grip: grip,
      title: words('exclusions.title'),
      about: about,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.four, [
          if (barred.isEmpty) LargeSentence(words('exclusions.none')),
          for (final one in told.take(_inSight)) _told(context, words, repository, one, may: may),
          if (grip != null) AboveGrip(grip),
        ]),
      ),
    );

    // The profile gives no reason for each: that it rules them out is said once, with the way there. It leads where
    // nobody left out anything else.
    Widget profile(Cuts? grip, {Rank rank = Rank.usual}) => Tile(
      rank: rank,
      grip: grip,
      title: words('exclusions.ofTheProfile'),
      about: rank == Rank.lead ? about : null,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          for (final one in ofProfile)
            Barred(isolated('${one['name']}'), kind: words.said(one['kind']) ?? ''),
          if (toProfile != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(words('exclusions.toProfile'), onPressed: toProfile),
            ),
          if (grip != null) AboveGrip(grip),
        ]),
      ),
    );

    Widget adding(Cuts? grip) => Tile(
      rank: Rank.signal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(
            grip,
            child: Text(words('sections.exclusions'), style: context.type.titleSmall),
          ),
          ProseText(words('exclusions.subtitle'), style: context.type.titleMedium),
          ActBar(
            first: asksFirst(
              words('exclusions.add'),
              title: words('exclusions.add'),
              body: words('exclusions.addNote'),
              action: words('exclusions.leaveOut'),
              done: words('exclusions.isLeftOut'),
              asks: (context, _) => [
                FormAsk.choice(
                  'kind',
                  words('kind'),
                  choicesOf(strings, mapOf(answer['data'])['kinds']),
                  required: true,
                ),
                FormAsk.words(
                  'name',
                  words('exclusions.name'),
                  hint: words('exclusions.nameHint'),
                  required: true,
                ),
                FormAsk.words('because', words('exclusions.because'), lines: 3, required: true),
              ],
              send: repository.leaveOut,
            ),
          ),
        ]),
      ),
    );

    return Sides.led([
      leading(
        context,
        told.isEmpty && ofProfile.isNotEmpty ? (grip) => profile(grip, rank: Rank.lead) : lead,
        may ? adding : null,
      ),
      if (told.length > _inSight)
        Tile(
          child: Builder(
            builder: (context) => PartsBelow(spacing: Space.four, [
              for (final one in told.skip(_inSight))
                _told(context, words, repository, one, may: may),
            ]),
          ),
        ),
      if (ofProfile.isNotEmpty && told.isNotEmpty) profile(null),
      if (lifted.isNotEmpty)
        RowPanel(
          children: [
            FoldRow(
              name: words('exclusions.liftedOnes', {
                'n': words.count(mapOf(answer['meta'])['lifted'] ?? lifted.length),
              }),
              within: (context) => PartsBelow([
                for (final one in lifted)
                  EntryRow(
                    name: isolated('${one['name']}'),
                    about: [
                      words.line([
                        words.said(one['kind']),
                        if (one['because'] != null) isolated('${one['because']}'),
                      ]),
                      mapOrNull(one['lifted_by']) == null
                          ? words('exclusions.liftedOn', {'day': words.day(one['lifted_at'])})
                          : words('exclusions.liftedBy', {
                              'name': words.name(one['lifted_by']),
                              'day': words.day(one['lifted_at']),
                            }),
                    ].nonNulls.join('\n'),
                  ),
              ]),
            ),
          ],
        ),
      // The next ones may belong to any of the pieces above, so the way to them is a piece of its own.
      if (rest.isNotEmpty) Tile(child: PartsBelow(spacing: Space.one, rest)),
    ]);
  }

  /// As many as leave the act of the page in the first window.
  static const int _inSight = 3;

  /// One that somebody left out: its name behind the bar, why in their own words, and the way back in.
  Widget _told(
    BuildContext context,
    LookWords words,
    LookRepository repository,
    Json one, {
    required bool may,
  }) {
    final said = PartsBelow(spacing: 0, [
      if (one['because'] != null) ProseText(isolated('${one['because']}')),
      if (_byOn(words, one['added_by'], one['added_on']) case final by?)
        Text(by, style: context.type.bodySmall),
    ]);
    final act = may
        ? ActBar(
            firm: false,
            first: doesAtOnce(
              words('exclusions.lift'),
              words('exclusions.lifted', {'name': isolated('${one['name']}')}),
              () => repository.letIn(idOf(one['id'])),
            ),
          )
        : null;
    final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.2;

    return PartsBelow(spacing: Space.two, [
      Barred(isolated('${one['name']}'), kind: words.said(one['kind']) ?? ''),
      if (act == null || isLarge) ...[
        said,
        ?act,
      ] else
        Row(
          spacing: Space.three,
          children: [
            Expanded(child: said),
            SizedBox(
              width: 144,
              child: Align(alignment: AlignmentDirectional.centerEnd, child: act),
            ),
          ],
        ),
    ]);
  }

  static String? _byOn(LookWords words, Object? by, Object? on) => mapOrNull(by) == null
      ? words.day(on)
      : words('exclusions.byOn', {'name': words.name(by), 'day': words.day(on)});
}
