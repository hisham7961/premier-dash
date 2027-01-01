/// One finding: the record it is about, what the books say about it, what to do in the source
/// system, and what has been done.
///
/// Nothing here says the record is wrong. Somebody who knows it can say why it is right, or ask for
/// it to be put right where it was written.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show calledApart;
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import 'audit_pieces.dart';

class AuditFindingScreen extends StatelessWidget {
  const AuditFindingScreen({super.key, required this.books, required this.id, this.onChanged});

  final AuditBooks books;
  final int id;

  /// What the page before this one says about the finding is no longer so.
  final VoidCallback? onChanged;

  @override
  Widget build(BuildContext context) => AuditRecordPage(
    title: Strings.of(context)('legal.audit.finding.one'),
    kind: 'finding',
    rows: 8,
    load: () => books.calls.finding(id),
    builder: (context, answer) => _Finding(
      books: books,
      finding: mapOf(answer['data']),
      meta: mapOf(answer['meta']),
      onChanged: onChanged,
    ),
  );
}

class _Finding extends StatefulWidget {
  const _Finding({
    required this.books,
    required this.finding,
    required this.meta,
    required this.onChanged,
  });

  final AuditBooks books;
  final AuditRow finding;
  final Map<String, dynamic> meta;
  final VoidCallback? onChanged;

  @override
  State<_Finding> createState() => _FindingState();
}

class _FindingState extends State<_Finding> with Acts {
  AuditRow get _finding => widget.finding;
  int get _id => countOf(_finding['id']);

  void _done(String words) {
    if (!mounted) return;
    sayDone(context, Strings.of(context)('legal.audit.finding.$words'));
    askAgain(context);
    widget.onChanged?.call();
  }

  Future<void> _ask() async {
    final asked = await showAct(
      context,
      CorrectionSheet(
        about: wordsOf(Strings.of(context), _finding, 'title'),
        people: _finding['may_be_asked'] is List ? rowsOf(_finding['may_be_asked']) : null,
        ask: (payload) => widget.books.calls.askToPutRight(_id, payload),
      ),
    );
    if (asked) _done('asked');
  }

  Future<void> _explain() async {
    final said = await showAct(
      context,
      _ExplainSheet(explain: (words) => widget.books.calls.explain(_id, words)),
    );
    if (said) _done('explained');
  }

  Future<void> _takeBack() async {
    if (await act(() => widget.books.calls.takeBackExplanation(_id))) _done('takenBack');
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final state = '${_finding['state']}';
    final note = wordsOf(strings, _finding, 'note');
    final values = rowsOf(mapOf(_finding['evidence'])['values']);
    final requests = rowsOf(_finding['requests']);
    final explanation = mapOrNull(_finding['explanation']);
    final mayAct = mapOf(widget.meta['may'])['act'] == true && state != 'gone';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(wordsOf(strings, _finding, 'title') ?? '', style: theme.textTheme.bodyMedium),
            const SizedBox(height: 4),
            ProseText(
              note ?? isolated(recordName(formatsOf(context), _finding) ?? '—'),
              style: theme.textTheme.headlineSmall,
            ),
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              runSpacing: 6,
              children: [
                SeverityChip(_finding['severity']),
                StatusChip(
                  strings('legal.audit.state.$state'),
                  tone: state == 'open' ? colors.brand : colors.muted,
                ),
                if (_finding['new'] == true)
                  StatusChip(strings('legal.audit.state.new'), tone: colors.brand),
              ],
            ),
          ],
        ),
        SectionCard(
          padding: const EdgeInsets.fromLTRB(16, 9, 16, 9),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: _facts(context, strings),
          ),
        ),
        const AuditStanding(),
        if (values.isNotEmpty)
          SectionCard(
            title: strings('legal.audit.finding.compared'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final value in values) _value(strings, value)],
            ),
          ),
        SectionCard(
          title: strings('legal.audit.finding.toDo'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              ProseText(
                wordsOf(strings, _finding, 'remediation') ?? '',
                style: theme.textTheme.bodyLarge,
              ),
              if (refusals.isNotEmpty) ...[const SizedBox(height: 12), RefusalNote(refusals)],
              if (mayAct) ...[
                const SizedBox(height: 14),
                Wrap(
                  spacing: 10,
                  runSpacing: 8,
                  children: [
                    AuditButton(
                      strings('legal.audit.finding.ask'),
                      primary: true,
                      onPressed: busy ? null : _ask,
                    ),
                    if (state == 'open')
                      AuditButton(
                        strings('legal.audit.finding.explain'),
                        onPressed: busy ? null : _explain,
                      )
                    else
                      AuditButton(
                        strings('legal.audit.finding.takeBack'),
                        onPressed: busy ? null : _takeBack,
                      ),
                  ],
                ),
              ],
            ],
          ),
        ),
        if (explanation != null)
          SectionCard(
            title: strings('legal.audit.finding.explanation'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 2,
              children: [
                Text(
                  explanation['withheld'] == true
                      ? strings('legal.audit.finding.wordsWithheld')
                      : isolated('${explanation['words'] ?? ''}'),
                  style: theme.textTheme.bodyLarge?.copyWith(
                    color: explanation['withheld'] == true ? colors.muted : null,
                  ),
                ),
                SaidBy(explanation['by'], explanation['at']),
                if (explanation['stands'] != true)
                  Text(
                    strings('legal.audit.finding.standsNoMore'),
                    style: theme.textTheme.bodySmall,
                  ),
              ],
            ),
          ),
        if (requests.isNotEmpty)
          RequestList(requests, books: widget.books, onFinished: () => _done('finished')),
        AuditNotes([
          AuditNote(
            title: strings('legal.audit.finding.how'),
            children: paragraphs(context, [
              wordsOf(strings, _finding, 'method'),
              wordsOf(strings, widget.meta, 'not_an_audit_opinion'),
              wordsOf(strings, widget.meta, 'source_is_read_only'),
            ]),
          ),
        ]),
      ],
    );
  }

  List<Widget> _facts(BuildContext context, Strings strings) {
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final company = mapOf(_finding['company']);
    final other = mapOrNull(_finding['other_company']);
    final party = mapOrNull(_finding['party']);
    final months = listOf(_finding['affected_periods']);
    final gone = _finding['gone_at'];

    String date(Object? value) => formats.date('$value');

    return [
      // A month is named under what it concerns, and some findings are about no record at all.
      if (recordName(formats, _finding) case final name? when _finding['kind'] != 'month')
        AuditFact(
          strings('legal.audit.finding.record'),
          child: RecordLink(
            auth: widget.books.auth,
            filters: widget.books.filters,
            reference: name,
            link: mapOrNull(_finding['link']),
            companyId: countOf(company['id']),
          ),
        ),
      if (_finding['date'] != null)
        AuditFact(strings('legal.audit.finding.date'), value: date(_finding['date'])),
      if (_finding['amount'] != null)
        AuditFact(
          strings('legal.audit.finding.amount'),
          child: MoneyText(
            _finding['amount'],
            currency: _finding['currency'] as String?,
            decimals: moneyDecimals([_finding['currency_decimals']]),
            style: theme.textTheme.titleMedium,
          ),
        ),
      if (party != null)
        AuditFact(
          strings('legal.audit.finding.party'),
          value: party['withheld'] == true
              ? strings('legal.audit.finding.partyWithheld')
              : party['name'] == null
              ? strings('legal.audit.finding.partyUnknown')
              : isolated('${party['name']}'),
          quiet: party['name'] == null,
        ),
      AuditFact(strings('legal.audit.company'), value: isolated('${company['name'] ?? '—'}')),
      if (other != null)
        AuditFact(strings('legal.audit.otherCompany'), value: isolated('${other['name'] ?? '—'}')),
      if (months.isNotEmpty)
        AuditFact(
          strings('legal.audit.finding.months'),
          value: monthsLabel(strings, formats, [for (final month in months) '$month']),
        ),
      AuditFact(strings('legal.audit.finding.firstFound'), value: date(_finding['first_seen_at'])),
      if (_finding['reopened_at'] != null)
        AuditFact(strings('legal.audit.finding.foundAgain'), value: date(_finding['reopened_at'])),
      AuditFact(
        strings('legal.audit.finding.${gone == null ? 'lastFound' : 'goneSince'}'),
        value: date(gone ?? _finding['last_seen_at']),
      ),
      AuditFact(
        strings('legal.audit.finding.confidence'),
        value: strings('legal.audit.confidence.${_finding['confidence']}'),
      ),
    ];
  }

  Widget _value(Strings strings, AuditRow value) => value['withheld'] == true
      ? AuditFact(
          wordsOf(strings, value, 'label') ?? '',
          value: strings('legal.audit.finding.withheld'),
          quiet: true,
        )
      : AuditFact(
          wordsOf(strings, value, 'label') ?? '',
          child: FactValue(
            value: wordsOf(strings, value, 'value'),
            kind: '${value['kind']}',
            currency: value['currency'] as String?,
            decimals: value['currency_decimals'],
            style: Theme.of(context).textTheme.bodyLarge,
          ),
        );
}

/// Asking somebody to put a finding right in the source system. It becomes a task, and no more.
class CorrectionSheet extends StatefulWidget {
  const CorrectionSheet({super.key, required this.ask, this.people, this.about});

  final Future<void> Function(Map<String, dynamic> payload) ask;

  /// Who may open this finding, and so may be asked. Null where it is given to nobody in
  /// particular.
  final List<AuditRow>? people;

  /// What is to be put right, by name: its page lies under the sheet.
  final String? about;

  @override
  State<CorrectionSheet> createState() => _CorrectionSheetState();
}

class _CorrectionSheetState extends State<CorrectionSheet> with Acts {
  final _note = TextEditingController();
  int _who = 0;
  String? _by;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    final asked = await act(
      () => widget.ask({
        'note': _note.text.trim(),
        if (_who > 0) 'assign_to': _who,
        'target_on': ?_by,
      }),
    );
    if (asked && mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ActSheet(
      title: strings('legal.audit.finding.ask'),
      about: widget.about,
      follows: strings('legal.audit.finding.askBody'),
      action: strings('legal.audit.finding.ask'),
      busy: busy,
      refusals: refusals,
      onDone: _note.text.trim().isEmpty ? null : _send,
      children: [
        TextField(
          controller: _note,
          minLines: 3,
          maxLines: 6,
          textCapitalization: TextCapitalization.sentences,
          decoration: InputDecoration(
            labelText: strings('legal.audit.finding.note'),
            alignLabelWithHint: true,
          ),
          onChanged: (_) => setState(() {}),
        ),
        if (widget.people case final people?)
          ChoiceMenu<int>(
            value: _who,
            label: strings('legal.audit.finding.who'),
            choices: [
              (0, strings('legal.audit.finding.nobody')),
              for (final person in people) (countOf(person['id']), calledApart(person)),
            ],
            onChanged: (person) => setState(() => _who = person ?? 0),
          ),
        DayField(
          label: strings('legal.audit.finding.by'),
          value: _by,
          from: todayHere(),
          to: DateTime.utc(todayHere().year + 5, 12, 31),
          onChanged: (day) => setState(() => _by = day),
        ),
      ],
    );
  }
}

/// Why a record is right as it is.
class _ExplainSheet extends StatefulWidget {
  const _ExplainSheet({required this.explain});

  final Future<void> Function(String words) explain;

  @override
  State<_ExplainSheet> createState() => _ExplainSheetState();
}

class _ExplainSheetState extends State<_ExplainSheet> with Acts {
  final _words = TextEditingController();

  @override
  void dispose() {
    _words.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    if (await act(() => widget.explain(_words.text.trim())) && mounted) {
      Navigator.of(context).pop(true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ActSheet(
      title: strings('legal.audit.finding.explain'),
      body: strings('legal.audit.finding.explainBody'),
      action: strings('legal.audit.finding.explain'),
      busy: busy,
      refusals: refusals,
      onDone: _words.text.trim().isEmpty ? null : _send,
      children: [
        TextField(
          controller: _words,
          minLines: 3,
          maxLines: 6,
          textCapitalization: TextCapitalization.sentences,
          decoration: InputDecoration(
            labelText: strings('legal.audit.finding.explanation'),
            alignLabelWithHint: true,
          ),
          onChanged: (_) => setState(() {}),
        ),
      ],
    );
  }
}
