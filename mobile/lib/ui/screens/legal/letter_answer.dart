/// Our own letter: where it stands, its words in either language with what each statement rests on,
/// and who approved exactly those words.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'approval_sheet.dart';
import 'letter_acts.dart';
import 'letter_parts.dart';
import 'letter_writing.dart';
import 'paper_pieces.dart';
import '../../kit/kit.dart' hide Figure;

/// Our answer: its words in either language, what each statement rests on, and its earlier versions.
///
/// Every save is a version of its own. An older one is read here and never edited.
class LetterReply extends StatefulWidget {
  const LetterReply(this.open, {super.key, this.grip});

  final OpenLetter open;
  final Cuts? grip;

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

    return HeldPart(
      grip: widget.grip,
      title: _w(letter['replies_to_id'] == null ? 'reply.titleOwn' : 'reply.title'),
      about: letter['state'] == 'internal_draft' ? _w('reply.notAdvice') : null,
      marks: draft == null || masked || older != null || rowsOf(draft['paragraphs']).isEmpty
          ? null
          : AskedMarks([for (final one in rowsOf(draft['paragraphs'])) ?_markOf(one)]),
      children: [
        if (draft == null || masked)
          ProseText(
            _w(
              masked
                  ? 'reply.withheld'
                  : letter['legal_document_id'] != null
                  ? 'approval.noWords'
                  : 'reply.empty',
            ),
            style: context.type.bodyMedium,
          )
        else ...[
          if (older != null)
            StateLine([
              Caution(
                title: _w('reply.readOnly', {
                  'n': formatsOf(context).count(older),
                  'latest': formatsOf(context).count(draft['version'] as num?),
                }),
                news: News.calm,
              ),
            ], act: WordLink(_w('reply.latest'), onPressed: () => setState(() => _older = null))),
          Segments<String>(
            isWide: true,
            choices: [('ar', _w('reply.arabic')), ('en', _w('reply.english'))],
            chosen: language,
            onChoose: (chosen) => setState(() => _language = chosen),
          ),
          if (older == null)
            _version(draft, language)
          else
            AsyncSection<Json>(
              key: ValueKey(older),
              rows: 4,
              load: () => open.desk.papers.draft(open.id, older),
              builder: (context, version) => _version(version, language),
            ),
        ],
        if (writable)
          ActRow([RecordAct(_w('write.open'), () => writeAnswer(context, open))])
        else if (revisable)
          ActRow([
            RecordAct.asking(
              _w('reply.revise'),
              () => reviseSheet(strings, open.desk, letter),
              quiet: true,
            ),
          ]),
        _enclosures(strings),
        if (versions.isNotEmpty && !masked)
          FoldRow(
            name: _w('reply.older'),
            within: within([
              for (final version in versions)
                EntryRow(
                  name: _name(version),
                  state: version['version'] == older ? NewsMark(_w('thread.here')) : null,
                  figure: version['version'] == older
                      ? null
                      : Text(_w('reply.loadOlder'), style: EntryRow.figureStyle(context)),
                  onTap: version['version'] == older
                      ? null
                      : () => setState(() => _older = (version['version'] as num).toInt()),
                ),
            ]),
          ),
      ],
    );
  }

  /// Whether a statement rests on something. Words that state nothing have no mark.
  static Asked? _markOf(Json paragraph) => paragraph['kind'] == 'gap'
      ? Asked.missing
      : switch (paragraph['supported']) {
          true => Asked.held,
          false => Asked.short,
          _ => null,
        };

  /// One version: whose it is, what is still open in it, and its words.
  Widget _version(Json version, String language) {
    final strings = Strings.of(context);
    final gaps = (version['gaps'] as num?)?.toInt() ?? 0;
    final unsupported = (version['unsupported'] as num?)?.toInt() ?? 0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(
          _name(version),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        if (gaps > 0) NewsMark(strings.plural('legal.letter.reply.gaps', gaps), news: News.watch),
        if (unsupported > 0)
          NewsMark(strings.plural('legal.letter.reply.unsupported', unsupported), news: News.watch),
        if (gaps == 0 && unsupported == 0) NewsMark(_w('reply.sound'), news: News.good),
        for (final paragraph in rowsOf(version['paragraphs']))
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: _Paragraph(paragraph, open: open, language: language),
          ),
      ],
    );
  }

  Widget _enclosures(Strings strings) {
    final enclosed = rowsOf(letter['enclosures']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const RowLine(),
        const SizedBox(height: Space.three),
        Text(
          _w(enclosed.isEmpty ? 'approval.noEnclosures' : 'approval.enclosures'),
          style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
        ),
        for (final paper in enclosed)
          EntryRow(
            name: _w('approval.enclosureNamed', {
              'title': named(titleOf(strings, paper) ?? strings('legal.document.nameWithheld')),
              'version': formatsOf(context).count(paper['version'] as num?),
            }),
            goesOn: open.desk.intoPaper(context, paper['id']) != null,
            onTap: open.desk.intoPaper(context, paper['id']),
          ),
        // In a letter about a report of harm, every enclosure is searched for what may not go out.
        if (letter['enclosures_not_read'] case final int unread when unread > 0)
          NewsMark(
            strings.plural('legal.letter.approval.enclosuresNotRead', unread),
            news: News.watch,
          ),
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
    if (paragraph['kind'] == 'gap') return Unwritten(mapOrNull(paragraph['about']));

    final own = paragraph[language == 'ar' ? 'text_ar' : 'text'];
    final said = '${own ?? paragraph['text'] ?? paragraph['text_ar'] ?? ''}';
    final rests = rowsOf(paragraph['rests_on']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(
          said,
          textDirection: directionOf(said),
          style: context.type.bodyLarge?.copyWith(height: 1.6),
        ),
        if (own == null)
          ProseText(strings('legal.letter.reply.otherLanguage'), style: context.type.bodySmall),
        if (paragraph['supported'] == false) Unsupported(rowsOf(paragraph['unsupported_because'])),
        for (final source in rests) SourceRow(source, open: open),
      ],
    );
  }
}

/// Where words are still to be written: an empty strip of the letter that says what belongs there.
class Unwritten extends StatelessWidget {
  const Unwritten(this.about, {super.key});

  final Json? about;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.three),
    decoration: BoxDecoration(
      color: context.shades.up,
      borderRadius: BorderRadius.circular(Corner.inner),
    ),
    child: NewsMark(gapText(Strings.of(context), about), news: News.watch, size: TypeStep.one),
  );
}

/// That a statement rests on nothing that holds it, and why.
class Unsupported extends StatelessWidget {
  const Unsupported(this.reasons, {super.key});

  final List<Json> reasons;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        NewsMark(strings('legal.letter.reply.unsupportedMark'), news: News.watch),
        for (final reason in reasons)
          ProseText(
            strings('legal.letter.reply.why.${reason['why']}', {
              'figures': formatsOf(context)
                  .list([for (final figure in listOf(reason['figures'])) named(figure)]),
            }),
            style: context.type.bodySmall,
          ),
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

    final quote = source['quote'];
    final place = placeOf(strings, {'cited_page': source['page'], 'cited_line': source['line']});
    final open = opens ? this.open.desk.intoPaper(context, source['document_id']) : null;
    final inside = [
      if (quote is String && quote.isNotEmpty) PaperSlip(quote, place: place),
      if (onRemove case final remove?)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: WordLink(strings('legal.letter.write.removeSource'), onPressed: remove),
        ),
    ];
    final about = strings('legal.letter.reply.restsOn');

    // The words it quotes lie behind its name, and the paper they are in one press further.
    return inside.isEmpty
        ? EntryRow(name: name, about: about, goesOn: open != null, onTap: open)
        : FoldRow(
            name: name,
            about: about,
            isOpen: onRemove != null,
            within: within([
              ...inside,
              if (open != null && onRemove == null)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(
                    strings('legal.letter.reply.source.document'),
                    onPressed: open,
                  ),
                ),
            ]),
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
    final approval = mapOrNull(letter['approval']);
    // That none was asked for is what the page leads with.
    if (approval == null) return const SizedBox.shrink();

    final status = '${approval['status']}';
    final waits = status == 'pending';
    // One that was used covered the letter as it left. Only one still to be used can stop
    // covering it.
    final strayed =
        const {'pending', 'approved'}.contains(status) &&
        approval['consumed_at'] == null &&
        approval['covers_this_letter'] != true;

    return RowPanel(
      title: w(context, 'approval.title'),
      children: [
        EntryRow(
          name: w(context, 'approval.${_said[status]}', {
            'who': named(approval[waits ? 'requested_by' : 'decided_by']),
            'when': moment(context, approval[waits ? 'requested_at' : 'decided_at']),
          }),
          about: [
            if (!strayed) ?_standing(context, approval),
            if (!open.masked)
              for (final (label, note) in [
                ('approval.note1', approval['request_note']),
                ('approval.said', approval['decision_note']),
              ])
                if (note != null) '${w(context, label)}: ${named(note)}',
          ].join('\n'),
          state: strayed ? NewsMark(w(context, 'approval.changed'), news: News.watch) : null,
        ),
        ActRow([
          RecordAct.asking(
            w(context, 'approval.read'),
            () => approvalOf(open, approval),
            quiet: true,
          ),
        ]),
      ],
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
