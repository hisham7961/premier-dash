/// The letters of one legal entity, or of every one the reader may open: which of them has to be
/// answered next, how many are waiting, and the list to find one in.
///
/// Each figure opens exactly the letters it counted. Nothing arrives here by itself: a letter is
/// recorded by a person, and the page says so where it speaks of mailboxes.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'each_company.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'letter_acts.dart';
import 'letter_rows.dart';
import 'letter_screen.dart';
import 'letter_words.dart';
import 'main_button.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';
import 'searched_list.dart';

/// What each figure counts: its name, the server's for it, and how much it wants attention.
const _counts = <(String, String, Urgency?)>[
  ('unanswered', 'unanswered', null),
  ('overdue', 'overdue', Urgency.danger),
  ('due_soon', 'due_soon', Urgency.warning),
  ('open_day', 'deadline_not_settled', Urgency.warning),
  ('replies', 'replies_in_preparation', null),
];

class CorrespondenceScreen extends StatefulWidget {
  const CorrespondenceScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<CorrespondenceScreen> createState() => _CorrespondenceScreenState();
}

class _CorrespondenceScreenState extends State<CorrespondenceScreen> {
  final _inbox = GlobalKey<_InboxState>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.correspondence,
      title: strings('legal.letter.title'),
      auth: widget.auth,
      filters: widget.filters,
      entity: true,
      several: true,
      follows: const {ViewPart.place, ViewPart.form},
      floatingAction: widget.auth.user?.can('legal.manage_documents') ?? false
          ? MainButton(strings('legal.letter.record'), () => _inbox.currentState?.record)
          : null,
      regions: (context, subject) {
        final desk = deskOf(subject, widget.auth, widget.filters);

        return [
          AsyncSection<(Json, LetterWords)>(
            load: () => bothOf(desk.papers.letters(subject.view), LetterWords.of(desk)),
            panel: true,
            rows: 4,
            builder: (context, read) =>
                _Inbox(key: _inbox, desk: desk, view: subject.view, first: read.$1, words: read.$2),
          ),
          // The last row stays clear of the button that floats over the page.
          if (!desk.fromOutside)
            Padding(
              padding: const EdgeInsets.only(bottom: 64),
              child: FoldedParts([
                (
                  title: strings('legal.letter.mailbox.title'),
                  said: null,
                  children: [_Mailboxes(desk)],
                ),
              ]),
            ),
        ];
      },
    );
  }
}

class _Inbox extends StatefulWidget {
  const _Inbox({
    super.key,
    required this.desk,
    required this.view,
    required this.first,
    required this.words,
  });

  final Desk desk;
  final Map<String, String> view;
  final Json first;
  final LetterWords words;

  @override
  State<_Inbox> createState() => _InboxState();
}

class _InboxState extends State<_Inbox> {
  Future<void> _open(Json letter) async {
    await widget.desk.openUnder(
      context,
      letter,
      (desk) => LetterScreen(desk: desk, id: idOf(letter['id'])),
      title: Strings.of(context)('legal.letter.title'),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> record() async {
    final letter = await showSheet<Json>(
      context,
      recordLetterSheet(Strings.of(context), widget.desk, widget.words),
    );
    if (letter != null && mounted) await _open(letter);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final words = widget.words;
    final meta = mapOf(widget.first['meta']);
    final summary = mapOf(meta['summary']);
    final every = widget.desk.every;

    if (every ? !anyHas(meta) : summary['total'] == 0) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: widget.view.isEmpty
            ? StateBlock(
                state: LoadState.empty,
                title: widget.desk.fromOutside ? null : strings('legal.letter.emptyTitle'),
                body: strings(
                  widget.desk.fromOutside ? 'legal.portal.assigned.none' : 'legal.letter.emptyBody',
                ),
              )
            : StateBlock(state: LoadState.empty, body: strings('legal.view.nothing')),
      );
    }

    String view(String name) => strings('legal.letter.view.$name', {'n': words.soon});
    String since(String key, String day) => '${strings('legal.letter.$key')} ${formats.date(day)}';

    return SearchedList(
      named: 'legal.letter',
      first: widget.first,
      ask: (filters, page) => widget.desk.papers.letters({...widget.view, ...filters}, page: page),
      parts: [
        if (!every)
          for (final (name, count, tone) in _counts)
            // What stands on lime is counted there.
            if (name != 'open_day' || !widget.desk.mayFile)
              (view: name, count: summary[count], tone: tone),
      ],
      lead: (context, show) => _lead(context, meta, view, show),
      // What each figure asks for. The server counts the same letters.
      views: {
        'unanswered': const {'unanswered': '1'},
        'overdue': const {'deadline': 'overdue'},
        'due_soon': {'deadline': 'due', 'due_within_days': '${words.soon}'},
        'open_day': const {'deadline_open': '1'},
        'replies': const {'in_preparation': '1'},
      },
      viewName: view,
      filters: [
        FormAsk.choice('classification', strings('legal.letter.kind'), words.kinds(strings)),
        FormAsk.choice(
          'authority_id',
          strings('legal.letter.form.authority'),
          PaperWords.named(strings, words.papers.authorities),
        ),
        FormAsk.choice('severity', strings('legal.letter.severity'), words.severities(strings)),
        FormAsk.choice('state', strings('legal.letter.column.state'), words.states(strings)),
        FormAsk.choice(
          'direction',
          strings('legal.letter.direction.label'),
          words.directions(strings),
        ),
        FormAsk.day('due_from', strings('legal.letter.dueFrom')),
        FormAsk.day('due_to', strings('legal.letter.dueTo')),
      ],
      // What only a figure asks for is named as the figure is.
      said: (name, value) => switch (name) {
        'classification' => words.kind(strings, value),
        'authority_id' => nameOf(strings, words.papers.authority(value)),
        'severity' => words.severity(strings, value),
        'state' => words.state(strings, value),
        'direction' => strings('legal.letter.direction.$value'),
        'due_from' => since('dueFrom', value),
        'due_to' => since('dueTo', value),
        'deadline' => view(value == 'overdue' ? 'overdue' : 'due_soon'),
        'unanswered' => view('unanswered'),
        'deadline_open' => view('open_day'),
        'in_preparation' => view('replies'),
        _ => null,
      },
      together: const {'deadline': 'due_within_days'},
      row: (row, _) => LetterRow(
        row,
        words: words,
        company: widget.desk.whose(strings, row),
        onTap: row['withheld'] == true ? null : () => _open(row),
      ),
      notes: (meta, rows) => [
        if (meta['parties_visible'] == false && rows.any((row) => row['masked'] == true))
          strings('legal.letter.subjectsWithheldWhy'),
        ...leftOut(strings, 'legal.letter', meta),
      ],
    );
  }

  /// The letter to answer next, by the day somebody confirmed for it, on the days of the other answers; and gripping
  /// into it what keeps the rest from being counted: the letters whose day nobody has settled.
  List<Widget> _lead(
    BuildContext context,
    Json meta,
    String Function(String) view,
    ValueChanged<String> show,
  ) {
    final summary = mapOf(meta['summary']);
    final next = mapOrNull(meta['next_to_answer']);
    final every = widget.desk.every;
    final open = every ? 0 : countIn(summary['deadline_not_settled']);
    final first = [
      for (final row in rowsOf(widget.first['data']))
        if (row['withheld'] != true && !isSettled(row) && _waitsForItsDay(row)) row,
    ].firstOrNull;
    final grips = open > 0 && widget.desk.mayFile;

    Widget above([Cuts? grip]) => Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [..._next(context, meta, next), if (grip != null) AboveGrip(grip)],
        ),
      ),
    );

    Widget below([Cuts? grip]) => Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(view('open_day'))),
            Text(formatsOf(context).count(open), style: FigureSize.high.style(context)),
            if (first != null)
              EntryRow(
                name: isolated(
                  subjectOf(Strings.of(context), first) ??
                      Strings.of(context)('legal.letter.subjectWithheld'),
                ),
                about: answerBy(
                  Strings.of(context),
                  mapOf(first['deadline']),
                  soon: widget.words.soon,
                ).text,
                goesOn: true,
                onTap: () => _open(first),
              ),
            Act(
              Strings.of(context)('legal.letter.showThese'),
              kind: ActKind.main,
              isWide: true,
              onPressed: () => show('open_day'),
            ),
          ],
        ),
      ),
    );

    return [
      if (!grips)
        above()
      else if (Gripping.isFor(context))
        Gripping(above: above, below: below)
      else ...[
        above(),
        below(),
      ],
      if (every)
        EachCompany(
          meta,
          desk: widget.desk,
          figures: [
            for (final (name, count, tone) in _counts)
              (label: view(name), count: (counts) => counts[count], tone: tone),
          ],
          rank: Rank.usual,
          without: Strings.of(context)('legal.letter.without'),
          drawn: (counts) => _Waiting(counts, view: view),
        ),
    ];
  }

  static bool _waitsForItsDay(Json letter) => const {
    'unconfirmed',
    'not_counted',
    'not_read',
    'none_found',
  }.contains(mapOf(letter['deadline'])['position']);

  /// How long there is to answer the next letter, and which one it is. Where no letter has a day, how many wait, and
  /// that nobody has settled their days: over several companies without a number, for each has its own beneath.
  List<Widget> _next(BuildContext context, Json meta, Json? next) {
    final strings = Strings.of(context);
    final every = widget.desk.every;
    final days = daysTo(mapOf(next?['deadline'])['days_remaining']);
    String w(String key, [Map<String, Object?>? args]) => strings('legal.letter.$key', args);
    Widget said(String words) => ProseText(words, style: context.type.titleMedium);

    if (next == null || days == null) {
      final waiting = countIn(mapOf(meta['summary'])['unanswered']);
      final waits = every ? anyHas(meta, 'unanswered') : waiting > 0;

      return [
        Headline(w('lead.waiting')),
        if (!every && waits)
          Text(formatsOf(context).count(waiting), style: FigureSize.lead.style(context)),
        said(w(waits ? 'lead.noDay' : 'lead.nothing')),
      ];
    }

    return [
      Headline(w(days < 0 ? 'lead.late' : 'lead.left')),
      Text(
        formatsOf(context).count(days.abs()),
        style: FigureSize.lead
            .style(context)
            .copyWith(color: days < 0 ? context.hues.coral.lit : null),
      ),
      EntryRow(
        name: isolated(subjectOf(strings, next) ?? w('subjectWithheld')),
        about: [
          if (every) companyOf(strings, next),
          together(strings, [
            if (nameOf(strings, next['authority']) case final authority?) named(authority),
            amidLine(
              w('deadline.by', {
                'date': isolated(formatsOf(context).date('${mapOf(next['deadline'])['on']}')),
              }),
            ),
          ]),
        ].join('\n'),
        state: next['severity'] == null
            ? null
            : severityMark(strings, widget.words, next['severity']),
        goesOn: true,
        onTap: () => _open(next),
      ),
      if (_answers(context) case final each when each.length > 1) _days(context, each),
    ];
  }

  /// The letters of the first page that have a day and wait for an answer.
  List<DueDay> _answers(BuildContext context) {
    final strings = Strings.of(context);

    return [
      for (final row in rowsOf(widget.first['data']))
        if (row['withheld'] != true && !isSettled(row))
          if (daysTo(mapOf(row['deadline'])['days_remaining']) case final days?)
            DueDay(
              isolated(subjectOf(strings, row) ?? strings('legal.letter.subjectWithheld')),
              days,
              says: answerBy(strings, mapOf(row['deadline']), soon: widget.words.soon).text,
            ),
    ];
  }

  Widget _days(BuildContext context, List<DueDay> each) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final now = DateTime.now();
    String on(int days) => formats.date(now.add(Duration(days: days)).toIso8601String());

    return DueDays(
      each,
      says: strings('legal.letter.deadline.title'),
      today: strings('legal.shared.today'),
      starts: on,
      ends: on,
      leads: false,
    );
  }
}

/// The letters nobody has answered, a dot each: late, due soon, with more time, and as rings those whose day nobody
/// has settled.
class _Waiting extends StatelessWidget {
  const _Waiting(this.counts, {required this.view});

  final Json counts;
  final String Function(String view) view;

  @override
  Widget build(BuildContext context) {
    int of(String name) => countIn(counts[name]);
    final (late, soon, open) = (of('overdue'), of('due_soon'), of('deadline_not_settled'));
    final all = of('unanswered');

    return CountDots(
      [
        (view('overdue'), late, (hues) => hues.coral),
        (view('due_soon'), soon, (hues) => hues.amber),
        (view('open_day'), open, (hues) => hues.amber),
        (view('unanswered'), math.max(0, all - late - soon - open), (hues) => hues.teal),
      ],
      unsure: const {2},
      says: '${view('unanswered')}: ${formatsOf(context).count(all)}',
    );
  }
}

/// Which mailbox each company allowed to be read, and that none is being read yet.
class _Mailboxes extends StatefulWidget {
  const _Mailboxes(this.desk);

  final Desk desk;

  @override
  State<_Mailboxes> createState() => _MailboxesState();
}

class _MailboxesState extends State<_Mailboxes> {
  final _list = GlobalKey<AsyncSectionState<Json>>();

  Desk get desk => widget.desk;

  /// The page behind is not about mailboxes, so only this part of it is read again.
  Future<void> _again(Object _) async => _list.currentState?.refresh();

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: _list,
    load: desk.papers.mailboxes,
    rows: 2,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final theme = Theme.of(context);
      final rows = rowsOf(answer['data']);
      final meta = mapOf(answer['meta']);
      final may = meta['may_authorise'] == true;
      String w(String key, [Map<String, Object?>? args]) =>
          strings('legal.letter.mailbox.$key', args);
      String day(Object? value) => formatsOf(context).date('${value ?? ''}');

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (inLanguage(strings, meta['note'], meta['note_ar']) case final note?)
            ProseText(note, style: theme.textTheme.bodyMedium),
          if (rows.isEmpty) ProseText(w('none'), style: theme.textTheme.bodyMedium),
          for (final row in rows)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                Text(named(row['company']), style: theme.textTheme.labelLarge),
                if (row['masked'] != true)
                  Text(named(row['address']), style: theme.textTheme.bodyMedium),
                ProseText(
                  row['withdrawn_at'] != null
                      ? w('withdrawn', {'when': day(row['withdrawn_at'])})
                      : w('waiting', {
                          'who': named(row['authorised_by']),
                          'when': day(row['authorised_at']),
                        }),
                  style: theme.textTheme.bodySmall,
                ),
                if (may && row['withdrawn_at'] == null)
                  ActRow([
                    RecordAct(
                      w('withdraw'),
                      () => desk.papers.withdrawMailbox(idOf(row['id'])),
                      quiet: true,
                    ),
                  ], done: _again),
              ],
            ),
          if (may)
            ActRow([
              RecordAct.asking(
                w('authorise'),
                () => FormSheet(
                  title: w('authorise'),
                  body: w('body'),
                  action: w('save'),
                  asks: (_) => [
                    FormAsk.choice('company_id', w('company'), [
                      for (final company in desk.auth.user?.companies ?? const [])
                        ('${company.id}', named(company.name), null),
                    ], required: true),
                    FormAsk.words('address', w('address'), required: true),
                  ],
                  send: (answers) => desk.papers.authoriseMailbox({
                    'company_id': int.parse('${answers['company_id']}'),
                    'address': '${answers['address']}'.trim(),
                  }),
                ),
              ),
            ], done: _again),
        ],
      );
    },
  );
}
