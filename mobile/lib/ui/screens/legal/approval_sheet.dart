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
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';
import 'request_words.dart';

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
    this.at,
    this.called,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// The address requests of its kind are read and decided at, where that is not the center's own.
  final String? at;

  /// What the list calls the record. The request itself may say only what kind of thing it is.
  final String? called;

  /// Whose request it is, where it is opened from the page of what it is about.
  final Desk? desk;

  @override
  State<ApprovalSheet> createState() => _ApprovalSheetState();
}

class _ApprovalSheetState extends State<ApprovalSheet> with Acts {
  Json? _request;
  String _note = '';
  String _qualification = '';

  LegalRepository get _gate => switch (widget.at) {
    final at? => LegalRepository(widget.auth.api, requests: at),
    null => LegalRepository(widget.auth.api),
  };

  Future<_Asked> _ask() async {
    final request = mapOf((await _gate.approval(widget.id))['data']);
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
    if (await act(() => decision(_gate, widget.id)) && mounted) Navigator.of(context).pop(true);
  }

  /// Asks why first: the reason stays on record beside the approval it ends.
  Future<void> _takeBack() async {
    final strings = Strings.of(context);
    final gate = _gate;
    final done = await showSheet<Object>(
      context,
      FormSheet(
        title: strings('legal.approval.takeBack'),
        action: strings('legal.approval.takeBack'),
        about: switch (decidedOf(rowsOf(_request?['summary'])).what) {
          final what? => lineInWords(strings, what),
          null => null,
        },
        follows: strings('legal.approval.takeBackBody'),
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
                  const SizedBox(height: Space.three),
                  AsyncSection<_Asked>(
                    load: _ask,
                    rows: 4,
                    builder: (context, asked) => _Asking(
                      asked,
                      auth: widget.auth,
                      filters: widget.filters,
                      fromRecord: widget.desk != null,
                      called: widget.called,
                      asks: [
                        if (mayDecide || isMine)
                          WordsField(
                            label: strings('legal.approval.note'),
                            lines: 2,
                            onChanged: (words) => _note = words,
                          ),
                        // A claim about who decided, so it is typed and never read off a role.
                        if (mayDecide && request?['needs_a_stated_qualification'] == true)
                          WordsField(
                            label: strings('legal.approval.qualification'),
                            onChanged: (words) => _qualification = words,
                          ),
                        if (waits && !mayDecide)
                          ProseText(
                            whyNotYours(strings, request!),
                            style: theme.textTheme.bodyMedium,
                          ),
                      ],
                    ),
                  ),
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
                    // Over what was pressed, so that it is seen without looking for it.
                    if (refusals.isNotEmpty) RefusalNote(refusals),
                    if (mayDecide) ...[
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: Space.two),
                        child: ProseText(
                          [
                            strings('legal.approval.follows'),
                            if (request?['needs_a_recent_password'] == true)
                              strings('legal.letter.approval.password'),
                          ].join(' '),
                          style: theme.textTheme.bodyMedium?.copyWith(color: context.shades.text2),
                        ),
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

/// What is asked, for whom and what comes of it, large; why it is asked, by whom and when; then the facts it turns on.
class _Asking extends StatelessWidget {
  const _Asking(
    this.asked, {
    required this.auth,
    required this.filters,
    required this.fromRecord,
    required this.called,
    required this.asks,
  });

  final _Asked asked;
  final AuthController auth;
  final FiltersController filters;

  /// The page of what it is about is the one beneath.
  final bool fromRecord;
  final String? called;

  /// What the reader may add to the decision, or why it is not theirs.
  final List<Widget> asks;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final (:request, :desk, :authority) = asked;
    final payload = mapOrNull(request['payload']);
    final letter = desk == null ? null : payload;
    final record = fromRecord ? null : request['record'] as String?;
    final decided = decidedOf(payload == null ? const [] : rowsOf(request['summary']));
    final note = request['request_note'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Matter(
          request,
          decided: decided,
          letter: letter,
          to: nameOf(strings, authority),
          called: called,
          auth: auth,
          filters: filters,
        ),
        const SizedBox(height: Space.four),
        for (final line in decided.why)
          if (wordsOfLine(strings, line['text']) case final why when why != '$note') ...[
            // A purpose is no reason: it is called by its name.
            if (!isLabelled(line, const {'Reason given'}))
              Text(wordsOfLine(strings, line['label']), style: theme.textTheme.bodyMedium),
            QuoteText(why),
            const SizedBox(height: Space.two),
          ],
        if (note != null) ...[QuoteText('$note'), const SizedBox(height: Space.two)],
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
        if (takenBackBy(context, request) case final words?) ...[
          const SizedBox(height: Space.two),
          ProseText(words, style: theme.textTheme.bodyMedium),
          if (mapOf(request['taken_back'])['reason'] case final reason?) QuoteText('$reason'),
        ],
        const SizedBox(height: Space.three),
        if (letter != null)
          _LetterAsked(letter, desk: desk!)
        else
          _Facts(decided.facts, auth: auth, filters: filters),
        for (final ask in asks) ...[const SizedBox(height: Space.three), ask],
        const SizedBox(height: Space.two),
        if (decided.usual.isNotEmpty)
          FoldRow(
            name: strings('legal.approval.usual'),
            about: [
              for (final line in decided.usual)
                if (lineInWords(strings, line) case final said?)
                  '${wordsOfLine(strings, line['label'])}: ${isolated(said)}'
                else
                  wordsOfLine(strings, line['label']),
            ].join(strings.isArabic ? '، ' : ', '),
            within: (_) => _Facts(decided.usual, auth: auth, filters: filters),
          ),
        FoldRow(
          key: const ValueKey('history'),
          name: strings('legal.approval.history'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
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
        ),
      ],
    );
  }
}

/// The matter of a request, large and on black: what it is, for whom, how much, and what becomes of it.
class _Matter extends StatelessWidget {
  const _Matter(
    this.request, {
    required this.decided,
    required this.letter,
    required this.to,
    required this.called,
    required this.auth,
    required this.filters,
  });

  final Json request;
  final Decided decided;
  final Json? letter;

  /// Who a letter goes to.
  final String? to;
  final String? called;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: Strings.of(context)('legal.approval.payload'),
    // The usual state has no word: what waits for this reader says so by its two answers.
    beside: request['status'] == 'pending' && request['may_decide'] == true
        ? null
        : ApprovalChip(standingOf(request)),
    child: Builder(builder: _said),
  );

  Widget _said(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodyMedium?.copyWith(color: context.shades.text2);
    final what = decided.what;
    final label = mapOrNull(what?['label'])?['en'] == 'About'
        ? null
        : wordsOfLine(strings, what?['label']);
    final other = letter?[strings.isArabic ? 'subject' : 'subject_ar'];
    final name = switch (letter) {
      final letter? => '${letter[strings.isArabic ? 'subject_ar' : 'subject'] ?? other}',
      null => switch (what == null ? null : lineInWords(strings, what)) {
        final said? when what?['kind'] != 'typed' => isolateFiguresInProse(said),
        final said => said,
      },
    };
    // "Quarter" is no name of a quarter: the record is called as the list calls it, and what it is stands under that.
    final own = switch (called) {
      final own? when label == null && letter == null && name != null && !name.contains(own) => own,
      _ => null,
    };
    Widget line(Json one) {
      final open = legalLink(context, one['href'] as String?, auth: auth, filters: filters);
      final said = lineInWords(strings, one) ?? '';

      return open == null
          ? NameText(said, style: context.type.bodyLarge)
          : LinkText(said, onTap: open);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (what == null && letter == null)
          // Withheld and said to be, so that nobody reads a request about nothing.
          ProseText(
            strings('legal.approval.withheld.${request['payload_withheld_because'] ?? 'unknown'}'),
            style: context.type.bodyLarge,
          ),
        if (letter == null && label != null && name != null) Text(label, style: quiet),
        if (own != null) NameText(own, style: context.type.headlineSmall),
        if (name != null)
          NameText(
            name,
            style: own != null
                ? context.type.bodyLarge
                : name.length > 60
                ? context.type.titleLarge
                : context.type.headlineSmall,
          ),
        if (letter != null && other != null && '$other' != name)
          Text(
            '$other',
            textDirection: strings.isArabic ? TextDirection.ltr : TextDirection.rtl,
            textAlign: readersEdge(context),
            style: quiet,
          ),
        if (what != null && what['kind'] == 'list') ...[
          for (final one in rowsOf(what['items']))
            Text(wordsOfLine(strings, one), style: context.type.titleLarge),
          if (((what['more'] as num?)?.toInt() ?? 0) > 0)
            ProseText(
              strings('legal.approval.andMore', {
                'n': formatsOf(context).count(what['more'] as num?),
              }),
              style: quiet,
            ),
        ],
        if (decided.whose case final whose?) ...[const SizedBox(height: Space.one), line(whose)],
        if (decided.over case final over?) ...[
          // The days of a period speak for themselves; those something is in force are called so.
          if (!isLabelled(over, const {'Period', 'Year'})) ...[
            const SizedBox(height: Space.two),
            Text(wordsOfLine(strings, over['label']), style: quiet),
          ],
          ProseText(lineInWords(strings, over) ?? '', style: context.type.bodyLarge),
        ],
        if (decided.amount case final amount?) ...[
          const SizedBox(height: Space.four),
          Text(wordsOfLine(strings, amount['label']), style: quiet),
          Digits(
            Decimal.tryParse('${amount['amount']}'),
            currency: '${amount['currency']}',
            decimals: (amount['decimals'] as num?)?.toInt() ?? 3,
            style: FigureSize.high.style(context),
            mayFold: true,
          ),
        ],
        if (to case final to?) ...[
          const SizedBox(height: Space.four),
          Text(strings('legal.letter.approval.to'), style: quiet),
          NameText(to, style: context.type.titleMedium),
        ],
        for (final one in decided.becomes) ...[
          const SizedBox(height: Space.four),
          Text(wordsOfLine(strings, one['label']), style: quiet),
          NameText(lineInWords(strings, one) ?? '', style: context.type.titleMedium),
        ],
      ],
    );
  }
}

/// One line of what a request is about, in the server's own words.
class RequestLine extends StatelessWidget {
  const RequestLine(
    this.line, {
    super.key,
    required this.auth,
    required this.filters,
    this.isOver = false,
    this.hasLabel = true,
  });

  final Json line;
  final AuthController auth;
  final FiltersController filters;

  /// Its label stands over it whatever it says, so that two short ones may share a row.
  final bool isOver;

  /// Off where the line before is of the same label.
  final bool hasLabel;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final label = wordsOfLine(strings, line['label']);
    final said = lineInWords(strings, line);

    Widget words(Json one, String text) {
      final open = legalLink(context, one['href'] as String?, auth: auth, filters: filters);

      return open == null
          // Written by whoever asked, in their language: it runs the way it reads and stands at the reader's edge.
          ? Text(
              isolateFiguresInProse(text),
              textDirection: directionOf(text),
              textAlign: readersEdge(context),
              style: theme.textTheme.bodyLarge,
            )
          : LinkText(text, onTap: open);
    }

    final isFigure = const {'money', 'count', 'day', 'days'}.contains(line['kind']);
    if (isFigure && !isOver) return Fact(label, said!);

    return Padding(
      padding: EdgeInsets.only(top: hasLabel ? 7 : 0, bottom: 7),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          if (hasLabel) Text(label, style: theme.textTheme.bodyMedium),
          if (isFigure)
            Text(said!, style: theme.textTheme.bodyLarge)
          else if (line['kind'] == 'typed')
            Text(
              said!,
              textDirection: directionOf(said),
              textAlign: readersEdge(context),
              style: theme.textTheme.bodyLarge,
            )
          else if (line['kind'] == 'list') ...[
            for (final one in rowsOf(line['items'])) words(one, wordsOfLine(strings, one)),
            if (((line['more'] as num?)?.toInt() ?? 0) > 0)
              ProseText(
                strings('legal.approval.andMore', {'n': formats.count(line['more'] as num?)}),
                style: theme.textTheme.bodyMedium,
              ),
          ] else
            words(line, said!),
        ],
      ),
    );
  }
}

/// The facts a decision turns on. Two that are short share a row; several of one label say it once.
class _Facts extends StatelessWidget {
  const _Facts(this.lines, {required this.auth, required this.filters});

  final List<Json> lines;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.2;
    bool isShort(int at) =>
        !isLarge &&
        at < lines.length &&
        (lineInWords(strings, lines[at])?.length ?? 99) <= 20 &&
        wordsOfLine(strings, lines[at]['label']).length <= 24;
    String? label(int at) => at < 0 ? null : wordsOfLine(strings, lines[at]['label']);
    Widget line(int at) => RequestLine(
      lines[at],
      auth: auth,
      filters: filters,
      isOver: true,
      hasLabel: label(at) != label(at - 1),
    );

    final rows = <Widget>[];
    for (var at = 0; at < lines.length; at++) {
      if (isShort(at) && isShort(at + 1) && label(at) != label(at + 1)) {
        rows.add(
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.four,
            children: [
              Expanded(child: line(at)),
              Expanded(child: line(at + 1)),
            ],
          ),
        );
        at++;
      } else {
        rows.add(line(at));
      }
    }

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: rows);
  }
}

/// A letter as it was put for approval: who it goes to, its words in both languages, and what is
/// enclosed. Whoever approves it approves both languages, so both are here to be read.
class _LetterAsked extends StatelessWidget {
  const _LetterAsked(this.letter, {required this.desk});

  final Json letter;
  final Desk desk;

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
        if (letter['authority_reference'] case final number?)
          Fact(strings('legal.letter.form.number'), named(number)),
        const SizedBox(height: Space.two),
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
            onTap: desk.intoPaper(context, paper['document_id']),
          ),
      ],
    );
  }
}
