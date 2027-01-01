/// What is decided about a plan or a purchase, where it is looked at: the decision that waits for an
/// answer, the one that stands, and what this reader may do about either.
///
/// What waits is the request that also stands in the list of approvals. Here it is answered by whoever
/// has the thing itself in front of them, which includes those who do not work in the compliance
/// center. The rules are the web's (`resources/js/components/planning`).
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/duties.dart' show saidOf;
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/planning.dart';
import '../widgets/primitives.dart';
import 'legal/act_sheet.dart';
import 'legal/paper_pieces.dart';
import 'legal/request_words.dart';

/// What was written into a field that may be left empty.
String? typedIn(Object? answer) => switch ('${answer ?? ''}'.trim()) {
  '' => null,
  final words => words,
};

/// A decision that waits for an answer. What somebody approves is what the server showed them: its
/// fingerprint goes back with the answer, and another one is refused.
class WaitingRequest extends StatelessWidget {
  const WaitingRequest(
    this.waiting, {
    super.key,
    required this.send,
    required this.onChanged,
    this.about = const [],
  });

  /// The request as the server sends it beside the thing.
  final Json waiting;

  /// The answer is `approved`, `refused` or `withdrawn`.
  final Future<Object?> Function(String answer, String? note) send;

  /// It was answered, or it may no longer be as the page has it.
  final Future<void> Function() onChanged;

  /// What is asked, over who asked it, where the thing itself does not say so.
  final List<Widget> about;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = Theme.of(context).textTheme.bodySmall;
    final mayDecide = waiting['may_decide'] == true;
    final isMine = waiting['is_mine'] == true;

    // Refused, it may be that somebody else was quicker or that what was asked has moved. The page is
    // read again, and the reason stays beside what stands now.
    Future<String> answer(String how, [String? note]) async {
      try {
        await send(how, note);
      } on ApiException catch (cause) {
        if (const {404, 409, 422}.contains(cause.status)) onChanged().ignore();
        rethrow;
      }

      return how;
    }

    Future<String> press(String how) async {
      try {
        return await answer(how);
      } on ApiException catch (cause) {
        // It leaves the page, and would take the reason with it.
        if (cause.status == 404 && context.mounted) {
          sayDone(context, refusalsOf(strings, cause).first);
        }
        rethrow;
      }
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 3,
      children: [
        ...about,
        for (final line in requestHistory(strings, waiting)) ProseText(line, style: quiet),
        if (waiting['request_note'] case final note?) QuoteText('$note'),
        if (!mayDecide)
          ProseText(
            saidOf(strings, waiting['why_not_yours']) ??
                strings(
                  waiting['needs_somebody_else'] == true
                      ? 'legal.approval.needsSomebodyElse'
                      : 'legal.approval.notYours',
                ),
            style: quiet,
          ),
        if (mayDecide || isMine)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: ActRow(
              [
                if (mayDecide)
                  RecordAct(
                    strings('legal.approval.approve'),
                    () => press('approved'),
                    primary: true,
                  ),
                // Whoever asked takes it back. Anybody else says no to it, and may say why.
                if (isMine)
                  RecordAct(
                    strings('legal.approval.withdraw'),
                    () => press('withdrawn'),
                    quiet: true,
                  )
                else
                  RecordAct.asking(
                    strings('legal.approval.reject'),
                    () => FormSheet(
                      title: strings('planning.refuse'),
                      action: strings('legal.approval.reject'),
                      asks: (_) => [FormAsk.words('note', strings('planning.why'), lines: 3)],
                      send: (answers) => answer('refused', typedIn(answers['note'])),
                    ),
                  ),
              ],
              done: (how) {
                sayDone(context, strings('planning.$how'));

                return onChanged();
              },
            ),
          ),
      ],
    );
  }
}

/// A quantity has places after the point only where it has a part of one, on the page and in its sheets.
String quantityOf(Object figure, String? unit) {
  final raw = '$figure';
  final said = raw.contains('.') ? raw.replaceFirst(RegExp(r'\.?0+$'), '') : raw;
  return isolated([said, if (unit != null && unit.isNotEmpty) unit].join(' '));
}

/// What is decided about buying one product, and what waits to be.
///
/// A decision holds for the quantity it was taken for. Where the suggestion has moved since, the page
/// says what it is now and leaves the decision as it was. Nothing here writes to Odoo: it is kept that
/// somebody decided, and ordering is done elsewhere.
class BuyingDecision extends StatelessWidget {
  const BuyingDecision(
    this.row, {
    super.key,
    required this.planning,
    required this.mayDecide,
    required this.takesTwo,
    required this.onChanged,
  });

  final ReorderRow row;
  final PlanningRepository planning;
  final bool mayDecide;

  /// Whether somebody else has to approve what is decided.
  final bool takesTwo;

  /// Something was decided, or the figures were no longer the ones on the page.
  final Future<void> Function() onChanged;

  /// What anybody decided and did not take back.
  Json? get _stands => row.decision?['status'] == 'cleared' ? null : row.decision;

  List<String> get _acts {
    if (row.waiting != null || !mayDecide) return const [];
    // A purchase is decided on where one is suggested. What stands can be taken back at any time.
    final buy = [if (row.actionable) 'approved'];

    return switch (_stands?['status']) {
      'approved' => ['ordered', if (row.movedTo != null) ...buy, 'cleared'],
      'ordered' || 'rejected' => [...buy, 'cleared'],
      _ when row.actionable => ['approved', if (!takesTwo) 'ordered', 'rejected'],
      _ => const [],
    };
  }

  /// What was approved is ordered at the quantity it was approved for. Everything else is about the
  /// one on the page.
  String? _figureFor(String act) {
    final stands = _stands;

    return act == 'ordered' && stands?['status'] == 'approved'
        ? mapOf(stands!['decided_against'])['quantity']?.toString()
        : row.suggestedQuantity;
  }

  Future<Json> _send(String status, {String? figure, String? note, String? reference}) async {
    try {
      return await planning.decideReorder(
        company: row.companyId,
        product: row.productId,
        status: status,
        againstQuantity: figure,
        note: note,
        reference: reference,
      );
    } on ApiException catch (cause) {
      // The suggestion moved while the page was open. The reason stays, beside the figure as it is
      // now.
      if (cause.status == 409) onChanged().ignore();
      rethrow;
    }
  }

  /// The answer to a request that waits: the same address, with the fingerprint of what was read.
  Future<Json> _answer(String how, String? note) => planning.decideReorder(
    company: row.companyId,
    product: row.productId,
    status: switch (how) {
      'approved' => 'approved',
      'refused' => 'rejected',
      _ => 'cleared',
    },
    note: note,
    seenDigest: how == 'withdrawn' ? null : '${row.waiting?['payload_digest']}',
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final quiet = theme.textTheme.bodySmall;
    final formats = Formats(strings.locale.languageCode);
    final (stands, waiting, acts) = (_stands, row.waiting, _acts);
    if (stands == null && waiting == null && acts.isEmpty) return const SizedBox.shrink();

    String quantity(Object figure) => quantityOf(figure, row.unit);
    // The words with the quantity in them, or those for one that nobody could work out.
    String withQuantity(String key, Object? figure) => figure == null
        ? strings('reorder.${key}Plain')
        : strings('reorder.$key', {'what': quantity(figure)});
    Widget what(String words) => ProseText(words, style: theme.textTheme.titleSmall);
    Widget line(String key, Json args) => ProseText(strings('reorder.$key', args), style: quiet);

    final asked = mapOrNull(waiting?['asked']);
    final suggested = row.suggestedQuantity;

    // Everything but a plain yes may be told something: the number of the order, or why not.
    Widget sheet(String act) {
      final figure = act == 'cleared' ? null : _figureFor(act);
      final product = isolated(row.product);

      return FormSheet(
        title: strings('reorder.record.$act'),
        action: strings('reorder.record.$act'),
        body: figure == null
            ? product
            : strings('reorder.actOn', {'product': product, 'what': quantity(figure)}),
        asks: (_) => [
          if (act == 'ordered')
            FormAsk.words(
              'reference',
              strings('reorder.yourReference'),
              hint: strings('reorder.yourReferenceHint'),
            ),
          FormAsk.words('note', strings('reorder.note'), lines: 3),
        ],
        send: (answers) async {
          await _send(
            act,
            figure: figure,
            note: typedIn(answers['note']),
            reference: typedIn(answers['reference']),
          );

          return act;
        },
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        const Padding(padding: EdgeInsets.only(top: 12), child: Divider(height: 1)),
        if (stands != null)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 3,
            children: [
              what(
                withQuantity(
                  'stands.${stands['status']}',
                  mapOf(stands['decided_against'])['quantity'],
                ),
              ),
              line('by', {
                'who': named(stands['decided_by_name']),
                'when': isolated(formats.date('${stands['decided_at']}')),
              }),
              if (stands['reference'] case final reference?)
                line('reference', {'what': named(reference)}),
              // Beside a request it is said of that one, which is what is about to be decided.
              if (row.movedTo case final now? when waiting == null)
                line('nowAsks', {'what': quantity(now)}),
              if (stands['note'] case final note?) QuoteText('$note'),
            ],
          ),
        if (waiting != null)
          WaitingRequest(
            waiting,
            send: _answer,
            onChanged: onChanged,
            about: [
              what(
                asked == null
                    ? strings('reorder.waits.unsaid')
                    : withQuantity('waits.${asked['decision']}', asked['quantity']),
              ),
              if (asked?['quantity'] != null &&
                  suggested != null &&
                  asked!['quantity'] != suggested)
                line('nowAsks', {'what': quantity(suggested)}),
              if (asked?['reference'] case final reference?)
                line('reference', {'what': named(reference)}),
            ],
          ),
        if (acts.isNotEmpty)
          ActRow(
            [
              for (final (at, act) in acts.indexed)
                if (act == 'approved')
                  RecordAct(
                    strings(takesTwo ? 'reorder.ask' : 'reorder.record.approved'),
                    () async {
                      final answer = await _send('approved', figure: suggested);

                      return mapOf(answer['data'])['waiting'] == null ? 'approved' : 'waits';
                    },
                    primary: at == 0,
                    quiet: at > 0,
                  )
                else
                  RecordAct.asking(strings('reorder.record.$act'), () => sheet(act), quiet: at > 0),
            ],
            done: (what) {
              sayDone(context, strings('reorder.recorded.$what'));

              return onChanged();
            },
          ),
        if (takesTwo && acts.contains('approved'))
          ProseText(strings('reorder.askWhy'), style: quiet),
      ],
    );
  }
}
