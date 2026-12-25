/// The decision center: what waits for somebody, the questions of the company with where each stands, and
/// the requests for a yes. And one request, read in full before anybody answers it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/approval_sheet.dart' show RequestLine;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../guard/guard_words.dart' show openOf;
import '../guard/guardians_screens.dart' show SeverityCount;
import '../look/look_words.dart' show NamedByItsList, doesAtOnce;
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'board_forms.dart';
import 'board_words.dart';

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

  /// The filters of a list whose choices the list itself names. What a link narrowed it to holds until then.
  FormAsk _named(BoardWords words, String name, String label, List<Choice> choices) =>
      FormAsk.choice(name, label, [
        ...choices,
        if (_start[name] case final held? when choices.isEmpty) (held, '…', null),
      ]);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.decisions',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final words = BoardWords(context);
      final desk = BoardDesk(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        ProseText(words('center.subtitle')),
        if (desk.can(mayPrepare)) ActBar(firm: false, first: beginQuestion(desk, words)),
        CenterTabs(
          tabs: [for (final one in _views) (one, words('center.$one'))],
          value: _view,
          onChanged: (view) => setState(() => _view = view),
        ),
        KeyedSubtree(
          key: ValueKey(_view),
          child: switch (_view) {
            'decisions' => _questions(context, desk, words),
            'requests' => _requests(context, desk, words, subject),
            _ => _inbox(context, desk, words, subject),
          },
        ),
        if (desk.tap(context, '/strategy/war-room') case final open?)
          LinkLine(words('pages.warRoom'), open),
      ];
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

    return BoardParts([
      // Above the list: what is left out of it changes what an empty one means.
      if (couldNotSay.isNotEmpty) NoteBox(tone: Urgency.danger, lines: couldNotSay),
      if (open.isEmpty && more.isNotEmpty) NoteBox(tone: Urgency.info, lines: more),
      if (overdue > 0)
        NoteBox(tone: Urgency.warning, lines: [words.counted('inbox.overdue', overdue)]),
      if (open.isNotEmpty)
        Wrap(
          spacing: 8,
          runSpacing: 6,
          children: [for (final (severity, count) in open) SeverityCount(severity, count)],
        ),
      CenterList(
        title: words('inbox.title'),
        opening: Opening('shown', all: 'all', said: words('inbox.now')),
        ask: (filters, page) async => {
          ...await naming(subject.desk, desk.repository.inbox(filters, page), 'waits'),
          'is_usual': !filters.containsKey('shown'),
        },
        start: _start,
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
      if (open.isNotEmpty && more.isNotEmpty) NoteBox(tone: Urgency.info, lines: more),
    ]);
  }

  Widget _entry(BuildContext context, BoardDesk desk, BoardWords words, Json entry, String? kind) {
    final day = words.day(entry['due_on']);
    final since = words.day(entry['since']);
    final isLate = entry['is_overdue'] == true;
    final putOff = words.day(entry['put_off_until']);
    final seen = words.day(entry['seen_at']);

    return RowTile(
      title: words.said(entry['title']) ?? kind ?? '',
      chips: [SeverityChip('${entry['severity']}'), if (kind != null) StatusChip(kind)],
      onTap: desk.tap(context, entry['link'] as String?),
      lines: [
        if (day != null)
          words(isLate ? 'inbox.wasDue' : 'inbox.due', {'day': day})
        else if (since != null)
          words('inbox.since', {'day': since}),
        if (entry['is_yours'] != true) words('inbox.notYours'),
        for (final other in rowsOf(entry['also']))
          if (_also(context, desk, words, other) case (final said, null)) said,
        if (putOff != null)
          words('inbox.putOffUntil', {'day': putOff})
        else if (seen != null)
          words('inbox.seenOn', {'day': seen}),
      ],
      children: [
        if (entry['note'] case final String note when note.isNotEmpty) QuoteText(note),
        for (final other in rowsOf(entry['also']))
          if (_also(context, desk, words, other) case (final said, final open?))
            LinkLine(said, open),
        _acts(desk, words, entry),
      ],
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

  Widget _questions(BuildContext context, BoardDesk desk, BoardWords words) => CenterList(
    title: words('list.heading'),
    opening: Opening('state', all: 'all', said: words('list.live')),
    ask: (filters, page) async => {
      ...await desk.repository.decisions(filters, page),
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
    row: (one) => RowTile(
      title: isolated(words.title(one)),
      chips: [
        SeverityChip('${one['severity']}'),
        stateChip('decision', one['state'], words.named(one['state_name'])),
      ],
      onTap: desk.tap(context, '/strategy/decisions/${one['id']}'),
      lines: [
        words.said(one['kind_name']),
        '${words('list.holder')}: ${words.person(one['holder']) ?? words('list.nobody')}',
        switch ((words.day(one['deferred_until']), words.day(one['decide_by']))) {
          (final until?, _) => words('list.until', {'day': until}),
          (_, final by?) => '${words('list.by')}: $by',
          _ => words('list.noDay'),
        },
        if (one['has_to_be_looked_at'] == true) words('list.again'),
      ],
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

    return CenterList(
      title: words('requests.title'),
      ask: (filters, page) =>
          naming(subject.desk, desk.repository.requests(filters, page), 'requests'),
      start: _start,
      filters: [
        FormAsk.choice('status', words('requests.state'), [
          for (final one in const ['pending', 'approved', 'rejected', 'withdrawn', 'superseded'])
            (one, words('requests.states.$one'), null),
        ]),
        _named(words, 'operation', words('requests.operation'), [
          for (final one in operations) ('${one['key']}', words.named(one['name']), null),
        ]),
      ],
      row: (one) => RowTile(
        title: one['withheld'] == true
            ? words('requests.withheld')
            : isolated(
                words.either(one['title'], one['title_ar']) ?? words.named(one['operation_name']),
              ),
        chips: [stateChip('request', one['status'], words('requests.states.${one['status']}'))],
        onTap: desk.tap(context, '/strategy/decisions/requests/${one['id']}'),
        lines: [
          words.named(one['operation_name']),
          words.line([
            '${words('requests.by')}: '
                '${words.person(one['requested_by']) ?? words('requests.itself')}',
            words.day(one['requested_at']),
          ]),
          if (one['status'] == 'pending')
            '${words('requests.yours')}: '
                '${words(one['may_answer'] == true ? 'requests.waitsForYou' : 'requests.waitsForOthers')}',
        ],
      ),
      none: (_, {required isNarrowed}) =>
          nothingHere(words.strings, isNarrowed: isNarrowed, otherwise: words('requests.none')),
      notes: (_) => [words('requests.subtitle')],
    );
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
    regions: (context, subject) {
      final words = BoardWords(context);
      final desk = BoardDesk(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          load: () => desk.repository.request(id),
          builder: (context, one) => BoardParts([
            _head(words, one),
            if (mapOrNull(one['changed_since']) case final since?) ?_since(words, since),
            _asked(context, desk, words, one),
            _answer(desk, words, one),
            _steps(words, one),
          ]),
        ),
      ];
    },
  );

  Widget _head(BoardWords words, Json one) => SectionCard(
    title: words.named(one['operation_name']),
    child: BoardParts([
      if (words.either(one['title'], one['title_ar']) case final title?) ProseText(isolated(title)),
      Wrap(
        children: [stateChip('request', one['status'], words('requests.states.${one['status']}'))],
      ),
    ], spacing: 10),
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

  Widget _asked(BuildContext context, BoardDesk desk, BoardWords words, Json one) => BoardCard(
    title: words('request.asked'),
    children: [
      if (one['withheld'] == true)
        ProseText(words('request.withheld'))
      else
        for (final line in rowsOf(one['asked'])) RequestLine(line, auth: auth, filters: filters),
      if (desk.tap(context, mapOf(one['record'])['link'] as String?) case final open?)
        LinkLine(words('request.toDecision'), open),
    ],
  );

  Widget _answer(BoardDesk desk, BoardWords words, Json one) {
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

    final acts = [
      if (mayAnswer) ...[
        // What has moved since is not approved: the gate would refuse it, and the page says so already.
        if (since == null || since['is_the_same'] == true) _act(desk, words, one, 'approve'),
        _act(desk, words, one, 'refuse', isRequired: true, danger: true),
      ],
      if (one['may_withdraw'] == true) _act(desk, words, one, 'withdraw'),
    ];

    return BoardCard(
      title: words('request.answers'),
      note: mayAnswer ? words('request.yours') : null,
      children: [
        if (why != null) ProseText(why),
        BoardFacts([
          fact(
            words('request.by'),
            words.person(one['requested_by']) ?? words('request.itself'),
            words.moment(one['requested_at']),
          ),
          fact(words('request.withNote'), note(one['request_note'])),
          fact(
            words('request.decidedBy'),
            words.person(one['decided_by']),
            words.moment(one['decided_at']),
          ),
          fact(words('request.answer'), note(one['decision_note'])),
          fact(words('request.expires'), words.moment(one['expires_at'])),
          fact(words('request.used'), words.moment(one['consumed_at'])),
        ]),
        if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1)),
      ],
    );
  }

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
    body: words('request.${how}Note'),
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
          children: [if (step['note'] case final String note when note.isNotEmpty) QuoteText(note)],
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
