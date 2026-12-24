/// The letters of one legal entity, or of every one the reader may open: which of them has to be
/// answered next, how many are waiting, and the list to find one in.
///
/// Each figure opens exactly the letters it counted. Nothing arrives here by itself: a letter is
/// recorded by a person, and the page says so where it speaks of mailboxes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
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
      lead: [
        _lead(meta, mapOrNull(meta['next_to_answer'])),
        if (every)
          EachCompany(
            meta,
            desk: widget.desk,
            figures: [
              for (final (name, count, tone) in _counts)
                (label: view(name), count: (counts) => counts[count], tone: tone),
            ],
          ),
      ],
      // What each figure asks for. The server counts the same letters.
      views: {
        'unanswered': const {'unanswered': '1'},
        'overdue': const {'deadline': 'overdue'},
        'due_soon': {'deadline': 'due', 'due_within_days': '${words.soon}'},
        'open_day': const {'deadline_open': '1'},
        'replies': const {'in_preparation': '1'},
      },
      viewName: view,
      figures: [
        if (!every)
          for (final (name, count, tone) in _counts)
            (view: name, count: summary[count], tone: tone),
      ],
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
      row: (row) => LetterRow(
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

  /// The letter to answer next, by the day somebody confirmed for it. Where no letter has one, how
  /// many are waiting, and that nobody has settled their days. Over several companies that is said
  /// without a number, because each has its own beneath.
  Widget _lead(Json meta, Json? next) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final every = widget.desk.every;
    final days = daysTo(mapOf(next?['deadline'])['days_remaining']);
    String w(String key, [Map<String, Object?>? args]) => strings('legal.letter.$key', args);

    if ((next == null || days == null) && every) {
      return LeadFigure(
        label: w('lead.waiting'),
        statement: w(anyHas(meta, 'unanswered') ? 'lead.noDay' : 'lead.nothing'),
      );
    }
    if (next == null || days == null) {
      final waiting = (mapOf(meta['summary'])['unanswered'] as num?)?.toInt() ?? 0;

      return LeadFigure(
        label: w('lead.waiting'),
        metric: counted(waiting),
        kind: MetricKind.count,
        statement: waiting == 0 ? w('lead.nothing') : null,
        answer: [if (waiting > 0) ProseText(w('lead.noDay'), style: theme.textTheme.bodyMedium)],
      );
    }

    return LeadFigure(
      label: w(days < 0 ? 'lead.late' : 'lead.left'),
      metric: counted(days.abs()),
      kind: MetricKind.count,
      answer: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            LinkText(
              named(subjectOf(strings, next) ?? w('subjectWithheld')),
              onTap: () => _open(next),
            ),
            if (every) WhoseLine(companyOf(strings, next)),
            if (nameOf(strings, next['authority']) case final authority?)
              Text(named(authority), style: theme.textTheme.bodyMedium),
            Wrap(
              spacing: 12,
              runSpacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                ProseText(
                  w('deadline.by', {
                    'date': formatsOf(context).date('${mapOf(next['deadline'])['on']}'),
                  }),
                  style: theme.textTheme.bodyMedium,
                ),
                if (next['severity'] != null) SeverityChip(next['severity'], words: widget.words),
              ],
            ),
          ],
        ),
      ],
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
