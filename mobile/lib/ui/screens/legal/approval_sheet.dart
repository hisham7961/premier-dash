/// One request for a decision, opened from the list of them or from the letter it is about.
///
/// A decision is recorded against the fingerprint of what was decided, and the server refuses one
/// that no longer matches. That means something only if the person saw it, so what is decided is
/// drawn here in full, and the fingerprint sent back is the one that came with it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'document_screen.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';
import 'request_words.dart' show requestHistory;

/// Whether a request is about sending one of our letters, which has a page of its own.
bool isAboutLetter(Json request) => request['operation'] == 'legal.correspondence.send';

/// How a request stands. An approval somebody took back was given and no longer counts.
Object? standingOf(Json request) =>
    request['taken_back'] == null ? request['status'] : 'taken_back';

/// Why a request that waits is not this reader's to decide: what the act itself says, or whichever of
/// the two general reasons it is.
String whyNotYours(Strings strings, Json request) {
  final why = mapOrNull(request['why_not_yours']);

  return inLanguage(strings, why?['en'], why?['ar']) ??
      strings(
        request['is_mine'] == true && request['needs_a_second_person'] == true
            ? 'legal.approval.needsSomebodyElse'
            : 'legal.approval.notYours',
      );
}

/// Who took an approval back and when, or null where it still counts.
String? takenBackBy(BuildContext context, Json request) {
  final undone = mapOrNull(request['taken_back']);
  if (undone == null) return null;
  final when = isolated(formatsOf(context).dateTime('${undone['at'] ?? ''}'));

  return undone['by'] == null
      ? Strings.of(context)('legal.approval.closed.taken_backPlain', {'when': when})
      : Strings.of(context)('legal.approval.closed.taken_back', {
          'who': named(undone['by']),
          'when': when,
        });
}

class ApprovalChip extends StatelessWidget {
  const ApprovalChip(this.status, {super.key, this.strayed = false});

  final Object? status;

  /// What was decided is no longer what it was decided about.
  final bool strayed;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return StatusChip(
      Strings.of(context)('legal.approval.state.$status'),
      tone: switch (status) {
        'pending' || 'approved' when strayed => colors.warning,
        'pending' => colors.info,
        'approved' => colors.positive,
        'rejected' => colors.negative,
        _ => null,
      },
    );
  }
}

typedef _Asked = ({Json request, Desk? desk, Json? authority});

/// Answers true once a decision was recorded, or the address of what the request is about where the
/// reader goes on to that. Whoever opened it takes them there.
class ApprovalSheet extends StatefulWidget {
  const ApprovalSheet({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.desk,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// Whose request it is, where it is opened from the page of what it is about.
  final Desk? desk;

  @override
  State<ApprovalSheet> createState() => _ApprovalSheetState();
}

class _ApprovalSheetState extends State<ApprovalSheet> with Acts {
  Json? _request;
  String _note = '';
  String _qualification = '';

  Future<_Asked> _ask() async {
    final request = mapOf((await LegalRepository(widget.auth.api).approval(widget.id))['data']);
    final payload = mapOrNull(request['payload']);
    if (mounted) setState(() => _request = request);
    if (!isAboutLetter(request) || payload == null) {
      return (request: request, desk: null, authority: null);
    }

    // The request names who the letter goes to by number.
    final desk =
        widget.desk ??
        await Desk.ofEntity(widget.auth, widget.filters, idOf(payload['legal_entity_id']));
    final authorities = await desk.papers.authorities();

    return (
      request: request,
      desk: desk,
      authority: authorities.where((one) => one['id'] == payload['authority_id']).firstOrNull,
    );
  }

  Future<void> _decide(Future<Object?> Function(LegalRepository gate, int id) decision) async {
    final gate = LegalRepository(widget.auth.api);
    if (await act(() => decision(gate, widget.id)) && mounted) Navigator.of(context).pop(true);
  }

  /// Asks why first: the reason stays on record beside the approval it ends.
  Future<void> _takeBack() async {
    final strings = Strings.of(context);
    final gate = LegalRepository(widget.auth.api);
    final done = await showSheet<Object>(
      context,
      FormSheet(
        title: strings('legal.approval.takeBack'),
        action: strings('legal.approval.takeBack'),
        body: strings('legal.approval.takeBackBody'),
        danger: true,
        asks: (_) => [
          FormAsk.words('reason', strings('legal.approval.whyTakeBack'), required: true, lines: 3),
        ],
        send: (answers) => gate.takeBackApproval(widget.id, reason: '${answers['reason']}'.trim()),
      ),
    );
    if (done != null && mounted) Navigator.of(context).pop(true);
  }

  String? _typed(String words) => words.trim().isEmpty ? null : words.trim();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final request = _request;
    final waits = request?['status'] == 'pending';
    final mayDecide = waits && request?['may_decide'] == true;
    final isMine = waits && request?['is_mine'] == true;
    final mayTakeBack = request?['may_take_back'] == true;
    final seen = '${request?['payload_digest']}';

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.88),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Flexible(
              child: ListView(
                shrinkWrap: true,
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
                children: [
                  Text(
                    '${request?['operation_label'] ?? strings('legal.letter.approval.title')}',
                    style: theme.textTheme.titleLarge,
                  ),
                  const SizedBox(height: 12),
                  AsyncSection<_Asked>(
                    load: _ask,
                    rows: 4,
                    builder: (context, asked) => _Asking(
                      asked,
                      auth: widget.auth,
                      filters: widget.filters,
                      fromRecord: widget.desk != null,
                    ),
                  ),
                  if (mayDecide || isMine) ...[
                    const SizedBox(height: 16),
                    WordsField(
                      label: strings('legal.approval.note'),
                      lines: 2,
                      onChanged: (words) => _note = words,
                    ),
                  ],
                  // A claim about who decided, so it is typed and never read off a role.
                  if (mayDecide && request?['needs_a_stated_qualification'] == true) ...[
                    const SizedBox(height: 12),
                    WordsField(
                      label: strings('legal.approval.qualification'),
                      onChanged: (words) => _qualification = words,
                    ),
                  ],
                  if (waits && !mayDecide) ...[
                    const SizedBox(height: 12),
                    ProseText(whyNotYours(strings, request!), style: theme.textTheme.bodyMedium),
                  ],
                  if (refusals.isNotEmpty) ...[const SizedBox(height: 12), RefusalNote(refusals)],
                ],
              ),
            ),
            if (mayTakeBack)
              ReachBar(
                onSheet: true,
                child: TextButton(
                  onPressed: _takeBack,
                  child: Text(strings('legal.approval.takeBack')),
                ),
              ),
            if (mayDecide || isMine)
              ReachBar(
                onSheet: true,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 8,
                  children: [
                    if (mayDecide) ...[
                      if (request?['needs_a_recent_password'] == true)
                        ProseText(
                          strings('legal.letter.approval.password'),
                          style: theme.textTheme.bodySmall,
                        ),
                      Row(
                        spacing: 10,
                        children: [
                          Expanded(
                            child: OutlinedButton(
                              style: OutlinedButton.styleFrom(minimumSize: const Size(0, 48))
                                  .copyWith(textStyle: theme.filledButtonTheme.style?.textStyle),
                              onPressed: busy
                                  ? null
                                  : () => _decide(
                                      (gate, id) => gate.rejectRequest(
                                        id,
                                        seenDigest: seen,
                                        note: _typed(_note),
                                      ),
                                    ),
                              child: Text(strings('legal.approval.reject')),
                            ),
                          ),
                          Expanded(
                            child: FilledButton(
                              style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
                              onPressed: busy
                                  ? null
                                  : () => _decide(
                                      (gate, id) => gate.approveRequest(
                                        id,
                                        seenDigest: seen,
                                        note: _typed(_note),
                                        qualification: _typed(_qualification),
                                      ),
                                    ),
                              child: Text(strings('legal.approval.approve')),
                            ),
                          ),
                        ],
                      ),
                    ],
                    if (isMine)
                      TextButton(
                        onPressed: busy
                            ? null
                            : () => _decide(
                                (gate, id) => gate.withdrawRequest(id, note: _typed(_note)),
                              ),
                        child: Text(strings('legal.approval.withdraw')),
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Who asked, what for, and what became of it so far.
class _Asking extends StatelessWidget {
  const _Asking(this.asked, {required this.auth, required this.filters, required this.fromRecord});

  final _Asked asked;
  final AuthController auth;
  final FiltersController filters;

  /// The page of what it is about is the one beneath.
  final bool fromRecord;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final (:request, :desk, :authority) = asked;
    final payload = mapOrNull(request['payload']);
    final letter = desk == null ? null : payload;
    final record = fromRecord ? null : request['record'] as String?;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: ApprovalChip(standingOf(request)),
        ),
        const SizedBox(height: 8),
        ProseText(
          strings('legal.letter.approval.askedBy', {
            'who': named(request['requested_by']),
            'when': formats.dateTime('${request['requested_at'] ?? ''}'),
          }),
          style: theme.textTheme.bodyMedium,
        ),
        if (legalLink(context, record, auth: auth, filters: filters) != null)
          LinkText(
            strings(isAboutLetter(request) ? 'legal.letter.openOne' : 'legal.approval.openRecord'),
            onTap: () => Navigator.of(context).pop(record),
          ),
        if (request['request_note'] case final note?) ...[
          const SizedBox(height: 8),
          QuoteText('$note'),
        ],
        if (takenBackBy(context, request) case final words?) ...[
          const SizedBox(height: 8),
          ProseText(words, style: theme.textTheme.bodyMedium),
          if (mapOf(request['taken_back'])['reason'] case final reason?) QuoteText('$reason'),
        ],
        const SizedBox(height: 16),
        if (letter != null)
          _LetterAsked(letter, desk: desk!, authority: authority)
        else ...[
          Text(strings('legal.approval.payload'), style: theme.textTheme.titleMedium),
          const SizedBox(height: 8),
          if (payload == null)
            // Withheld and said to be, so that nobody reads a request about nothing.
            ProseText(
              strings(
                'legal.approval.withheld.${request['payload_withheld_because'] ?? 'unknown'}',
              ),
              style: theme.textTheme.bodyMedium,
            )
          else
            for (final line in rowsOf(request['summary']))
              _About(line, auth: auth, filters: filters),
        ],
        const SizedBox(height: 8),
        ExpansionTile(
          key: const ValueKey('history'),
          shape: const Border(),
          collapsedShape: const Border(),
          tilePadding: EdgeInsets.zero,
          childrenPadding: const EdgeInsets.only(bottom: 8),
          expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
          title: Text(strings('legal.approval.history'), style: theme.textTheme.titleMedium),
          children: [
            for (final event in rowsOf(request['events'])) ...[
              Text(
                strings('legal.approval.event.${event['action']}'),
                style: theme.textTheme.labelLarge,
              ),
              ProseText(
                together(strings, [
                  named(event['actor']),
                  if (event['at'] != null) formats.dateTime('${event['at']}'),
                ]),
                style: theme.textTheme.bodySmall,
              ),
              if (event['note'] case final note?)
                Text(named(note), style: theme.textTheme.bodyMedium),
              for (final why in rowsOf(event['because']))
                if (inLanguage(strings, why['en'], why['ar']) case final said?)
                  ProseText(said, style: theme.textTheme.bodyMedium),
              const SizedBox(height: 10),
            ],
            Text(strings('legal.letter.approval.digest'), style: theme.textTheme.labelLarge),
            const SizedBox(height: 2),
            SelectableText(
              '${request['payload_digest']}',
              textDirection: TextDirection.ltr,
              style: theme.textTheme.bodySmall,
            ),
            const SizedBox(height: 4),
            ProseText(
              strings('legal.letter.approval.digestNote'),
              style: theme.textTheme.bodySmall,
            ),
            if (payload != null && letter == null) ...[
              const SizedBox(height: 10),
              Text(strings('legal.approval.asSigned'), style: theme.textTheme.labelLarge),
              const SizedBox(height: 2),
              SelectableText(
                [for (final MapEntry(key: name, :value) in payload.entries) '$name: $value']
                    .join('\n'),
                textDirection: TextDirection.ltr,
                style: theme.textTheme.bodySmall,
              ),
            ],
          ],
        ),
      ],
    );
  }
}

/// One line of what a request is about, in the server's own words.
class _About extends StatelessWidget {
  const _About(this.line, {required this.auth, required this.filters});

  final Json line;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    String said(Object? words) => '${mapOf(words)[strings.isArabic ? 'ar' : 'en'] ?? ''}';
    String day(Object? on) => formats.date('$on');
    final label = said(line['label']);

    Widget words(Json one, String text) {
      final open = legalLink(context, one['href'] as String?, auth: auth, filters: filters);

      return open == null
          ? Text(isolateFiguresInProse(text), style: theme.textTheme.bodyLarge)
          : LinkText(text, onTap: open);
    }

    return switch (line['kind']) {
      'money' => Fact(
        label,
        figureRun(
          formats.money(
            Decimal.tryParse('${line['amount']}'),
            decimals: (line['decimals'] as num?)?.toInt() ?? 3,
          ),
          currency: '${line['currency']}',
        ),
      ),
      'count' => Fact(label, formats.count(line['count'] as num?)),
      'day' => Fact(label, day(line['on'])),
      'days' => Fact(label, switch ((line['from'], line['to'])) {
        (final from?, final to?) => strings('legal.record.heldBetween', {
          'from': day(from),
          'to': day(to),
        }),
        (final from?, _) => strings('legal.approval.withNoEnd', {'from': day(from)}),
        (_, final to) => strings('legal.record.heldUntil', {'on': day(to)}),
      }),
      _ => Padding(
        padding: const EdgeInsets.symmetric(vertical: 7),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            Text(label, style: theme.textTheme.bodyMedium),
            if (line['kind'] == 'typed')
              Text(
                said(line['text']),
                textDirection: directionOf(said(line['text'])),
                style: theme.textTheme.bodyLarge,
              )
            else if (line['kind'] == 'list') ...[
              for (final one in rowsOf(line['items'])) words(one, said(one)),
              if (((line['more'] as num?)?.toInt() ?? 0) > 0)
                ProseText(
                  strings('legal.approval.andMore', {'n': formats.count(line['more'] as num?)}),
                  style: theme.textTheme.bodyMedium,
                ),
            ] else
              words(line, said(line['text'])),
          ],
        ),
      ),
    };
  }
}

/// A letter as it was put for approval: who it goes to, its words in both languages, and what is
/// enclosed. Whoever approves it approves both languages, so both are here to be read.
class _LetterAsked extends StatelessWidget {
  const _LetterAsked(this.letter, {required this.desk, required this.authority});

  final Json letter;
  final Desk desk;
  final Json? authority;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final sides = strings.isArabic ? const ['ar', 'en'] : const ['en', 'ar'];
    final text = mapOrNull(letter['text']);
    final enclosed = rowsOf(letter['attachments']);
    final unsupported = (text?['unsupported'] as num?)?.toInt() ?? 0;

    Widget side(Object? words, String language, TextStyle? style) => Text(
      '$words',
      textDirection: language == 'ar' ? TextDirection.rtl : TextDirection.ltr,
      style: style,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (nameOf(strings, authority) case final to?)
          Fact(strings('legal.letter.approval.to'), named(to)),
        if (letter['authority_reference'] case final number?)
          Fact(strings('legal.letter.form.number'), named(number)),
        const SizedBox(height: 6),
        Text(strings('legal.letter.form.subject'), style: theme.textTheme.bodyMedium),
        for (final language in sides)
          if (letter[language == 'ar' ? 'subject_ar' : 'subject'] case final subject?)
            side(subject, language, theme.textTheme.titleMedium),
        const SizedBox(height: 16),
        Text(strings('legal.letter.approval.words'), style: theme.textTheme.titleMedium),
        const SizedBox(height: 6),
        if (text == null)
          ProseText(strings('legal.letter.approval.noWords'), style: theme.textTheme.bodyMedium)
        else ...[
          if (unsupported > 0)
            SaidText((
              text: strings.plural('legal.letter.reply.unsupported', unsupported),
              tone: Urgency.warning,
            )),
          for (final paragraph in rowsOf(text['paragraphs']))
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 4,
                children: [
                  for (final (index, language) in sides.indexed)
                    if (paragraph[language] != null)
                      side(
                        paragraph[language],
                        language,
                        index == 0 ? theme.textTheme.bodyLarge : theme.textTheme.bodyMedium,
                      ),
                  if (paragraph['supported'] == false)
                    Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: StatusChip(
                        strings('legal.letter.reply.unsupportedMark'),
                        tone: PremierColors.of(context).warning,
                      ),
                    ),
                ],
              ),
            ),
        ],
        const SizedBox(height: 18),
        Text(strings('legal.letter.approval.enclosures'), style: theme.textTheme.titleMedium),
        if (enclosed.isEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: ProseText(
              strings('legal.letter.approval.noEnclosures'),
              style: theme.textTheme.bodyMedium,
            ),
          ),
        for (final paper in enclosed)
          LinkText(
            strings('legal.letter.approval.enclosure', {
              'id': formats.count(paper['document_id'] as num?),
              'version': formats.count(paper['version'] as num?),
            }),
            onTap: () =>
                openPage<void>(context, DocumentScreen(desk: desk, id: idOf(paper['document_id']))),
          ),
      ],
    );
  }
}

/// Changes that were asked for and hold nothing yet, on the page of what they would change: what each
/// would make different, who asked, and whose decision it is. A decision is taken in the request
/// itself.
class WaitingChanges extends StatelessWidget {
  const WaitingChanges(
    this.changes, {
    super.key,
    required this.auth,
    required this.filters,
    required this.onDecided,
  });

  /// The `waiting` of the answer the page was drawn from.
  final List<Json> changes;
  final AuthController auth;
  final FiltersController filters;
  final Future<void> Function() onDecided;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    Widget row(Json one) {
      final isTheirs = one['may_decide'] == true;

      return PanelRow(
        children: [
          Text(
            labelOf(strings, one['operation_label'], '${one['operation']}'),
            style: theme.textTheme.titleSmall,
          ),
          ProseText(requestHistory(strings, one).first, style: theme.textTheme.bodySmall),
          if (one['request_note'] case final note?) QuoteText('$note'),
          for (final line in rowsOf(one['summary'])) _About(line, auth: auth, filters: filters),
          if (!isTheirs)
            ProseText(
              strings(
                one['needs_somebody_else'] == true
                    ? 'legal.approval.needsSomebodyElse'
                    : 'legal.approval.notYours',
              ),
              style: theme.textTheme.bodySmall,
            ),
          // An engagement opens what waits to be read, and never the request itself.
          if (!auth.fromOutside)
            ActRow(
              [
                RecordAct.asking(
                  strings(isTheirs ? 'legal.approval.decide' : 'legal.approval.look'),
                  () => ApprovalSheet(auth: auth, filters: filters, id: idOf(one['id'])),
                  primary: isTheirs,
                ),
              ],
              done: (answer) async {
                if (answer is String && context.mounted) {
                  await legalLink(context, answer, auth: auth, filters: filters)?.call();
                }
                await onDecided();
              },
            ),
        ],
      );
    }

    return Panel(
      title: strings('legal.approval.changes.title'),
      note: strings('legal.approval.changes.note'),
      rows: [for (final one in changes) row(one)],
    );
  }
}
