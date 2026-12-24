/// One engagement: what the adviser waits for from us, what we asked of them and what they said, what
/// it opens to them, the notes and papers that passed between the two, and ending it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'advice_screens.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'adviser_screen.dart';
import 'assigned_pieces.dart';
import 'compliance_pieces.dart';
import 'document_screen.dart';
import 'paper_pieces.dart';

class EngagementScreen extends StatelessWidget {
  const EngagementScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.adviser.engagement'),
      load: () => engagementsOf(desk).one(id),
      // Everything it needs to be written in arrives with it.
      words: () async => const {},
      open: (id) => EngagementScreen(desk: desk, id: id),
      notFound: (
        title: strings('legal.adviser.engagementNotFound'),
        body: strings('legal.adviser.engagementNotFoundBody'),
      ),
      next: (context, one, _) => _next(context, one),
      regions: (context, one, _) => _Engagement(desk, one).regions(context),
    );
  }

  /// What they wait for comes before anything we could ask them.
  RecordAct? _next(BuildContext context, Json one) {
    if (one['state'] != 'standing') return null;

    final strings = Strings.of(context);
    final waiting = [
      for (final request in rowsOf(one['requests']))
        if (request['state'] == 'open') request,
    ];

    return switch (waiting) {
      [final only] => RecordAct.asking(
        strings('legal.adviser.answer.title'),
        () => answerRequestSheet(context, desk, only),
        primary: true,
      ),
      [] when askableKinds(one).isNotEmpty => RecordAct.asking(
        strings('legal.adviser.ask.title'),
        () => askReviewSheet(context, desk, one),
      ),
      // Which of several is answered first is chosen from the list.
      _ => null,
    };
  }
}

/// What the file for an adviser is made of is open to whoever holds all of these.
const _packTakes = [
  'reports.view',
  'reports.export',
  'legal.view_sensitive_parties',
  'legal.view_financial_exposure',
  'finance.view_tax',
  'tax.view_exposure',
  'tax.export',
];

class _Engagement {
  const _Engagement(this.desk, this.one);

  final Desk desk;
  final Json one;

  bool get _stands => one['state'] == 'standing';
  Json get _meta => mapOf(one['meta']);
  bool _can(String permission) => desk.auth.user?.can(permission) ?? false;

  List<Widget> regions(BuildContext context) {
    final strings = Strings.of(context);
    final requests = rowsOf(one['requests']);
    final reviews = rowsOf(one['reviews']);

    return [
      RecordHead(
        title: '${mapOf(one['adviser'])['name'] ?? ''}',
        lines: [
          strings('legal.adviser.engagedAs', {
            'field': nameOf(strings, one['discipline_label']) ?? '',
            'entity': named(nameOf(strings, one['entity'])),
          }),
          isolated('${one['purpose'] ?? ''}'),
        ],
      ),
      if (!_stands) EngagementStanding(one),
      ?_cannotSign(context),
      if (requests.isNotEmpty)
        _list(
          context,
          title: strings('legal.adviser.requests'),
          note: strings('legal.adviser.requestsBody'),
          rows: requests,
          draw: (row) => RequestTile(
            row,
            waitsOn: 'open',
            onTap: () => _open(
              context,
              RequestScreen(desk: desk, id: idOf(row['id']), engagement: idOf(one['id'])),
            ),
          ),
        ),
      // The engagement opens nothing by itself, so this says what they can see at all.
      AssignedPart(desk: desk, engagement: one),
      if (_stands || reviews.isNotEmpty)
        _list(
          context,
          title: strings('legal.adviser.reviews'),
          note: saidIn(strings, _meta['verdicts']),
          empty: strings(
            askableKinds(one).isEmpty ? 'legal.adviser.ask.nothing' : 'legal.adviser.ask.none',
          ),
          rows: reviews,
          draw: (row) => ReviewTile(
            row,
            onTap: () => _open(
              context,
              ReviewScreen(desk: desk, id: idOf(row['id']), engagement: idOf(one['id'])),
            ),
          ),
        ),
      TermsPanel(one, choices: mapOf(_meta['choices'])),
      _notes(context),
      if (rowsOf(one['documents']) case final papers when papers.isNotEmpty)
        _list(
          context,
          title: strings('legal.adviser.papers'),
          rows: papers,
          draw: (row) => RowTile(
            title: isolated(titleOf(strings, row) ?? strings('legal.document.nameWithheld')),
            lines: [labelOf(strings, row['classification_label'], '')],
            onTap: () => _open(context, DocumentScreen(desk: desk, id: idOf(row['id']))),
          ),
        ),
      if (_stands && _packTakes.every(_can)) _pack(context),
      FoldedParts([
        (title: strings('legal.adviser.howGiven'), said: null, children: _record(context)),
        (
          title: strings('legal.adviser.log.title'),
          said: null,
          children: [
            LogPart(
              load: (page) => engagementsOf(desk).log(idOf(one['id']), page: page),
              row: (row) => adviserLogTile(strings, row),
            ),
          ],
        ),
      ]),
      if (const {'standing', 'not_begun'}.contains(one['state']))
        Panel(
          title: strings('legal.adviser.end.title'),
          note: strings('legal.adviser.end.note'),
          foot: ActRow([
            RecordAct.asking(
              strings('legal.adviser.end.title'),
              () => endEngagementSheet(strings, desk, one),
            ),
          ]),
        ),
    ];
  }

  Future<void> _open(BuildContext context, Widget page) async {
    await openPage<void>(context, page);
    if (context.mounted) await RecordPage.of(context).again();
  }

  /// What a signature of theirs still waits for, and the page on which that is put right.
  Widget? _cannotSign(BuildContext context) {
    final strings = Strings.of(context);
    final why = [for (final one in rowsOf(_meta['cannot_sign'])) ?saidIn(strings, one)];

    return why.isEmpty
        ? null
        : NoteBox(
            tone: Urgency.warning,
            title: strings('legal.adviser.vouch.cannotSign'),
            lines: why,
            action: LinkText(
              strings('legal.adviser.vouch.open'),
              onTap: () => _open(
                context,
                AdviserScreen(
                  auth: desk.auth,
                  filters: desk.filters,
                  id: idOf(mapOf(one['adviser'])['id']),
                ),
              ),
            ),
          );
  }

  /// A few of a list and the rest once somebody asks, so that the page stays one that is read.
  Widget _list(
    BuildContext context, {
    required String title,
    String? note,
    String empty = '',
    required List<Json> rows,
    required Widget Function(Json row) draw,
  }) => FirstFew(
    count: rows.length,
    most: 4,
    builder: (context, shown, more) => RowsCard(
      title: title,
      note: note,
      empty: empty,
      rows: [for (final row in rows.take(shown)) draw(row)],
      foot: more,
    ),
  );

  Widget _notes(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(one['notes']);

    return FirstFew(
      count: rows.length,
      most: 3,
      builder: (context, shown, more) => Panel(
        title: strings('legal.adviser.notes'),
        note: strings('legal.adviser.notesBody'),
        rows: [
          if (rows.isEmpty) PanelRow(children: [ProseText(strings('legal.adviser.note.none'))]),
          for (final row in rows.take(shown)) NoteTile(row),
          if (more.isNotEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 8),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: more),
            ),
        ],
        foot: !_stands
            ? null
            : ActRow([
                RecordAct.asking(
                  strings('legal.adviser.note.write'),
                  () => noteSheet(
                    strings,
                    mayMark: _can('legal.view_privileged'),
                    markMeans: saidIn(strings, _meta['privileged_notes']),
                    send: (body) => engagementsOf(desk).write(idOf(one['id']), body),
                  ),
                ),
              ]),
      ),
    );
  }

  /// A file made for them and handed to whoever makes it, who passes it on.
  Widget _pack(BuildContext context) {
    final strings = Strings.of(context);

    return Panel(
      title: strings('legal.adviser.pack.title'),
      note: strings('legal.adviser.pack.body'),
      foot: ActRow([RecordAct(strings('legal.adviser.pack.act'), () => makePack(context, desk))]),
    );
  }

  /// Who engaged them, and on whose approval.
  List<Widget> _record(BuildContext context) {
    final strings = Strings.of(context);

    return [
      Fact(strings('legal.adviser.engagedBy'), byAndAt(context, one['given_by'], one['given_at'])),
      if (one['approval_id'] case final request?)
        Fact(
          strings('legal.adviser.approval'),
          strings('legal.shared.approved', {'n': isolated('$request')}),
        ),
    ];
  }
}
