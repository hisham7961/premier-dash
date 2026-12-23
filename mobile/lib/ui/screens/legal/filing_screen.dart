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
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_period_screen.dart';
import 'compliance_pieces.dart' show StateChip;
import 'duty_pieces.dart' show linkerOf;
import 'filing_acts.dart';
import 'filing_pieces.dart';
import 'market_pieces.dart' show NothingYet, RecordRow, Rights, StandingLead;
import 'officer_pieces.dart' show OfficerMark;
import 'paper_pieces.dart';
import 'register_at_rest.dart';
import 'signing_pieces.dart';

const _views = ['says', 'documents', 'signing', 'authority'];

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
      next: (context, one, _) => FilingActs(context, desk, one).next,
      regions: (context, one, _) {
        final disclaimer = mapOf(mapOf(one['readiness'])['disclaimer']);

        return [
          RecordHead(
            title: inLanguage(strings, one['obligation'], one['obligation_ar']) ?? '',
            lines: [
              inLanguage(strings, one['period'], one['period_ar']),
              inLanguage(strings, one['legal_entity'], one['legal_entity_ar']),
            ],
          ),
          if (mapOrNull(one['register']) case final register?)
            RestNotice(register, StillTakes.filed),
          if (one['from_the_officer'] case final trace?)
            OfficerMark(trace, link: linkerOf(context, desk)),
          _Standing(desk: desk, one: one),
          _Parts(desk: desk, one: one, start: view),
          ProseText(
            inLanguage(strings, disclaimer['en'], disclaimer['ar']) ?? '',
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ];
      },
    );
  }
}

/// How the filing stands, and why in one sentence.
class _Standing extends StatelessWidget {
  const _Standing({required this.desk, required this.one});

  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final readiness = mapOf(one['readiness']);
    final holding = listOf(readiness['holding']);
    final requests = rowsOf(one['requests']);
    final waiting = mapOrNull(one['waiting']);
    final last = rowsOf(one['submissions']).firstOrNull;
    final standing = standingOf(one);
    final filed = isFiled(one);
    final due = dueOf(one);

    String said(String key, [Json? args]) => strings('legal.filing.$key', args);
    String day(Object? on) => isolated(formats.date('${on ?? ''}'));
    Json by(Json? row, [String who = 'decided_by', String when = 'decided_at']) => {
      'name': named(row?[who]),
      'date': day(row?[when]),
    };
    Json? signature(String operation) =>
        signedBy(one, operation) ??
        requests
            .where((row) => row['operation'] == operation && row['status'] == 'approved')
            .firstOrNull;

    // Sent back since the last time it was asked about, and not asked about again.
    final back = !filed && waiting == null && requests.firstOrNull?['status'] == 'rejected'
        ? requests.first
        : null;

    return StandingLead(
      label: said('stage'),
      // The register's own word for what is with the authority, so the list and the page agree.
      standing: filed || standing == 'approved'
          ? inLanguage(strings, one['status_label'], one['status_label_ar']) ?? ''
          : said('standing.$standing'),
      signal: standingSignal(standing),
      why: switch (standing) {
        'notReady' => strings.plural('legal.filing.why.open', holding.length),
        'ready' => said(holding.contains('closes') ? 'why.readyBooksOpen' : 'why.ready'),
        'askedReview' ||
        'askedApproval' => said('why.$standing', by(waiting, 'requested_by', 'requested_at')),
        'reviewedHeld' || 'reviewed' => said('why.$standing', by(signature(reviewAct))),
        'approved' || 'invalidated' => said('why.$standing', by(signature(approvalAct))),
        'submitted' => said('why.submitted', by(last, 'submitted_by', 'submitted_on')),
        'accepted' => said('why.accepted', {'date': day(last?['outcome_on'])}),
        'rejected' => said('why.rejected', {
          'date': day(last?['outcome_on']),
          'reason': written('${last?['outcome_reason'] ?? ''}'),
        }),
        _ => null,
      },
      notes: [
        if (waiting?['you_prepared_it'] == true) strings('legal.approval.youPreparedIt'),
        if (back != null) said('why.sentBack', {...by(back), 'reason': written('${back['note']}')}),
        if (answerToRead(last) != null) said('why.toRead'),
        if (filed && readiness['figures_moved'] == true) said('why.movedSince'),
        if (filed && holding.contains('closes')) said('why.booksOpenAgain'),
        if (one['supersedes_id'] != null)
          said('why.amends', {'reason': written('${one['amendment_reason']}')}),
        if (one['amended_by_id'] != null) said('why.amended'),
      ],
      facts: [
        if (one['amended_by_id'] case final later?)
          LinkText(said('why.openLater'), onTap: () => RecordPage.of(context).take({'id': later})),
        if (due != null)
          Fact(
            said('due'),
            day(due),
            note: filed ? null : daysAway(strings, due).text,
            tone: filed ? null : daysAway(strings, due).tone,
          ),
        Fact(
          said('authority'),
          isolated(inLanguage(strings, one['authority'], one['authority_ar']) ?? ''),
          note: inLanguage(strings, one['jurisdiction_name'], one['jurisdiction_name_ar']),
        ),
        Fact(said('form'), switch (inLanguage(strings, one['form'], one['form_ar']) ??
            one['form_code']) {
          final form? => isolated('$form'),
          null => said('noForm'),
        }, quiet: one['form'] == null && one['form_code'] == null),
        if (last?['reference'] case final reference?) Fact(said('reference'), named(reference)),
        Fact(said('books'), isolated(inLanguage(strings, one['company'], one['company_ar']) ?? '')),
        Fact(
          said('opened'),
          one['opened_by'] == null
              ? day(one['opened_at'])
              : said('openedBy', by(one, 'opened_by', 'opened_at')),
        ),
        if (FilingActs(context, desk, one).sendBack case final act?) ActRow([act]),
      ],
    );
  }
}

/// The parts of a filing, one at a time.
class _Parts extends StatefulWidget {
  const _Parts({required this.desk, required this.one, this.start});

  final Desk desk;
  final Json one;
  final String? start;

  @override
  State<_Parts> createState() => _PartsState();
}

class _PartsState extends State<_Parts> {
  /// The part its address names, else the one with an answer somebody has to read.
  late String _view = _views.contains(widget.start)
      ? widget.start!
      : rowsOf(widget.one['submissions']).any((row) => answerToRead(row) != null)
      ? 'authority'
      : _views.first;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = widget.one;
    final acts = FilingActs(context, widget.desk, one);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        ChoiceMenu<String>(
          value: _view,
          label: strings('legal.filing.view.label'),
          choices: [for (final view in _views) (view, strings('legal.filing.view.$view'))],
          onChanged: (view) {
            if (view != null) setState(() => _view = view);
          },
        ),
        ...switch (_view) {
          'documents' => [_Documents(one, acts: acts)],
          'signing' => [_Signatures(one)],
          'authority' => [
            _Authority(one, acts: acts),
            if (!isFiled(one)) _Sending(one, acts: acts),
            _Versions(one, acts: acts),
          ],
          _ => [
            if (mapOf(one['readiness'])['state'] == 'held') _Needs(one, desk: widget.desk),
            _Lines(one, acts: acts),
          ],
        },
      ],
    );
  }
}

/// The four things a filing needs before it can be approved, which of them it has, and what is
/// missing from the rest.
class _Needs extends StatelessWidget {
  const _Needs(this.one, {required this.desk});

  final Json one;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final readiness = mapOf(one['readiness']);
    String? message(Json reason) => inLanguage(strings, reason['message'], reason['message_ar']);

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

    return Panel(
      title: strings('legal.filing.needs.title'),
      rows: [
        for (final check in rowsOf(readiness['checks']))
          PanelRow(
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Padding(
                    padding: const EdgeInsets.only(top: 1),
                    child: Icon(
                      check['met'] == true
                          ? Icons.check_circle_rounded
                          : Icons.radio_button_unchecked_rounded,
                      size: 20,
                      color: check['met'] == true ? colors.positive : colors.muted,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 3,
                      children: [
                        Text(
                          strings('legal.filing.needs.${check['key']}'),
                          style: theme.textTheme.titleMedium?.copyWith(fontSize: 15),
                        ),
                        if (check['met'] != true)
                          for (final words in why(check).nonNulls)
                            ProseText(words, style: theme.textTheme.bodySmall),
                      ],
                    ),
                  ),
                ],
              ),
            ],
          ),
        for (final close in rowsOf(readiness['closes']))
          if (close['holds'] == true)
            RecordRow(
              title: isolated(inLanguage(strings, close['name'], close['name_ar']) ?? ''),
              end: Text(
                inLanguage(strings, close['status_label'], close['status_label_ar']) ?? '',
                style: theme.textTheme.bodyMedium,
              ),
              // The closing of a month is no part of an engagement.
              onTap: desk.fromOutside
                  ? null
                  : () async {
                      final record = RecordPage.of(context);
                      await openPage<void>(
                        context,
                        ClosingPeriodScreen(desk: desk, id: idOf(close['id'])),
                      );
                      if (record.mounted) await record.again();
                    },
            ),
      ],
    );
  }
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
    final theme = Theme.of(context);
    final filed = one['lines_are'] == 'as_filed';
    final withheld = mapOf(one['withheld']);
    String said(String key, [Json? args]) => strings('legal.filing.lines.$key', args);

    final foot = [
      if (mapOf(one['may'])['change'] == true) ...[
        acts.chooseForm,
        if (answersOf(one).isNotEmpty && nextOf(one) != FilingStep.fill) acts.fill(),
      ],
    ];

    return Panel(
      title: said('title'),
      note: one['lines'] == null
          ? null
          : said(
              filed
                  ? 'asFiled'
                  : one['form_definition_id'] == null
                  ? 'withoutForm'
                  : 'asNow',
            ),
      rows: [
        if (one['lines'] == null)
          NothingYet(inLanguage(strings, withheld['en'], withheld['ar']) ?? '')
        else
          for (final part in bySection(strings, rowsOf(one['lines']))) ...[
            if (part.title case final title?)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
                child: Semantics(
                  header: true,
                  child: Text(
                    title,
                    style: theme.textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w600),
                  ),
                ),
              ),
            for (final line in part.lines) _Line(line, filed: filed),
          ],
      ],
      foot: foot.isEmpty ? null : ActRow(foot),
    );
  }
}

class _Line extends StatelessWidget {
  const _Line(this.line, {required this.filed});

  final Json line;
  final bool filed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final settled = line['state'] == 'filled';
    final figure = line['type'] == 'money' || line['type'] == 'number';
    final name = Text(
      inLanguage(strings, line['label'], line['label_ar']) ?? '',
      style: theme.textTheme.bodyMedium,
    );
    final value = settled
        ? Text(
            fieldSaid(formats, line['type'], line) ?? '',
            style: theme.textTheme.bodyLarge?.copyWith(
              fontWeight: FontWeight.w600,
              fontFeatures: figure ? const [FontFeature.tabularFigures()] : null,
            ),
          )
        : Text(
            inLanguage(strings, line['state_label'], line['state_label_ar']) ?? '',
            style: theme.textTheme.bodyMedium?.copyWith(
              color: line['required'] == true
                  ? toneColor(context, Urgency.warning)
                  : PremierColors.of(context).muted,
              fontWeight: line['required'] == true ? FontWeight.w600 : null,
            ),
          );
    final differs = mapOrNull(line['differs_from']);

    return PanelRow(
      children: [
        // Words can run over several lines, and a figure never does.
        if (settled && !figure && line['type'] != 'date') ...[
          name,
          value,
        ] else
          FigureRow(start: name, end: value),
        // That somebody has to fill it in is what "not filled in" says.
        if (!settled && line['state'] != 'unanswered')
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
      final state = document['is_approved'] == true
          ? 'approved'
          : document['is_current'] == true
          ? 'current'
          : 'earlier';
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

    return Panel(
      title: said('title'),
      note: documents.isEmpty ? null : said('note'),
      rows: [
        if (documents.isEmpty) NothingYet(said('none')),
        for (final document in documents) row(document),
      ],
      foot: switch (saidOf(strings, one['document_needs'])) {
        final why? => ProseText(
          said('needs', {'why': why}),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        _ when mapOf(one['may'])['make_document'] == true && nextOf(one) != FilingStep.make =>
          ActRow([acts.makeDocument()]),
        _ => null,
      },
    );
  }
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

    return Panel(
      title: said('title'),
      rows: [
        if (requests.isEmpty) NothingYet(said('none')),
        for (final row in requests)
          SignatureRow(
            row,
            words: 'legal.filing.signing',
            name: said(row['operation'] == sendingAct ? 'sending' : stageOf(row['operation'])),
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
    List<String> asked(Json asking) {
      final heard = mapOrNull(asking['heard']);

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
          for (final why in rowsOf(heard['not_recorded_because']))
            inLanguage(strings, why['message'], why['message_ar']) ?? '',
        ],
        if (asking['ask_again_at'] case final next?)
          said(asking['asked_at'] == null ? 'asking.first' : 'asking.again', {
            'when': moment(next),
          }),
      ];
    }

    List<String> answer(Json row) => row['outcome'] == null
        ? [
            said(answerToRead(row) == null ? 'noAnswer' : 'noDecision'),
            ...asked(mapOf(row['asking'])),
          ]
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

    return Panel(
      title: said('title'),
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

        return Panel(
          title: said('title'),
          rows: [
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

    return Panel(
      title: said('title'),
      rows: [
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
