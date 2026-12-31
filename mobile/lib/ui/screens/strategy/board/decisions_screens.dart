/// The decision center: what waits for somebody, the questions of the company with where each stands, and
/// the requests for a yes. And one request, read in full before anybody answers it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/board_repository.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart' show AsyncSection;
import '../../legal/act_sheet.dart';
import '../../legal/approval_sheet.dart' show RequestLine;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../guard/guard_words.dart' show openOf;
import '../look/look_words.dart' show NamedByItsList, doesAtOnce;
import '../office/brief_points.dart';
import '../parts/listing.dart';
import '../parts/nothing_yet.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'board_forms.dart';
import 'board_words.dart';
import 'decisions_lead.dart';
import 'session_lead.dart' show hueOfStage;

const _views = ['waits', 'decisions', 'requests'];

class DecisionsScreen extends StatefulWidget {
  const DecisionsScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `view` and what narrows the list it opens on.
  final Map<String, String> at;

  @override
  State<DecisionsScreen> createState() => _DecisionsScreenState();
}

class _DecisionsScreenState extends State<DecisionsScreen> with NamedByItsList {
  late final String _first = _views.contains(widget.at['view']) ? widget.at['view']! : 'waits';
  late String _view = _first;

  /// What a link narrowed one list to means nothing in another.
  Map<String, String> get _start => _view == _first ? widget.at : const {};

  /// Every kind that was named at a desk. The list counts only what waits now: a kind whose last entry
  /// was taken keeps its name, with none of it.
  final _kindsNamed = <String, Map<String, Object?>>{};

  /// The first page of each list as it stands with nothing narrowed: what leads is made of these.
  final _whole = <String, List<Json>>{};

  /// The lists of a company into which nothing was ever written, by whose they are. None of them is named before it is
  /// known that no question was ever asked, one that is over or closed to this reader as well.
  final _never = <String, Set<String>>{};

  /// How grave, where a press on the piece that leads narrowed the list to it.
  String? _gravity;

  Future<Json> _kept(
    StrategySubject subject,
    String view,
    Map<String, String> filters,
    int page,
    Future<Json> answer,
  ) async {
    final all = await answer;
    if (filters.isNotEmpty || page != 1) return all;

    final whose = '${subject.desk}';
    // Nothing more is asked where this one holds something, and what is known of the others stays.
    final never = !_holdsNothing(view, all)
        ? {
            if (view != 'decisions') ...{...?_never[whose]}..remove(view),
          }
        : await _neverHeld(BoardRepository(subject.desk), view);
    if (mounted) {
      setState(() {
        _whole['$view $whose'] = rowsOf(all['data']);
        _never[whose] = never;
      });
    }

    return all;
  }

  /// Which of the lists never held anything, once [view] came back empty. That no question is open says nothing of those
  /// that are over, so all of them are asked for; where there is one, the others are left alone.
  Future<Set<String>> _neverHeld(BoardRepository repository, String view) async {
    try {
      if (!_holdsNothing('decisions', await repository.decisions(const {'state': 'all'}, 1))) {
        return const {};
      }
      final others = await Future.wait([
        if (view != 'waits') repository.inbox(const {}, 1).then((all) => ('waits', all)),
        if (view != 'requests') repository.requests(const {}, 1).then((all) => ('requests', all)),
      ]);

      return {
        'decisions',
        view,
        for (final (other, all) in others)
          if (_holdsNothing(other, all)) other,
      };
    } on Object {
      // What could not be asked is not known to be empty: the list stands and says what it knows.
      return const {};
    }
  }

  static bool _holdsNothing(String view, Json answer) {
    final meta = mapOf(answer['meta']);

    return rowsOf(answer['data']).isEmpty &&
        switch (view) {
          // What was put off is in the list only for whoever asks for it, and a part that could not say may hold something.
          'waits' =>
            meta['is_whole'] != false && (shareOf(mapOf(meta['counts'])['put_off']) ?? 0) == 0,
          'decisions' => meta['some_are_withheld'] != true,
          _ => true,
        };
  }

  /// The filters of a list whose choices the list itself names. What a link narrowed it to holds until then.
  FormAsk _named(BoardWords words, String name, String label, List<Choice> choices) =>
      FormAsk.choice(name, label, [
        ...choices,
        if (_start[name] case final held? when choices.isEmpty) (held, '…', null),
      ]);

  @override
  Widget build(BuildContext context) => StrategyPage(
    hasSides: true,
    page: 'strategy.decisions',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final words = BoardWords(context);
      final desk = BoardDesk(auth: widget.auth, filters: widget.filters, subject: subject);

      final never = _never['${subject.desk}'] ?? const {};
      final isFirstDay = never.length == _views.length;

      return [
        // Where none of the three holds anything there is nothing to choose between.
        if (!isFirstDay)
          CenterTabs(
            tabs: [for (final one in _views) (one, words('center.$one'))],
            value: _view,
            onChanged: (view) => setState(() => _view = view),
          ),
        KeyedSubtree(
          key: ValueKey('$_view ${never.contains(_view)}'),
          child: never.contains(_view)
              ? _nothingYet(context, desk, words, subject, isFirstDay: isFirstDay)
              : switch (_view) {
                  'decisions' => _questions(context, desk, words, subject),
                  'requests' => _requests(context, desk, words, subject),
                  _ => _inbox(context, desk, words, subject),
                },
        ),
        if (_view != 'decisions' && !never.contains(_view) && desk.can(mayPrepare) ||
            desk.tap(context, '/strategy/war-room') != null)
          RowPanel(
            children: [
              // Among the questions themselves it stands on the piece that leads.
              if (_view != 'decisions' && !never.contains(_view) && desk.can(mayPrepare))
                EntryRow(
                  name: beginQuestion(desk, words).label,
                  lead: const SignMark(Signs.add),
                  goesOn: true,
                  onTap: () => beginQuestion(desk, words).form!(context),
                ),
              if (desk.tap(context, '/strategy/war-room') case final open?)
                EntryRow(
                  name: words('pages.warRoom'),
                  about: words('room.subtitle'),
                  lead: const SignMark(Signs.scale),
                  goesOn: true,
                  onTap: open,
                ),
            ],
          ),
      ];
    },
  );

  /// Before the first question: one piece says so and begins it. Pulled down, or come back to, it asks again and gives
  /// way to the lists as soon as one of them holds something.
  Widget _nothingYet(
    BuildContext context,
    BoardDesk desk,
    BoardWords words,
    StrategySubject subject, {
    required bool isFirstDay,
  }) => AsyncSection<Set<String>>(
    key: ValueKey('never ${subject.desk}'),
    initial: _never['${subject.desk}'],
    shape: const LeadShape(),
    load: () async {
      final view = _view;
      await _kept(subject, view, const {}, 1, switch (view) {
        'decisions' => desk.repository.decisions(const {}, 1),
        'requests' => desk.repository.requests(const {}, 1),
        _ => desk.repository.inbox(const {}, 1),
      });

      return _never['${subject.desk}'] ?? const {};
    },
    builder: (context, _) {
      final mayAsk = desk.can(mayPrepare);
      final isOfRequests = _view == 'requests' && !isFirstDay;

      return NothingYet(
        isOfRequests
            ? words('requests.none')
            : [
                words.strings('strategy.phone.questions.never'),
                if (mayAsk) words('form.beginNote'),
              ].join(' '),
        more: isOfRequests
            ? words('requests.subtitle')
            : isFirstDay
            ? words.strings('strategy.phone.questions.here')
            : null,
        begins: mayAsk ? beginQuestion(desk, words) : null,
      );
    },
  );

  List<Choice> _severities(BoardWords words) => [
    for (final one in severities) (one, words.strings('strategy.parts.severity.$one'), null),
  ];

  // ─── What waits ───

  Widget _inbox(BuildContext context, BoardDesk desk, BoardWords words, StrategySubject subject) {
    final named = namesOf(subject.desk, 'waits');
    final counts = mapOf(named['counts']);
    final now = {for (final one in rowsOf(counts['by_kind'])) '${one['kind']}': one};
    final known = _kindsNamed.putIfAbsent('${subject.desk}', () => {})
      ..addAll({for (final MapEntry(:key, :value) in now.entries) key: value['name']});
    final kinds = {
      for (final MapEntry(:key, :value) in known.entries)
        key: (
          name: words.named(value),
          count: words.count(now[key]?['count'] ?? 0),
          hasMore: now[key]?['has_more'] == true,
        ),
    };
    // More may wait than a list can hold, and that is no fault of any part of it.
    final couldNotSay = sentencesOf(words.strings, named['could_not_say']);
    final more = sentencesOf(words.strings, named['more']);
    final overdue = shareOf(counts['overdue']) ?? 0;
    final open = openOf(counts['by_severity']);

    final rows = _whole['waits ${subject.desk}'] ?? const <Json>[];
    final late = [
      for (final one in rows)
        if (one['is_overdue'] == true && one['is_yours'] == true) one,
    ];
    final first = late.isNotEmpty
        ? late
        : rows.where((one) => one['is_yours'] == true).take(1).toList();
    final pastDay = overdue > 0 ? words.counted('inbox.overdue', overdue) : null;
    Widget lead([Cuts? grip]) => WhatWaits(
      open,
      chosen: _gravity,
      note: late.isEmpty ? pastDay : null,
      grip: grip,
      onChoose: (severity) => setState(() => _gravity = severity),
    );
    Widget look([Cuts? grip]) => LookFirst(
      first,
      title: late.isEmpty
          ? words.strings('strategy.phone.inbox.first')
          : (pastDay ?? '').replaceFirst(RegExp(r'\.$'), ''),
      open: (one) => desk.tap(context, one['link'] as String?),
      grip: grip,
    );

    return Sides([
      // Above the list: what is left out of it changes what an empty one means.
      if (couldNotSay.isNotEmpty) NoteBox(tone: Urgency.danger, lines: couldNotSay),
      if (open.isEmpty && more.isNotEmpty) NoteBox(tone: Urgency.info, lines: more),
      if (named.isEmpty)
        const LeadShape()
      else if (open.isNotEmpty)
        if (first.isEmpty)
          lead()
        else if (Gripping.isFor(context))
          Gripping(above: lead, below: look)
        else ...[
          lead(),
          look(),
        ],
      Aside(
        CenterList(
          key: ValueKey(_gravity),
          title: words('inbox.title'),
          opening: Opening('shown', all: 'all', said: words('inbox.now')),
          ask: (filters, page) async => {
            // Named once it is known what an empty one means, so that nothing gives way twice.
            ...await naming(
              subject.desk,
              _kept(subject, 'waits', filters, page, desk.repository.inbox(filters, page)),
              'waits',
            ),
            'is_usual': !filters.containsKey('shown'),
          },
          start: {..._start, 'severity': ?_gravity},
          filters: [
            FormAsk.choice('whose', words('inbox.whose'), [
              for (final one in const ['mine', 'others']) (one, words('inbox.$one'), null),
            ]),
            FormAsk.choice('severity', words('severity'), _severities(words)),
            _named(words, 'kind', words('inbox.kind'), [
              for (final MapEntry(:key, :value) in kinds.entries)
                (
                  key,
                  '${value.name} (${value.hasMore ? words('inbox.moreThan', {'n': value.count}) : value.count})',
                  null,
                ),
            ]),
            FormAsk.choice('shown', words('inbox.shown'), [
              for (final one in const ['put_off', 'all']) (one, words('inbox.$one'), null),
            ]),
          ],
          row: (entry) => _entry(context, desk, words, entry, kinds['${entry['kind']}']?.name),
          none: (_, {required isNarrowed}) => nothingHere(
            words.strings,
            isNarrowed: isNarrowed,
            otherwise: words(switch (more) {
              _ when couldNotSay.isNotEmpty => 'inbox.noneKnown',
              [] => 'inbox.none',
              _ => 'inbox.noneSoFar',
            }),
          ),
          notes: (answer) => [
            words('inbox.subtitle'),
            // What was put off is in the list only for whoever asks for it.
            if (answer['is_usual'] == true) '${words('inbox.shown')}: ${words('inbox.now')}',
          ],
        ),
      ),
      if (open.isNotEmpty && more.isNotEmpty) NoteBox(tone: Urgency.info, lines: more),
    ]);
  }

  Widget _entry(BuildContext context, BoardDesk desk, BoardWords words, Json entry, String? kind) {
    final day = words.dayInRow(entry['due_on']);
    final since = words.dayInRow(entry['since']);
    final isLate = entry['is_overdue'] == true;
    final putOff = words.dayInRow(entry['put_off_until']);
    final seen = words.dayInRow(entry['seen_at']);

    final open = desk.tap(context, entry['link'] as String?);

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: Space.four),
      child: FoldRow(
        name: switch (words.said(entry['title'])) {
          final said? => asSaid(words.strings, said),
          null => kind ?? '',
        },
        about: beside(words.strings, [
          if (entry['severity'] case final String severity when severity != 'low')
            gravitySaid(words.strings, severity),
          kind,
          if (day != null)
            words(isLate ? 'inbox.wasDue' : 'inbox.due', {'day': day})
          else if (since != null)
            words('inbox.since', {'day': since}),
        ]),
        lead: PointLight(hueOfGravity(entry['severity'], context.hues)),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            for (final said in [
              if (entry['is_yours'] != true) words('inbox.notYours'),
              for (final other in rowsOf(entry['also']))
                if (_also(context, desk, words, other) case (final said, null)) said,
              if (putOff != null)
                words('inbox.putOffUntil', {'day': putOff})
              else if (seen != null)
                words('inbox.seenOn', {'day': seen}),
            ])
              ProseText(said, style: context.type.bodySmall),
            if (entry['note'] case final String note when note.isNotEmpty) QuoteText(note),
            for (final other in rowsOf(entry['also']))
              if (_also(context, desk, words, other) case (final said, final open?))
                WordLink.on(said, onPressed: open),
            if (open != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(words.strings('kit.open'), kind: ActKind.main, onPressed: open),
              ),
            _acts(desk, words, entry),
          ],
        ),
      ),
    );
  }

  /// The same thing under another name, with the way to it where it is theirs.
  (String, VoidCallback?) _also(
    BuildContext context,
    BoardDesk desk,
    BoardWords words,
    Json other,
  ) => (
    words('inbox.also', {'what': words.named(other['title'])}),
    desk.tap(context, other['link'] as String?),
  );

  /// What can be done from the list itself. Everything else is answered where the thing is read.
  Widget _acts(BoardDesk desk, BoardWords words, Json entry) {
    final acts = [
      for (final one in rowsOf(entry['answers']))
        if (one['method'] == 'POST' && const {'take', 'start'}.contains(one['act']))
          asksAbout(
            words('inbox.acts.${one['act']}'),
            body: words.said(entry['title']),
            send: (_) async {
              await desk.repository.answer(one);

              return null;
            },
          ),
      if (entry['put_off_until'] != null)
        _marks(desk, words, entry, 'takeUp', 'isTakenUp')
      else ...[
        if (entry['seen_at'] == null) _marks(desk, words, entry, 'seen', 'isSeen'),
        asksAbout(
          words('inbox.putOff'),
          body: words('inbox.putOffNote'),
          action: words('inbox.putOffDo'),
          said: words('inbox.isPutOff'),
          held: {'note': entry['note']},
          asks: (_) => [
            dayAsk('put_off_until', words('inbox.until'), required: true),
            noteAsk(words('inbox.note')),
          ],
          send: (sent) async {
            await desk.repository.mark(entry, sent);

            return null;
          },
        ),
      ],
      if (desk.can(mayPrepare) && !'${entry['kind']}'.startsWith('board.'))
        asksAbout(
          words('inbox.bring'),
          body: words('inbox.bringNote'),
          action: words('inbox.bringDo'),
          said: words('inbox.brought'),
          asks: (_) => [
            FormAsk.choice('as', words('form.kind'), [
              for (final one in _kinds) (one, words('kinds.$one'), null),
            ], required: true),
          ],
          send: (sent) => desk.repository.bring(entry, sent),
          then: (page, answer) =>
              desk.open(page, '/strategy/decisions/${mapOf(answer['data'])['id']}'),
        ),
    ];

    return ActBar(firm: false, first: acts.first, others: acts.sublist(1));
  }

  /// One of the two that take no word. What was noted before stays.
  PageAct _marks(BoardDesk desk, BoardWords words, Json entry, String label, String done) =>
      doesAtOnce(
        words('inbox.$label'),
        words('inbox.$done'),
        () => desk.repository.mark(entry, {'put_off_until': null, 'note': entry['note']}),
      );

  // ─── Questions ───

  static const _kinds = [
    'market_entry',
    'pricing',
    'investment',
    'new_offer',
    'market_shift',
    'discontinue',
    'supplier_change',
    'other',
  ];

  Widget _questions(
    BuildContext context,
    BoardDesk desk,
    BoardWords words,
    StrategySubject subject,
  ) {
    final asked = _whole['decisions ${subject.desk}'];
    final begin = desk.can(mayPrepare) ? ActBar(first: beginQuestion(desk, words)) : null;

    return Sides([
      if (asked == null)
        const LeadShape()
      else if (DaysToSettle.datedOf(asked).isNotEmpty)
        DaysToSettle(asked, today: DateTime.now(), foot: begin)
      else
        ?begin,
      Aside(_asked(context, desk, words, subject)),
    ]);
  }

  Widget _asked(BuildContext context, BoardDesk desk, BoardWords words, StrategySubject subject) =>
      CenterList(
        title: words('list.heading'),
        opening: Opening('state', all: 'all', said: words('list.live')),
        ask: (filters, page) async => {
          ...await _kept(
            subject,
            'decisions',
            filters,
            page,
            desk.repository.decisions(filters, page),
          ),
          'is_usual': !filters.containsKey('state'),
        },
        start: _start,
        filters: [
          FormAsk.choice('state', words('list.state'), [
            ('all', words('list.everything'), null),
            for (final one in decisionStates) (one, words('states.$one'), null),
          ]),
          FormAsk.choice('kind', words('form.kind'), [
            for (final one in _kinds) (one, words('kinds.$one'), null),
          ]),
          FormAsk.choice('severity', words('list.severity'), _severities(words)),
          FormAsk.choice('whose', words('list.whose'), [
            for (final one in const ['mine', 'nobody']) (one, words('list.$one'), null),
          ]),
        ],
        row: (one) => Padding(
          padding: const EdgeInsets.symmetric(horizontal: Space.four),
          child: EntryRow(
            name: isolated(words.title(one)),
            about: words.line([
              beside(words.strings, [
                words.named(one['state_name']),
                if (one['severity'] case final String severity when severity != 'low')
                  gravitySaid(words.strings, severity),
                words.said(one['kind_name']),
                if (words.dayInRow(one['deferred_until']) case final until?)
                  words('list.until', {'day': until}),
              ]),
              beside(words.strings, [
                '${words('list.holder')}: ${words.person(one['holder']) ?? words('list.nobody')}',
                if (one['deferred_until'] == null)
                  switch (words.dayInRow(one['decide_by'])) {
                    final by? => '${words('list.by')}: $by',
                    null => words('list.noDay'),
                  },
              ]),
              if (one['has_to_be_looked_at'] == true) words('list.again'),
            ]),
            lead: PointLight(hueOfStage('${one['state']}', context.hues)),
            goesOn: true,
            onTap: desk.tap(context, '/strategy/decisions/${one['id']}'),
          ),
        ),
        none: (_, {required isNarrowed}) =>
            nothingHere(words.strings, isNarrowed: isNarrowed, otherwise: words('list.none')),
        notes: (answer) => [
          words('list.subtitle'),
          if (answer['is_usual'] == true) '${words('list.state')}: ${words('list.live')}',
          if (mapOf(answer['meta'])['some_are_withheld'] == true)
            words.strings('strategy.parts.region.withheld'),
        ],
      );

  // ─── Requests ───

  Widget _requests(
    BuildContext context,
    BoardDesk desk,
    BoardWords words,
    StrategySubject subject,
  ) {
    final operations = rowsOf(namesOf(subject.desk, 'requests')['operations']);

    final waits = [
      for (final one in _whole['requests ${subject.desk}'] ?? const <Json>[])
        if (one['status'] == 'pending' && one['may_answer'] == true && one['withheld'] != true) one,
    ];

    return Sides([
      if (waits.isNotEmpty)
        RequestsToAnswer(
          waits,
          open: (one) => desk.tap(context, '/strategy/decisions/requests/${one['id']}'),
        ),
      Aside(
        CenterList(
          title: words('requests.title'),
          ask: (filters, page) => naming(
            subject.desk,
            _kept(subject, 'requests', filters, page, desk.repository.requests(filters, page)),
            'requests',
          ),
          start: _start,
          filters: [
            FormAsk.choice('status', words('requests.state'), [
              for (final one in const [
                'pending',
                'approved',
                'rejected',
                'withdrawn',
                'superseded',
              ])
                (one, words('requests.states.$one'), null),
            ]),
            _named(words, 'operation', words('requests.operation'), [
              for (final one in operations) ('${one['key']}', words.named(one['name']), null),
            ]),
          ],
          row: (one) => Padding(
            padding: const EdgeInsets.symmetric(horizontal: Space.four),
            child: EntryRow(
              name: one['withheld'] == true
                  ? words('requests.withheld')
                  : isolated(
                      words.either(one['title'], one['title_ar']) ??
                          words.named(one['operation_name']),
                    ),
              about: words.line([
                beside(words.strings, [
                  words('requests.states.${one['status']}'),
                  if (one['status'] == 'pending')
                    words(
                      one['may_answer'] == true
                          ? 'requests.waitsForYou'
                          : 'requests.waitsForOthers',
                    ),
                  words.named(one['operation_name']),
                ]),
                '${words('requests.by')}: '
                    '${beside(words.strings, [words.person(one['requested_by']) ?? words('requests.itself'), words.dayInRow(one['requested_at'])])}',
              ]),
              lead: PointLight(hueOfRequest('${one['status']}', context.hues)),
              goesOn: true,
              onTap: desk.tap(context, '/strategy/decisions/requests/${one['id']}'),
            ),
          ),
          none: (_, {required isNarrowed}) =>
              nothingHere(words.strings, isNarrowed: isNarrowed, otherwise: words('requests.none')),
          notes: (_) => [words('requests.subtitle')],
        ),
      ),
    ]);
  }
}

/// One request for a yes, in full before anybody answers it: what is asked, by whom, on which version, and
/// what has changed under it since. The answer is bound to what was read here.
class RequestScreen extends StatelessWidget {
  const RequestScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.request',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final words = BoardWords(context);
      final desk = BoardDesk(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          shape: const LeadShape(),
          load: () => desk.repository.request(id),
          builder: (context, one) => Sides([
            if (Gripping.isFor(context))
              Gripping(
                above: (grip) => _asked(context, desk, words, one, grip),
                below: (grip) => _answer(desk, words, one, grip),
              )
            else ...[
              _asked(context, desk, words, one),
              _answer(desk, words, one),
            ],
            if (_isAnswered(one)) ?_what(words, one),
            Aside(_steps(words, one)),
          ]),
        ),
      ];
    },
  );

  /// What rests under it says the same as when it was asked, or what does not.
  Widget? _since(BoardWords words, Json since) {
    final (changed, unread) = (listOf(since['changed']), listOf(since['cannot_be_checked']));
    final said = sentencesOf(words.strings, [...changed, ...unread]);

    return switch (since) {
      _ when changed.isNotEmpty => NoteBox(
        tone: Urgency.danger,
        title: words('request.changed'),
        lines: [words('request.changedBody'), ...said],
      ),
      _ when unread.isNotEmpty => NoteBox(
        tone: Urgency.warning,
        title: words('request.unchecked'),
        lines: [words('request.uncheckedBody'), ...said],
      ),
      {'is_the_same': true} => ProseText(words('request.theSame')),
      {'withheld': true} => NoteBox(tone: Urgency.warning, title: words('request.changedWithheld')),
      _ => null,
    };
  }

  static final _code = RegExp(r'^[a-z_]+(:\d+)+$');

  static bool _isAnswered(Json one) => one['status'] != 'pending';

  /// The lines after the first name what the yes is bound to. What it is about is the sentence over them.
  List<Widget> _lines(BoardWords words, Json one) => [
    for (final line in rowsOf(one['asked']))
      if (words.named(line['text']) != words.either(one['title'], one['title_ar']))
        RequestLine(line, auth: auth, filters: filters),
  ];

  /// Once it is answered what was asked stands under the answer.
  Widget? _what(BoardWords words, Json one) => switch (_lines(words, one)) {
    final lines when lines.isNotEmpty && one['withheld'] != true => Tile(
      title: words('request.asked'),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: lines),
    ),
    _ => null,
  };

  /// What is asked, in full: it is read before anything can be pressed.
  Widget _asked(BuildContext context, BoardDesk desk, BoardWords words, Json one, [Cuts? grip]) {
    final title = words.either(one['title'], one['title_ar']);
    final open = desk.tap(context, mapOf(one['record'])['link'] as String?);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: words.named(one['operation_name']),
      onOpen: open == null ? null : (_) => open(),
      openSays: words('request.toDecision'),
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.three),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (title != null) LargeSentence(isolated(title), style: context.type.headlineSmall),
            const SizedBox(height: Space.three),
            if (one['withheld'] == true)
              ProseText(words('request.withheld'))
            else if (!_isAnswered(one))
              ..._lines(words, one),
          ],
        ),
      ),
    );
  }

  /// The answer under what it is about: on the signal while it is this reader's, a block in the hue of what became of it after.
  Widget _answer(BoardDesk desk, BoardWords words, Json one, [Cuts? grip]) {
    final isPending = one['status'] == 'pending';
    final mayAnswer = one['may_answer'] == true;
    final since = mapOrNull(one['changed_since']);
    // Whoever lacks something for it is told what, in place of a button that would be refused.
    final why = !isPending || mayAnswer
        ? null
        : words.said(one['why_not_yours']) ??
              switch (words.named(one['takes'])) {
                '' => null,
                final takes => takes,
              };
    String? note(Object? typed) => typed == null || typed == '' ? null : isolated('$typed');
    String who(Object? person, Object? at) =>
        beside(words.strings, [words.person(person) ?? words('request.itself'), words.moment(at)]);
    final isSame = since == null || since['is_the_same'] == true;
    final known = [
      (words('request.by'), who(one['requested_by'], one['requested_at'])),
      if (note(one['request_note']) case final said?) (words('request.withNote'), said),
      if (one['decided_by'] != null || one['decided_at'] != null)
        (words('request.decidedBy'), who(one['decided_by'], one['decided_at'])),
      if (note(one['decision_note']) case final said?) (words('request.answer'), said),
      if (words.moment(one['expires_at']) case final at?) (words('request.expires'), at),
      if (words.moment(one['consumed_at']) case final at?) (words('request.used'), at),
    ];

    return Tile(
      rank: isPending && mayAnswer ? Rank.signal : Rank.usual,
      block: isPending ? null : (hues) => hueOfRequest('${one['status']}', hues) ?? hues.mute,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                isPending && mayAnswer
                    ? words('request.yours').replaceFirst(RegExp(r'\.$'), '')
                    : words(isPending ? 'requests.states.pending' : 'request.answers'),
                style: context.type.titleMedium,
              ),
            ),
            if (!isPending)
              Text(
                words('requests.states.${one['status']}'),
                style: FigureSize.lead.words(context),
              ),
            if (since != null) ?_since(words, since),
            if (why != null) ProseText(why),
            if (mayAnswer)
              Row(
                spacing: Space.two,
                children: [
                  // What has moved since is not approved: the gate would refuse it, and the page says so already.
                  if (isSame)
                    Expanded(child: _press(_act(desk, words, one, 'approve'), isMain: true)),
                  Expanded(
                    child: _press(
                      _act(desk, words, one, 'refuse', isRequired: true, danger: true),
                      isMain: false,
                    ),
                  ),
                ],
              ),
            if (one['may_withdraw'] == true)
              ActBar(firm: false, first: _act(desk, words, one, 'withdraw')),
            Pairs(known),
          ],
        ),
      ),
    );
  }

  Widget _press(PageAct act, {required bool isMain}) => Builder(
    builder: (context) => Act(
      act.label,
      kind: isMain ? ActKind.main : ActKind.usual,
      isWide: true,
      onPressed: () => act.form!(context),
    ),
  );

  static const _done = {'approve': 'approved', 'refuse': 'refused', 'withdraw': 'withdrawn'};

  PageAct _act(
    BoardDesk desk,
    BoardWords words,
    Json one,
    String how, {
    bool isRequired = false,
    bool danger = false,
  }) => asksAbout(
    words('request.$how'),
    // The request lies under the sheet, so what is answered is named over the note.
    body: [
      if (words.either(one['title'], one['title_ar']) case final title?) isolated(title),
      words('request.${how}Note'),
    ].join('\n'),
    said: words('request.${_done[how]}'),
    danger: danger,
    asks: (_) => [noteAsk(words('request.noteOf'), required: isRequired)],
    send: (sent) async {
      how == 'withdraw'
          ? await desk.repository.withdrawRequest(id, sent)
          : await desk.repository.answerRequest(id, how, digest: '${one['digest']}', said: sent);

      return null;
    },
  );

  Widget _steps(BoardWords words, Json one) => RowsCard(
    title: words('request.steps'),
    rows: [
      for (final step in rowsOf(one['steps']))
        RowTile(
          title: words.strings('legal.approval.event.${step['action']}'),
          lines: [
            words.line([
              switch (step['by']) {
                final String who when who.isNotEmpty => isolated(who),
                _ => words('request.itself'),
              },
              words.moment(step['at']),
            ]),
            ...sentencesOf(words.strings, step['because']),
          ],
          // What it was spent on is written by the machine as a code, and the version stands above.
          children: [
            if (step['note'] case final String note when note.isNotEmpty && !_code.hasMatch(note))
              QuoteText(note),
          ],
        ),
    ],
    foot: [
      if (one['digest'] case final String digest)
        Folded(
          bare: true,
          title: words('request.digest'),
          children: [BoardNote(words('request.digestNote')), BoardNote(isolated(digest))],
        ),
    ],
  );
}
