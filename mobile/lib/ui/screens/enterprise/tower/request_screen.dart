/// One request of the center, for whoever is asked: what it would change leads, in the words that were signed; who asks,
/// why, and the way to the answer grip into it. The answer is given in the same sheet as everywhere.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/tower_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figure_text.dart';
import '../../legal/approval_sheet.dart';
import '../../legal/area_pieces.dart' show SmallWords;
import '../../legal/legal_links.dart' show legalLink;
import '../../legal/paper_pieces.dart' show ActRow, Desk, RecordAct;
import '../../legal/request_words.dart';
import '../enterprise_page.dart';
import '../record_of.dart';

class RequestScreen extends StatefulWidget {
  const RequestScreen(this.request, {super.key, required this.auth, required this.filters});

  final int request;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<RequestScreen> createState() => _RequestScreenState();
}

class _RequestScreenState extends State<RequestScreen> {
  /// How often it was read: an answer that was given is read again.
  int _read = 0;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.request',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final repository = TowerRepository(subject.desk);

      return [
        RecordSection<Json>(
          subject,
          record: '${widget.request} $_read',
          rows: 4,
          load: () => repository.request(widget.request),
          builder: (context, told) => _Request(
            mapOf(told['data']),
            waits: rowsOf(told['waiting']).firstOrNull,
            all: '/enterprise?view=tower.decisions&entity=${subject.companies.single['id']}',
            at: repository.requests,
            desk: Desk(auth: widget.auth, filters: widget.filters, entity: const {}),
            onDecided: () async => setState(() => _read++),
          ),
        ),
      ];
    },
  );
}

class _Request extends StatelessWidget {
  const _Request(
    this.request, {
    required this.waits,
    required this.all,
    required this.at,
    required this.desk,
    required this.onDecided,
  });

  final Json request;

  /// The same as a line that waits, and null once it has its answer.
  final Json? waits;

  /// The address of everything that waits.
  final String all;

  /// Where it is answered.
  final String at;
  final Desk desk;
  final Future<void> Function() onDecided;

  VoidCallback? _opens(BuildContext context, Object? link) =>
      legalLink(context, link as String?, auth: desk.auth, filters: desk.filters);

  @override
  Widget build(BuildContext context) {
    final one = waits ?? request;
    final hasWords = rowsOf(one['summary']).isNotEmpty || one['operation_label'] != null;
    Widget beside(Cuts? grip) =>
        waits == null ? _answered(context, grip) : _asks(context, waits!, grip);
    if (!hasWords) return beside(null);

    final tells = [?_onlyTells(context, one)];

    return Gripping.isFor(context)
        ? Gripping(above: (grip) => _lead(context, one, grip), below: beside, beneath: tells)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_lead(context, one, null), beside(null), ...tells],
          );
  }

  static bool _isUsual(Json line) => isLabelled(line, const {'Version'});

  /// Whom it is for, which the page says over it already, and what only tells it from another of its kind.
  Widget? _onlyTells(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final decided = decidedOf(rowsOf(one['summary']));
    final rows = [
      if (decided.whose case final whose?)
        EntryRow(
          name: wordsOfLine(strings, whose['label']),
          about: lineInWords(strings, whose),
          goesOn: _opens(context, whose['href']) != null,
          onTap: _opens(context, whose['href']),
        ),
      for (final line in [...decided.facts.where(_isUsual), ...decided.usual])
        EntryRow(name: wordsOfLine(strings, line['label']), figureText: lineInWords(strings, line)),
    ];

    return rows.isEmpty ? null : RowPanel(children: rows);
  }

  Widget _lead(BuildContext context, Json one, Cuts? grip) {
    final strings = Strings.of(context);
    // The request itself comes in the reader's language, its line in both.
    final asked = switch (one['operation_label']) {
      final String said => said,
      final said => labelOf(strings, said, '${one['operation'] ?? ''}'),
    };
    final decided = decidedOf(rowsOf(one['summary']));
    final what = decided.what;
    // A number is no name: what is asked is said large then, and the number stands with what is known.
    final isNamed = what != null && what['kind'] != 'list' && !isLabelled(what, const {'Number'});
    final name = isNamed ? lineInWords(strings, what) ?? asked : asked;
    final known = [
      if (what != null && !isNamed) what,
      ?decided.amount,
      ?decided.over,
      ...decided.becomes,
      ...decided.facts.where((line) => !_isUsual(line)),
      // What it was asked for stands beside it while it waits, and here once it has its answer.
      for (final line in decided.why)
        if (waits == null || wordsOfLine(strings, line['text']) != '${one['request_note']}') line,
    ];
    // What opens something, and a list, has a line of its own; short answers stand beside each other, and several under
    // one label are one answer.
    bool isShort(Json line) => line['kind'] != 'list' && _opens(context, line['href']) == null;
    final short = <String, List<String>>{};
    for (final line in known.where(isShort)) {
      (short[wordsOfLine(strings, line['label'])] ??= []).add(lineInWords(strings, line) ?? '');
    }
    final way = isNamed ? _opens(context, what['href']) : null;

    return Tile(
      rank: Rank.lead,
      title: isNamed ? asked : strings('enterprise.tower.pages.request'),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            NameText(
              name,
              style: name.length > 60
                  ? FigureSize.head.words(context)
                  : FigureSize.high.words(context),
            ),
            if (way != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(strings('legal.approval.openRecord'), onPressed: way),
              ),
            Pairs([
              for (final MapEntry(key: label, value: said) in short.entries)
                (
                  label,
                  // A figure stays with the word it is told of.
                  said.length == 1
                      ? said.first
                      : together(strings, [
                          for (final one in said) one.replaceAll(': ', ':\u00a0'),
                        ]),
                ),
            ]),
            for (final line in known.where((line) => !isShort(line)))
              RequestLine(line, auth: desk.auth, filters: desk.filters),
            if (grip != null) AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  /// Why it is asked and by whom, what an answer does, and the way to it: on lime for whoever may give it.
  Widget _asks(BuildContext context, Json one, Cuts? grip) {
    final strings = Strings.of(context);
    final mayDecide = one['may_decide'] == true;
    final note = one['request_note'];
    final history = requestHistory(strings, one);

    return Tile(
      rank: mayDecide ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.approval.changes.title'))),
            if (note != null) ...[
              NameText('$note', style: context.type.titleMedium),
              SmallWords(history),
            ] else
              for (final line in history)
                Text(isolateFiguresInProse(line), style: context.type.titleMedium),
            if (!mayDecide)
              Text(
                saidOf(strings, one['why_not_yours']) ??
                    strings(
                      one['needs_somebody_else'] == true
                          ? 'legal.approval.needsSomebodyElse'
                          : 'legal.approval.notYours',
                    ),
                style: context.type.bodyLarge,
              ),
            // An engagement opens what waits to be read, and never the request itself.
            if (!desk.auth.fromOutside)
              ActRow(
                [
                  RecordAct.asking(
                    strings(mayDecide ? 'legal.approval.decide' : 'legal.approval.look'),
                    () => ApprovalSheet(
                      auth: desk.auth,
                      filters: desk.filters,
                      id: idOf(one['id']),
                      desk: desk,
                      at: at,
                    ),
                    primary: mayDecide,
                  ),
                ],
                done: (answer) async {
                  if (answer is String && context.mounted) {
                    await legalLink(
                      context,
                      answer,
                      auth: desk.auth,
                      filters: desk.filters,
                    )?.call();
                  }
                  await onDecided();
                },
              ),
            SmallWords([strings('enterprise.tower.changesWhen')]),
          ],
        ),
      ),
    );
  }

  /// It has its answer: which, by whom and when, and the way to what still waits.
  Widget _answered(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final way = _opens(context, all);
    final isClosed = request['status'] != null && request['status'] != 'pending';

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('enterprise.tower.answered'))),
            if (isClosed)
              for (final (at, line) in requestHistory(strings, request).indexed)
                if (at == 0)
                  Text(isolateFiguresInProse(line), style: FigureSize.head.words(context))
                else
                  SmallWords([line]),
            if (request['decision_note'] case final note?)
              NameText('$note', style: context.type.bodyLarge),
            if (way != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(strings('enterprise.tower.toWaiting'), onPressed: way),
              ),
          ],
        ),
      ),
    );
  }
}
