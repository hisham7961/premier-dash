/// One filing: how it stands and what comes next, what it says, its documents, who signed them, and
/// what was handed in and heard back.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/filings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice, Swipe;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_period_screen.dart';
import 'compliance_pieces.dart' show StateChip;
import 'duty_pieces.dart' show linkerOf;
import 'filing_acts.dart';
import 'filing_lead.dart';
import 'filing_pieces.dart';
import 'market_pieces.dart' show NothingYet, RecordRow, Rights;
import 'officer_pieces.dart' show OfficerMark;
import 'paper_pieces.dart';
import 'register_at_rest.dart';
import 'signing_pieces.dart';

/// The parts an address may name besides what the filing says.
const _views = ['documents', 'signing', 'authority'];

class FilingScreen extends StatelessWidget {
  const FilingScreen({super.key, required this.desk, required this.id, this.view});

  final Desk desk;
  final int id;

  /// The part of it to open on, as an address names it.
  final String? view;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.filing.title'),
      load: () => desk.filings.one(id),
      words: () async => const {},
      notFound: (title: strings('legal.filing.notHere'), body: strings('legal.filing.notHereBody')),
      open: (other) => FilingScreen(desk: desk, id: other),
      hasSides: true,
      regions: (context, one, _) {
        final acts = FilingActs(context, desk, one);
        final trace = one['from_the_officer'];
        final kept = _Kept(one, acts: acts, start: view);

        return [
          Sides([
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: FilingLead(context, desk, one).pieces,
            ),
            if (mapOrNull(one['register']) case final register?)
              RestNotice(register, StillTakes.filed),
            if (trace != null) OfficerMark(trace, link: linkerOf(context, desk)),
            if (mapOf(one['readiness'])['state'] == 'held') Aside(_Needs(one, desk: desk)),
            // The part an address names, or an answer somebody has to read, comes before what the filing says.
            if (kept.opens != null) Aside(kept),
            _Lines(one, acts: acts),
            if (kept.opens == null) Aside(kept),
          ]),
        ];
      },
    );
  }
}

/// What is kept of the filing, each behind a line that says what it comes to: its documents, who signed it, what was handed
/// in and answered with its versions, and whose it is. The one its address names stands open, else the one with an answer
/// somebody has to read.
class _Kept extends StatelessWidget {
  const _Kept(this.one, {required this.acts, this.start});

  final Json one;
  final FilingActs acts;
  final String? start;

  String? get opens => _views.contains(start)
      ? start
      : rowsOf(one['submissions']).any((row) => answerToRead(row) != null)
      ? 'authority'
      : null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key, [Json? args]) => strings('legal.filing.$key', args);
    String day(Object? on) => isolated(formats.date('${on ?? ''}'));
    final handed = rowsOf(one['submissions']);
    final open = opens;
    final document = rowsOf(one['documents']).firstOrNull;
    final asked = rowsOf(one['requests']).firstOrNull;
    final last = handed.firstOrNull;
    final none = strings('legal.shared.nothingRecorded');
    final disclaimer = mapOf(mapOf(one['readiness'])['disclaimer']);

    final parts = [
      (
        'documents',
        said('view.documents'),
        document == null
            ? none
            : together(strings, [
                documentName(strings, document),
                amidLine(said('documents.standing.${_stateOf(document)}')),
              ]),
        [_Documents(one, acts: acts)],
      ),
      (
        'signing',
        said('view.signing'),
        asked == null
            ? none
            : together(strings, [
                said('signing.${_signedAs(asked)}'),
                amidLine(
                  said(
                    'signing.status.${asked['taken_back'] == null ? asked['status'] : 'taken_back'}',
                  ),
                ),
              ]),
        [_Signatures(one)],
      ),
      (
        'authority',
        said('view.authority'),
        last == null
            ? none
            : together(strings, [
                said('authorityPart.handedIn', {'date': day(last['submitted_on'])}),
                amidLine(said('authorityPart.outcome.${_answerOf(last)}')),
              ]),
        [
          _Authority(one, acts: acts),
          if (!isFiled(one)) _Sending(one, acts: acts),
          _Versions(one, acts: acts),
        ],
      ),
      (
        'facts',
        said('one'),
        inLanguage(strings, one['form'], one['form_ar']) ?? '${one['form_code'] ?? said('noForm')}',
        [_Facts(one)],
      ),
    ];

    return Tile(
      padding: EdgeInsets.zero,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (n, (key, name, about, within)) in parts.indexed) ...[
            if (n > 0) const RowLine(),
            FoldedPart(
              key: ValueKey('$key/${key == open}'),
              title: name,
              said: about,
              rows: true,
              open: key == open,
              children: within,
            ),
          ],
          // What an approval here does not do.
          if (inLanguage(strings, disclaimer['en'], disclaimer['ar']) case final words?) ...[
            const RowLine(),
            _Small(words),
          ],
        ],
      ),
    );
  }
}

String _stateOf(Json document) => document['is_approved'] == true
    ? 'approved'
    : document['is_current'] == true
    ? 'current'
    : 'earlier';

String _signedAs(Json request) =>
    request['operation'] == sendingAct ? 'sending' : stageOf(request['operation']);

String _answerOf(Json submission) =>
    '${submission['outcome'] ?? (answerToRead(submission) != null ? 'unread' : 'waiting')}';

/// Which form it is on, whose books it is made from, and who opened it.
class _Facts extends StatelessWidget {
  const _Facts(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key, [Json? args]) => strings('legal.filing.$key', args);
    String day(Object? on) => isolated(formats.date('${on ?? ''}'));
    final due = dueOf(one);
    final form = inLanguage(strings, one['form'], one['form_ar']) ?? one['form_code'];

    return PanelRow(
      children: [
        // Until it is handed in its day stands large at the head of the page.
        if (due != null && isFiled(one)) Fact(said('due'), day(due)),
        Fact(said('form'), form == null ? said('noForm') : isolated('$form'), quiet: form == null),
        Fact(said('books'), isolated(inLanguage(strings, one['company'], one['company_ar']) ?? '')),
        Fact(
          said('opened'),
          one['opened_by'] == null
              ? day(one['opened_at'])
              : said('openedBy', {'name': named(one['opened_by']), 'date': day(one['opened_at'])}),
        ),
      ],
    );
  }
}

/// What the filing still needs before it can be approved: each thing that is missing with what is wrong and the way to put
/// it right, and in one line what it has already.
class _Needs extends StatelessWidget {
  const _Needs(this.one, {required this.desk});

  final Json one;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final readiness = mapOf(one['readiness']);
    final checks = rowsOf(readiness['checks']);
    String? message(Json reason) => inLanguage(strings, reason['message'], reason['message_ar']);
    String need(Json check) => strings('legal.filing.needs.${check['key']}');

    /// What each missing thing says for itself. The lines below name the fields, and the closes
    /// have pages of their own.
    List<String?> why(Json check) {
      final reasons = rowsOf(check['reasons']);

      return switch (check['key']) {
        'fields' when one['lines'] != null => [
          strings.plural('legal.filing.needs.openFields', reasons.length),
        ],
        'validation' when reasons.firstOrNull?['code'] == 'nothing_to_check' => const [],
        'closes' => [
          for (final reason in reasons)
            if (reason['code'] == 'never_closed') message(reason),
        ],
        _ => [for (final reason in reasons) message(reason)],
      };
    }

    Widget closing(Json close) => EntryRow(
      name: isolated(inLanguage(strings, close['name'], close['name_ar']) ?? ''),
      about: inLanguage(strings, close['status_label'], close['status_label_ar']),
      goesOn: !desk.fromOutside,
      // The closing of a month is no part of an engagement.
      onTap: desk.fromOutside
          ? null
          : () async {
              final record = RecordPage.of(context);
              await openPage<void>(context, ClosingPeriodScreen(desk: desk, id: idOf(close['id'])));
              if (record.mounted) await record.again();
            },
    );

    final missing = [
      for (final check in checks)
        if (check['met'] != true) check,
    ];
    final met = [
      for (final check in checks)
        if (check['met'] == true) need(check),
    ];

    return RowPanel(
      title: strings('legal.filing.needs.title'),
      foot: met.isEmpty
          ? null
          : Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [
                Icon(Signs.checkCircle, size: 20, color: context.hues.teal.ink),
                Expanded(
                  child: ProseText(
                    together(strings, [met.first, ...met.skip(1).map(amidLine)]),
                    style: context.type.bodySmall,
                  ),
                ),
              ],
            ),
      children: [
        for (final check in missing)
          EntryRow(
            lead: const _Open(),
            name: need(check),
            about: switch (why(check).nonNulls.join('\n')) {
              '' => null,
              final words => words,
            },
          ),
        // One of the books it is made from can hold it after it was the last thing missing.
        for (final close in rowsOf(readiness['closes']))
          if (close['holds'] == true) closing(close),
      ],
    );
  }
}

/// The sign of what is not there yet, hatched as the step that waits for it.
class _Open extends StatelessWidget {
  const _Open();

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: 20,
    child: Hatched(
      radius: BorderRadius.circular(Corner.mark),
      step: 4,
      color: context.hues.sky.hue,
    ),
  );
}

/// What the filing says, field by field, in the order its form gives them.
///
/// A field nobody has settled says why where its value would be. Once the filing was handed in the
/// values are the ones that were, and what the books say now stands beside any that differs.
class _Lines extends StatelessWidget {
  const _Lines(this.one, {required this.acts});

  final Json one;
  final FilingActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final filed = one['lines_are'] == 'as_filed';
    final withheld = mapOf(one['withheld']);
    String said(String key, [Json? args]) => strings('legal.filing.lines.$key', args);

    final foot = [
      if (mapOf(one['may'])['change'] == true) ...[
        if (answersOf(one).isNotEmpty && nextOf(one) != FilingStep.fill) acts.fill(),
        acts.chooseForm,
      ],
    ];

    return RowPanel(
      title: said('title'),
      about: one['lines'] == null
          ? null
          : said(
              filed
                  ? 'asFiled'
                  : one['form_definition_id'] == null
                  ? 'withoutForm'
                  : 'asNow',
            ),
      foot: foot.isEmpty ? null : ActRow(foot),
      children: [
        if (one['lines'] == null)
          ProseText(inLanguage(strings, withheld['en'], withheld['ar']) ?? '')
        else
          for (final part in bySection(strings, rowsOf(one['lines'])))
            if (part.title != null && part.lines.length > 1 && part.lines.every(_isPlain))
              FoldRow(
                name: part.title!,
                about: together(strings, [
                  for (final line in part.lines) isolated('${line['value']}'),
                ]),
                isAboutKept: false,
                within: (_) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final line in part.lines) _Line(line, filed: filed)],
                ),
              )
            else ...[
              if (part.title case final title? when title.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.only(top: Space.three, bottom: Space.one),
                  child: Semantics(
                    header: true,
                    child: Text(title, style: context.type.titleSmall),
                  ),
                ),
              for (final line in part.lines) _Line(line, filed: filed),
            ],
      ],
    );
  }
}

/// Who the business is: words that are settled, say nothing of a day or a figure and differ from nothing. A part of the
/// form that holds these alone is read in one line.
bool _isPlain(Json line) =>
    line['type'] == 'text' &&
    line['state'] == 'filled' &&
    line['source'] != 'answer' &&
    line['differs_from'] == null &&
    line['days'] == null &&
    line['basis'] == null;

class _Line extends StatelessWidget {
  const _Line(this.line, {required this.filed});

  final Json line;
  final bool filed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = context.type.bodySmall;
    final settled = line['state'] == 'filled';
    final figure = line['type'] == 'money' || line['type'] == 'number';
    final name = Text(
      inLanguage(strings, line['label'], line['label_ar']) ?? '',
      style: context.type.bodyMedium,
    );
    final value = settled
        ? Text(
            fieldSaid(formats, line['type'], line) ?? '',
            style: figure
                ? FigureSize.row.style(context)
                : context.type.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
          )
        : Text(
            inLanguage(strings, line['state_label'], line['state_label_ar']) ?? '',
            style: context.type.bodyMedium?.copyWith(
              color: line['required'] == true
                  ? toneColor(context, Urgency.warning)
                  : context.shades.text3,
              fontWeight: line['required'] == true ? FontWeight.w600 : null,
            ),
          );
    final differs = mapOrNull(line['differs_from']);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          // Words can run over several lines, and a figure never does.
          if (settled && !figure && line['type'] != 'date') ...[
            name,
            value,
          ] else
            FigureRow(start: name, end: value),
          // That somebody has to fill it in is what "not filled in" says.
          if (!settled && (line['state'] != 'unanswered' || line['explains'] == true))
            if (inLanguage(strings, line['why'], line['why_ar']) case final why?)
              ProseText(why, style: small),
          if (inLanguage(strings, line['days'], line['days_ar']) case final days?)
            ProseText(strings('legal.filing.lines.of', {'days': days}), style: small),
          if (inLanguage(strings, line['basis'], line['basis_ar']) case final basis?)
            ProseText(basis, style: small),
          if (differs != null)
            SaidText((
              text: strings(
                filed ? 'legal.filing.lines.nowSays' : 'legal.filing.lines.documentSays',
                {
                  'value':
                      fieldSaid(formats, line['type'], differs) ??
                      strings('legal.filing.lines.nothing'),
                },
              ),
              tone: Urgency.warning,
            )),
        ],
      ),
    );
  }
}

/// Every document made from the filing, the latest first: what it is, what its checks said, and
/// the file itself.
class _Documents extends StatelessWidget {
  const _Documents(this.one, {required this.acts});

  final Json one;
  final FilingActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final documents = rowsOf(one['documents']);
    String said(String key, [Json? args]) => strings('legal.filing.documents.$key', args);

    Widget row(Json document) {
      final validation = mapOf(document['validation']);
      final state = _stateOf(document);
      final taxonomy = inLanguage(strings, document['taxonomy'], document['taxonomy_ar']);
      final checked = said('checked', {
        'outcome': inLanguage(strings, validation['outcome_label'], validation['outcome_label_ar']),
        'by': named(validation['checked_by']),
      });

      return RecordRow(
        title: documentName(strings, document),
        end: StateChip(
          said('standing.$state'),
          state == 'approved' ? Signal.positive : Signal.none,
        ),
        lines: [
          inLanguage(strings, document['class_label'], document['class_label_ar']),
          said('made', {
            'name': named(document['made_by']),
            'date': isolated(formats.dateTime('${document['made_at'] ?? ''}')),
            'size': isolated(formats.fileSize((document['bytes'] as num?)?.toInt())),
          }),
          if (taxonomy != null) said('writtenIn', {'taxonomy': named(taxonomy)}),
        ],
        children: [
          SaidText((
            text: checked,
            tone: const ['invalid', 'incomplete'].contains(validation['outcome'])
                ? Urgency.danger
                : null,
          )),
          // Whether a file in the authority's own layout was held against the authority's schema.
          if (inLanguage(strings, validation['schema_label'], validation['schema_label_ar'])
              case final held?)
            ProseText(held, style: Theme.of(context).textTheme.bodySmall),
          for (final finding in rowsOf(validation['findings']))
            ProseText(
              inLanguage(strings, finding['message'], finding['message_ar']) ?? '',
              style: Theme.of(context).textTheme.bodySmall,
            ),
          // The lines a document in a taxonomy or a layout does not report, each with why.
          if (rowsOf(validation['left_out']) case final leftOut when leftOut.isNotEmpty)
            FoldedPart(
              title: strings.plural('legal.filing.documents.leftOut', leftOut.length),
              inset: 0,
              children: [
                for (final line in leftOut)
                  ProseText(
                    [
                      inLanguage(strings, line['label'], line['label_ar']),
                      inLanguage(strings, line['why'], line['why_ar']),
                    ].nonNulls.join(': '),
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
              ],
            ),
          if (document['withheld'] == true)
            ProseText(
              [said('withheld'), ?saidOf(strings, document['withheld_because'])].join('. '),
              style: Theme.of(context).textTheme.bodySmall,
            )
          else if (document['download_url'] == null)
            ProseText(said('gone'), style: Theme.of(context).textTheme.bodySmall)
          else if (acts.desk.mayTakeCopies)
            ActRow([
              RecordAct(
                said('download'),
                () => shareFile(
                  context,
                  acts.desk,
                  acts.desk.filings.documentFile(idOf(document['id'])),
                  'filing-${one['id']}-${document['id']}.${document['format']}',
                ),
              ),
            ]),
        ],
      );
    }

    return _Rows(
      foot: _documentFoot(context, strings),
      rows: [
        if (documents.isEmpty) NothingYet(said('none')) else _Small(said('note')),
        for (final document in documents) row(document),
      ],
    );
  }

  /// What has to be there before one can be made, or the act that makes it.
  Widget? _documentFoot(BuildContext context, Strings strings) =>
      switch (saidOf(strings, one['document_needs'])) {
        final why? => ProseText(
          strings('legal.filing.documents.needs', {'why': why}),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        _ when mapOf(one['may'])['make_document'] == true && nextOf(one) != FilingStep.make =>
          ActRow([acts.makeDocument()]),
        _ => null,
      };
}

/// The rows of one part that lies folded, and what stands under them.
class _Rows extends StatelessWidget {
  const _Rows({required this.rows, this.foot});

  final List<Widget> rows;
  final Widget? foot;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final row in rows) row,
      if (foot case final last?) PanelRow(children: [last]),
    ],
  );
}

/// The name of a second matter within one part.
class _SubHead extends StatelessWidget {
  const _SubHead(this.words);

  final String words;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(18, Space.three, 18, 0),
    child: Semantics(header: true, child: Text(words, style: context.type.titleSmall)),
  );
}

class _Small extends StatelessWidget {
  const _Small(this.words);

  final String words;

  @override
  Widget build(BuildContext context) =>
      PanelRow(children: [ProseText(words, style: context.type.bodySmall)]);
}

/// Everything that was asked and signed on the filing, and which document each covers.
class _Signatures extends StatelessWidget {
  const _Signatures(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final requests = rowsOf(one['requests']);
    String said(String key) => strings('legal.filing.signing.$key');

    return _Rows(
      rows: [
        if (requests.isEmpty) NothingYet(said('none')),
        for (final row in requests)
          SignatureRow(
            row,
            words: 'legal.filing.signing',
            name: said(_signedAs(row)),
            stands: row['operation'] == sendingAct ? null : row['stands'] == true,
          ),
      ],
    );
  }
}

/// What was handed to the authority, by whom and as what, and what it answered.
class _Authority extends StatelessWidget {
  const _Authority(this.one, {required this.acts});

  final Json one;
  final FilingActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final may = mapOf(one['may']);
    final handed = rowsOf(one['submissions']);
    String said(String key, [Json? args]) => strings('legal.filing.authorityPart.$key', args);
    String day(Object? on) => isolated(formats.date('${on ?? ''}'));
    String moment(Object? at) => isolated(formats.dateTime('${at ?? ''}'));
    String paper(Object? row) => named(
      inLanguage(strings, mapOf(row)['title'], mapOf(row)['title_ar']) ??
          strings('legal.filing.paper.withheld'),
    );

    /// What came of asking the authority's own system, for one that was sent from here. An answer
    /// nobody could take for a decision is shown as it came.
    List<String> asked(Json row) {
      final asking = mapOf(row['asking']);
      final heard = answerToRead(row);

      return [
        if (asking['asked_at'] case final last?)
          said(asking['asked_by'] == null ? 'asking.byItself' : 'asking.by', {
            'when': moment(last),
            'name': named(asking['asked_by']),
            'came': inLanguage(strings, asking['came_to_label'], asking['came_to_label_ar']) ?? '',
          }),
        if (heard != null) ...[
          said(heard['said'] == null ? 'asking.heardNothing' : 'asking.heard', {
            'when': moment(heard['at']),
            'said': written('${heard['said'] ?? ''}'),
          }),
          if (heard['dated'] case final date?) said('asking.dated', {'date': written('$date')}),
          if (heard['reason'] case final why?) said('asking.because', {'reason': written('$why')}),
          ...notTakenBecause(strings, row),
        ],
        if (asking['ask_again_at'] case final next?)
          said(asking['asked_at'] == null ? 'asking.first' : 'asking.again', {
            'when': moment(next),
          }),
      ];
    }

    List<String> answer(Json row) => row['outcome'] == null
        ? [said(answerToRead(row) == null ? 'noAnswer' : 'noDecision'), ...asked(row)]
        : [
            said('answered.${row['outcome']}', {'date': day(row['outcome_on'])}),
            if (row['outcome_source'] == 'authority_evidence' && row['outcome_paper'] != null)
              said('fromPaper', {'paper': paper(row['outcome_paper'])})
            else
              said(
                row['outcome_source'] != 'authority_evidence'
                    ? 'asTold'
                    // Nobody recorded what this platform heard by itself.
                    : row['outcome_recorded_by'] == null
                    ? 'fromSystemItself'
                    : 'fromSystem',
                {
                  'name': named(row['outcome_recorded_by']),
                  'date': day(row['outcome_recorded_at']),
                },
              ),
          ];

    StateChip standing(Json row) => switch (row['outcome']) {
      final outcome? => StateChip(said('outcome.$outcome'), statusSignal(outcome)),
      _ when answerToRead(row) != null => StateChip(said('outcome.unread'), Signal.warning),
      _ => StateChip(said('outcome.waiting'), Signal.none),
    };

    Widget submission(Json row) {
      final made = rowsOf(one['documents'])
          .where((document) => document['id'] == row['document_id'])
          .firstOrNull;

      return RecordRow(
        title: said('handedIn', {'date': day(row['submitted_on'])}),
        end: standing(row),
        lines: [
          said(row['channel'] == 'connector' ? 'sentBy' : 'by', {
            'name': named(row['submitted_by']),
          }),
          if (made != null) said('what', {'document': documentName(strings, made)}),
          if (row['nothing_to_show'] == true) said('hadNeither'),
          if (row['reference'] case final reference?)
            said('under', {'reference': named(reference)})
          else if (row['nothing_to_show'] != true)
            said('noReference'),
          if (row['receipt'] case final receipt?)
            said('receipt', {'paper': paper(receipt)})
          else if (row['nothing_to_show'] != true)
            said('noReceipt'),
          if (row['note'] != null) written('${row['note']}'),
          ...answer(row),
        ],
        children: [
          if (row['outcome_reason'] case final reason?) QuoteText('$reason'),
          if ([
                if (mapOf(row['asking'])['may_ask'] == true) acts.askAbout(row),
                if (acts.desk.auth.may('tax.prepare_returns') && row['receipt'] == null)
                  acts.addReceipt(row),
                if (may['record_outcome'] == true &&
                    row['outcome'] == null &&
                    nextOf(one) != FilingStep.outcome)
                  acts.recordAnswer(submission: row),
              ]
              case final offered when offered.isNotEmpty)
            ActRow(offered),
        ],
      );
    }

    return _Rows(
      rows: [
        if (handed.isEmpty)
          NothingYet(
            said(switch (standingOf(one)) {
              'approved' => 'notYet',
              'invalidated' => 'fallen',
              _ => 'none',
            }),
          ),
        for (final row in handed) submission(row),
      ],
      foot: may['record_submission'] == true && nextOf(one) != FilingStep.handIn
          ? ActRow([acts.handIn()])
          : null,
    );
  }
}

/// Whether this platform could hand the filing over itself, and everything that is missing for it.
class _Sending extends StatelessWidget {
  const _Sending(this.one, {required this.acts});

  final Json one;
  final FilingActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.filing.sending.$key');

    return AsyncSection<Json>(
      key: ValueKey('${one['id']}/${one['status']}/${listOf(one['requests']).length}'),
      title: said('title'),
      load: () => acts.desk.filings.sending(idOf(one['id'])),
      builder: (context, gate) {
        final missing = rowsOf(gate['missing']);
        final approves = one['register'] == null && acts.desk.auth.may('tax.approve_returns');
        // Everything but the approval that sending needs of its own is in place.
        final askable =
            approves &&
            missing.isNotEmpty &&
            missing.every((row) => row['code'] == 'sending_not_approved');
        // It leaves this platform, which takes the permission for that as well as the one for returns.
        final sendable = approves && missing.isEmpty && acts.desk.auth.may('legal.approve_actions');

        return _Rows(
          rows: [
            _SubHead(said('title')),
            NothingYet(said(missing.isEmpty ? 'ready' : 'not')),
            for (final row in missing)
              PanelRow(
                children: [
                  ProseText(
                    inLanguage(strings, row['message'], row['message_ar']) ?? '',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ],
              ),
          ],
          foot: askable || sendable
              ? ActRow([if (askable) acts.askToSend else acts.sendFromHere])
              : null,
        );
      },
    );
  }
}

/// Every version of the filing, the latest first.
class _Versions extends StatelessWidget {
  const _Versions(this.one, {required this.acts});

  final Json one;
  final FilingActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final versions = rowsOf(one['versions']);
    final mayAmend = mapOf(one['may'])['amend'] == true;
    String said(String key, [Json? args]) => strings('legal.filing.versions.$key', args);

    if (versions.length < 2 && !mayAmend) return const SizedBox.shrink();

    return _Rows(
      rows: [
        _SubHead(said('title')),
        for (final row in versions.reversed)
          RecordRow(
            title: strings('legal.filing.versionOf', {'n': isolated('${row['version']}')}),
            end: StateChip(
              inLanguage(strings, row['status_label'], row['status_label_ar']) ?? '',
              statusSignal(row['status']),
            ),
            lines: [
              said(row['version'] == 1 ? 'original' : 'opened', {
                'date': isolated(formats.date('${row['opened_at'] ?? ''}')),
              }),
              if (row['id'] == one['id']) said('this'),
            ],
            onTap: row['id'] == one['id']
                ? null
                : () => RecordPage.of(context).take({'id': row['id']}),
            children: [if (row['reason'] case final reason?) QuoteText('$reason')],
          ),
      ],
      foot: mayAmend ? ActRow([acts.amend]) : null,
    );
  }
}
