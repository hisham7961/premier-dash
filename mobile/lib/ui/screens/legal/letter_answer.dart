/// Our own letter: where it stands, its words in either language with what each statement rests on,
/// and who approved exactly those words.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'approval_sheet.dart';
import 'letter_acts.dart';
import 'letter_parts.dart';
import 'letter_writing.dart';
import 'paper_pieces.dart';

/// Where our letter stands, and the day the authority is waiting for it.
///
/// What has happened to it is what somebody recorded and showed. Approval is not sending, and the
/// page says which of the two has been done.
class LetterStanding extends LetterPart {
  const LetterStanding(super.open, {super.key});

  /// Approved once, and changed or run out since: whoever reads only this must not send it.
  bool get _held {
    final approval = mapOrNull(letter['approval']);

    return letter['state'] == 'approved' &&
        approval != null &&
        (approval['covers_this_letter'] != true || approval['has_lapsed'] == true);
  }

  String? _why(BuildContext context) {
    final approval = mapOrNull(letter['approval']);

    switch (letter['state']) {
      case 'internal_draft':
        return approval?['status'] == 'pending' && approval?['covers_this_letter'] == true
            ? w(context, 'approval.waiting', {
                'who': named(approval!['requested_by']),
                'when': moment(context, approval['requested_at']),
              })
            : w(context, 'send.needsApproval');
      case 'approved':
        return w(context, _held ? 'send.hold' : 'send.body');
    }

    final last = rowsOf(letter['timeline'])
        .where(
          (event) =>
              event['kind'] == 'moved' &&
              event['correspondence_id'] == letter['id'] &&
              event['to'] == letter['state'],
        )
        .lastOrNull;

    return last == null
        ? null
        : w(context, 'recorded', {'who': named(last['by']), 'when': moment(context, last['at'])});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final next = mapOrNull(letter['next_deadline']);
    final waiting = next?['correspondence_id'] == letter['id']
        ? null
        : mapOrNull(next?['deadline']);
    final theirs = rowsOf(letter['letters'])
        .where((other) => other['id'] == letter['replies_to_id'])
        .firstOrNull;

    return LeadFigure(
      label: w(context, 'stands'),
      statement: open.words.state(strings, letter['state']),
      answer: [
        if (_why(context) case final why?)
          SaidText((text: why, tone: _held ? Urgency.warning : null)),
      ],
      scope: [
        if (waiting?['on'] != null)
          Wrap(
            spacing: 12,
            runSpacing: 2,
            children: [
              ProseText(
                w(context, 'deadline.by', {'date': day(context, waiting!['on'])}),
                style: theme.textTheme.bodyMedium,
              ),
              SaidText(answerBy(strings, waiting, soon: open.words.soon)),
            ],
          ),
        if (theirs != null) ...[
          Text(w(context, 'answers'), style: theme.textTheme.bodySmall),
          LinkText(
            named(
              subjectOf(strings, {...theirs, 'masked': open.masked}) ??
                  w(context, 'subjectWithheld'),
            ),
            onTap: () => open.openLetter(context, idOf(theirs['id'])),
          ),
        ],
      ],
    );
  }
}

/// Our answer: its words in either language, what each statement rests on, and its earlier versions.
///
/// Every save is a version of its own. An older one is read here and never edited.
class LetterReply extends StatefulWidget {
  const LetterReply(this.open, {super.key});

  final OpenLetter open;

  @override
  State<LetterReply> createState() => _LetterReplyState();
}

class _LetterReplyState extends State<LetterReply> {
  /// The language of the letter being read, which starts as the reader's and need not stay it.
  String? _language;
  int? _older;

  OpenLetter get open => widget.open;
  Json get letter => open.letter;
  Json? get latest => mapOrNull(letter['draft']);

  @override
  void didUpdateWidget(LetterReply old) {
    super.didUpdateWidget(old);
    // A version saved meanwhile is the one to read next.
    if (mapOrNull(old.open.letter['draft'])?['version'] != latest?['version']) _older = null;
  }

  String _w(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('legal.letter.$key', args);

  String _name(Json version) => _w('reply.version', {
    'n': formatsOf(context).count(version['version'] as num?),
    'who': version['by_the_officer'] == true
        ? Strings.of(context)('legal.officer.mark.itself')
        : named(version['author']),
    'when': formatsOf(context).date('${version['authored_at'] ?? ''}'),
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final draft = latest;
    final masked = draft?['masked'] == true;
    // Offered here only where it is not what the foot of the page already offers.
    final step = nextStep(letter, mayFile: open.mayFile);
    final writable =
        open.mayFile && letter['state'] == 'internal_draft' && step != LetterStep.write;
    // An approved letter that still stands may be taken back to change its words.
    final revisable = open.mayFile && letter['state'] == 'approved' && step != LetterStep.revise;
    final language = _language ?? (strings.isArabic ? 'ar' : 'en');
    final older = _older;
    final versions = rowsOf(draft?['versions']).skip(1).toList();

    return Panel(
      title: _w(letter['replies_to_id'] == null ? 'reply.titleOwn' : 'reply.title'),
      note: letter['state'] == 'internal_draft' ? _w('reply.notAdvice') : null,
      rows: [
        if (draft == null || masked)
          PanelRow(
            children: [
              ProseText(
                _w(
                  masked
                      ? 'reply.withheld'
                      : letter['legal_document_id'] != null
                      ? 'approval.noWords'
                      : 'reply.empty',
                ),
                style: theme.textTheme.bodyMedium,
              ),
            ],
          )
        else
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 14,
              children: [
                SegmentedButton<String>(
                  segments: [
                    ButtonSegment(value: 'ar', label: Text(_w('reply.arabic'))),
                    ButtonSegment(value: 'en', label: Text(_w('reply.english'))),
                  ],
                  selected: {language},
                  showSelectedIcon: false,
                  onSelectionChanged: (chosen) => setState(() => _language = chosen.first),
                ),
                if (older == null)
                  _version(draft, language)
                else ...[
                  NoteBox(
                    tone: Urgency.info,
                    title: _w('reply.readOnly', {
                      'n': formatsOf(context).count(older),
                      'latest': formatsOf(context).count(draft['version'] as num?),
                    }),
                    action: LinkText(
                      _w('reply.latest'),
                      onTap: () => setState(() => _older = null),
                    ),
                  ),
                  AsyncSection<Json>(
                    key: ValueKey(older),
                    rows: 4,
                    load: () => open.desk.papers.draft(open.id, older),
                    builder: (context, version) => _version(version, language),
                  ),
                ],
              ],
            ),
          ),
        _enclosures(strings),
        if (versions.isNotEmpty && !masked)
          FoldedPart(
            title: _w('reply.older'),
            children: [
              for (final version in versions)
                FigureRow(
                  start: ProseText(_name(version), style: theme.textTheme.bodyMedium),
                  end: version['version'] == older
                      ? const SizedBox.shrink()
                      : LinkText(
                          _w('reply.loadOlder'),
                          onTap: () => setState(() => _older = (version['version'] as num).toInt()),
                        ),
                ),
            ],
          ),
      ],
      foot: writable
          ? ActRow([RecordAct(_w('write.open'), () => writeAnswer(context, open))])
          : revisable
          ? ActRow([
              RecordAct.asking(
                _w('reply.revise'),
                () => reviseSheet(strings, open.desk, letter),
                quiet: true,
              ),
            ])
          : null,
    );
  }

  /// One version: whose it is, what is still open in it, and its words.
  Widget _version(Json version, String language) {
    final strings = Strings.of(context);
    final gaps = (version['gaps'] as num?)?.toInt() ?? 0;
    final unsupported = (version['unsupported'] as num?)?.toInt() ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        ProseText(_name(version), style: Theme.of(context).textTheme.bodySmall),
        if (gaps > 0)
          SaidText((text: strings.plural('legal.letter.reply.gaps', gaps), tone: Urgency.warning)),
        if (unsupported > 0)
          SaidText((
            text: strings.plural('legal.letter.reply.unsupported', unsupported),
            tone: Urgency.warning,
          )),
        if (gaps == 0 && unsupported == 0)
          ProseText(_w('reply.sound'), style: Theme.of(context).textTheme.bodySmall),
        for (final paragraph in rowsOf(version['paragraphs']))
          Padding(
            padding: const EdgeInsets.only(top: 14),
            child: _Paragraph(paragraph, open: open, language: language),
          ),
      ],
    );
  }

  Widget _enclosures(Strings strings) {
    final theme = Theme.of(context);
    final enclosed = rowsOf(letter['enclosures']);

    return PanelRow(
      children: [
        Text(_w('approval.enclosures'), style: theme.textTheme.labelLarge),
        if (enclosed.isEmpty)
          ProseText(_w('approval.noEnclosures'), style: theme.textTheme.bodyMedium),
        for (final paper in enclosed)
          LinkText(
            _w('approval.enclosureNamed', {
              'title': named(titleOf(strings, paper) ?? strings('legal.document.nameWithheld')),
              'version': formatsOf(context).count(paper['version'] as num?),
            }),
            onTap: () => open.openPaper(context, paper['id']),
          ),
        // In a letter about a report of harm, every enclosure is searched for what may not go out.
        if (letter['enclosures_not_read'] case final int unread when unread > 0)
          SaidText((
            text: strings.plural('legal.letter.approval.enclosuresNotRead', unread),
            tone: Urgency.warning,
          )),
      ],
    );
  }
}

/// One paragraph as it would be sent, and under it what it rests on or why it rests on nothing.
class _Paragraph extends StatelessWidget {
  const _Paragraph(this.paragraph, {required this.open, required this.language});

  final Json paragraph;
  final OpenLetter open;
  final String language;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    if (paragraph['kind'] == 'gap') {
      return NoteBox(
        tone: Urgency.warning,
        lines: [gapText(strings, mapOrNull(paragraph['about']))],
      );
    }

    final own = paragraph[language == 'ar' ? 'text_ar' : 'text'];
    final said = '${own ?? paragraph['text'] ?? paragraph['text_ar'] ?? ''}';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        Text(said, textDirection: directionOf(said), style: theme.textTheme.bodyLarge),
        if (own == null)
          ProseText(strings('legal.letter.reply.otherLanguage'), style: theme.textTheme.bodySmall),
        if (paragraph['supported'] == false)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StatusChip(strings('legal.letter.reply.unsupportedMark'), tone: colors.warning),
          ),
        for (final reason in rowsOf(paragraph['unsupported_because']))
          ProseText(
            strings('legal.letter.reply.why.${reason['why']}', {
              'figures': formatsOf(context)
                  .list([for (final figure in listOf(reason['figures'])) named(figure)]),
            }),
            style: theme.textTheme.bodySmall,
          ),
        for (final source in rowsOf(paragraph['rests_on'])) SourceRow(source, open: open),
      ],
    );
  }
}

/// What one statement rests on: a paper and its words, a rule, or the letter being answered.
class SourceRow extends StatelessWidget {
  const SourceRow(this.source, {super.key, required this.open, this.onRemove});

  final Json source;
  final OpenLetter open;

  /// Null where the letter is read and not written.
  final VoidCallback? onRemove;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name = sourceName(strings, source);
    final opens = source['document_id'] != null && source['withheld'] != true;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (opens)
          LinkText(name, onTap: () => open.openPaper(context, source['document_id']))
        else
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 4),
            child: ProseText(name, style: Theme.of(context).textTheme.bodyMedium),
          ),
        if (source['quote'] case final String quote when quote.isNotEmpty)
          QuoteText(
            quote,
            place: placeOf(strings, {'cited_page': source['page'], 'cited_line': source['line']}),
          ),
        if (onRemove case final remove?)
          LinkText(strings('legal.letter.write.removeSource'), onTap: remove),
      ],
    );
  }
}

/// Who was asked to approve our letter, what they decided, and whether that still covers it.
///
/// An approval holds for exact words and exact enclosures. Changing either leaves it standing for
/// something else, and the page says so instead of showing "approved".
class LetterApproval extends LetterPart {
  const LetterApproval(super.open, {super.key});

  static const _said = {
    'pending': 'waiting',
    'approved': 'approved',
    'rejected': 'refused',
    'withdrawn': 'withdrawn',
    'superseded': 'superseded',
  };

  /// What is true of an approval that was given: used, run out, or good until a moment.
  String? _standing(BuildContext context, Json approval) {
    if (approval['status'] != 'approved') return null;
    if (approval['consumed_at'] != null) {
      return w(context, 'approval.spent', {'when': moment(context, approval['consumed_at'])});
    }
    if (approval['expires_at'] == null) return null;

    return w(context, approval['has_lapsed'] == true ? 'approval.lapsed' : 'approval.until', {
      'when': moment(context, approval['expires_at']),
    });
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final approval = mapOrNull(letter['approval']);
    final title = w(context, 'approval.title');
    if (approval == null) return Panel(title: title, note: w(context, 'approval.none'));

    final status = '${approval['status']}';
    final waits = status == 'pending';
    // One that was used covered the letter as it left. Only one still to be used can stop
    // covering it.
    final strayed =
        const {'pending', 'approved'}.contains(status) &&
        approval['consumed_at'] == null &&
        approval['covers_this_letter'] != true;

    return Panel(
      title: title,
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: ApprovalChip(status, strayed: strayed),
            ),
            ProseText(
              w(context, 'approval.${_said[status]}', {
                'who': named(approval[waits ? 'requested_by' : 'decided_by']),
                'when': moment(context, approval[waits ? 'requested_at' : 'decided_at']),
              }),
              style: theme.textTheme.bodyMedium,
            ),
            if (strayed)
              SaidText((text: w(context, 'approval.changed'), tone: Urgency.warning))
            else if (_standing(context, approval) case final standing?)
              ProseText(standing, style: theme.textTheme.bodyMedium),
            if (!open.masked)
              for (final (label, note) in [
                ('approval.note1', approval['request_note']),
                ('approval.said', approval['decision_note']),
              ])
                if (note != null)
                  ProseText(
                    '${w(context, label)}: ${named(note)}',
                    style: theme.textTheme.bodyMedium,
                  ),
          ],
        ),
      ],
      foot: ActRow([
        RecordAct.asking(
          w(context, 'approval.read'),
          () => approvalOf(open, approval),
          quiet: true,
        ),
      ]),
    );
  }
}

/// The request as it was put to whoever decides it, to read or to decide.
Widget approvalOf(OpenLetter open, Json approval) => ApprovalSheet(
  auth: open.desk.auth,
  filters: open.desk.filters,
  desk: open.desk,
  id: idOf(approval['id']),
);
