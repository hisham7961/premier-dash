/// What was read in the document an entry rests on, beside what the entry says, and an entry begun
/// from the paper of a contract.
///
/// Nothing read is in the entry until somebody takes it over. A date or a choice goes straight into
/// its field. A clause opens the form of its own register, filled in with what the clause says, and
/// what it does not say is left for the person to answer.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'paper_pieces.dart' show Desk, FoldedPart, LinkText, ReadRow;

/// Puts the form of the register of contracts, begun with the days and the parties read in the paper
/// [document], and opens the entry once somebody has checked and saved it. True where one was made.
Future<bool?> recordContract(BuildContext context, Desk desk, int document) async {
  final strings = Strings.of(context);
  final register = ComplianceDesk(
    auth: desk.auth,
    filters: desk.filters,
    workspace: LegalModule.controls,
    entity: desk.entity,
  );
  final answer = mapOf((await register.repository.contractFrom(document))['data']);
  if (!context.mounted) return null;

  final kind = mapOf(answer['definition']);
  final first = mapOf(answer['begins_with']);
  final made = await register.ask(
    context,
    title: said(strings, kind),
    note: strings('legal.document.contract.check'),
    questions: entryQuestions(strings, kind),
    held: [
      ...starting({...first}..remove('fields')),
      ...starting(mapOf(first['fields'])),
    ],
    save: (sent) => register.repository.addRecord({'kind': kind['key'], ...entryPayload(sent)}),
  );
  if (made == null || !context.mounted) return null;

  final entry = mapOf(made['data']);
  await openEntry(context, register, entry['id'], area: said(strings, entry, 'module_label'));

  return true;
}

class ReadInItsPaper extends StatelessWidget {
  const ReadInItsPaper(this.desk, this.record, {super.key, required this.replace});

  final ComplianceDesk desk;
  final Json record;

  /// Records the next version with something taken from the document in it, for an entry somebody has
  /// approved: whoever approved this one approved what it says.
  final Future<void> Function(BuildContext context, Json taken) replace;

  static const _signals = {'same': Signal.positive, 'recorded': Signal.positive};

  /// The words of the register beside it, which are the web's.
  static String _w(Strings strings, String key, [Map<String, Object?>? args]) =>
      strings('legal.compliance.paperRead.$key', args);

  int get _id => idOf(record['id']);

  Json? _field(Json one) =>
      rowsOf(mapOf(record['definition'])['fields'])
          .where((field) => field['key'] == one['about'])
          .firstOrNull;

  /// The register a clause becomes an entry of, where the clause has no field here to go into.
  Json? _register(Json one) => _field(one) != null
      ? null
      : rowsOf(record['registers_under']).where((kind) => kind['key'] == one['about']).firstOrNull;

  static String _written(Strings strings, Json field, Object? value) {
    if (field['type'] != 'amount') return valueWords(strings, field, value).join(' ');
    final amount = Decimal.tryParse(mapOf(value)['amount']);

    return '${amount == null ? mapOf(value)['amount'] : const MoneyFormat().format(amount)} ${mapOf(value)['currency']}';
  }

  /// How the last day to give notice was worked out, from the words of the clause.
  static String? _counted(BuildContext context, Object? how) {
    if (mapOrNull(how) case final told?) {
      final strings = Strings.of(context);
      final length = strings.plural(
        'legal.compliance.paperRead.before.${told['unit']}',
        countOf(told['count']),
      );
      final from = told['from'];

      return from == null
          ? _w(strings, 'from.unknown', {'length': length})
          : _w(strings, 'from.${told['from_is']}', {
              'length': length,
              'date': isolated(formatsOf(context).date('$from')),
            });
    }

    return null;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final read = mapOf(record['from_its_paper']);
    final all = rowsOf(read['readings']);
    final waiting = [
      for (final one in all)
        if (one['state'] == 'waits') one,
    ];
    final settled = [
      for (final one in all)
        if (one['state'] != 'waits') one,
    ];
    final count = formatsOf(context).count;
    final hidden = countOf(read['amounts_withheld']);

    return RowsCard(
      title: _w(strings, 'title'),
      note: waiting.isEmpty
          ? null
          : [
              _w(strings, 'subtitle'),
              if (read['from_a_picture'] == true) _w(strings, 'recognised'),
            ].join(' '),
      empty: read['read'] != true
          ? _w(strings, 'notRead')
          : read['withheld'] == true
          ? _w(strings, 'withheld', {'n': count(countOf(read['waiting']))})
          : hidden > 0
          ? null
          : all.isEmpty
          ? _w(strings, 'nothing')
          : _w(strings, 'allDone'),
      rows: [for (final one in waiting) _row(context, one)],
      foot: [
        if (hidden > 0)
          Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(16, 8, 16, 8),
            child: ProseText(
              _w(strings, 'amountsWithheld', {'n': count(hidden)}),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
        if (settled.isNotEmpty)
          FoldedPart(
            title: _w(strings, 'settled', {'n': count(settled.length)}),
            inset: 0,
            rows: true,
            children: [for (final one in settled) _row(context, one)],
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final field = _field(one);
    final waits = one['state'] == 'waits';
    final value = one['value'];

    return ReadRow(
      name: said(strings, one),
      passage: one,
      value: field == null || value == null ? null : isolated(_written(strings, field, value)),
      marks: [
        if (!waits)
          StateChip(_w(strings, 'state.${one['state']}'), _signals[one['state']] ?? Signal.none),
      ],
      lines: [
        ?_counted(context, one['counted']),
        if (waits && field != null && one['held'] != null)
          _w(strings, 'saysNow', {'value': isolated(_written(strings, field, one['held']))}),
        if (one['decided_at'] case final String at)
          strings('legal.compliance.entry.byOn', {
            'name': isolated('${one['decided_by'] ?? strings('legal.compliance.nobody')}'),
            'moment': isolated(formatsOf(context).date(at)),
          }),
      ],
      foot: _acts(context, one),
    );
  }

  Widget? _acts(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final register = _register(one);

    if (one['became_record_id'] case final entry?) {
      return LinkText(
        _w(strings, 'open'),
        onTap: () => openEntry(context, desk, entry, area: said(strings, record, 'module_label')),
      );
    }
    if (one['legal_obligation_id'] case final duty?) {
      final open = legalLink(
        context,
        '/legal/status/$duty?entity=${desk.entityId}',
        auth: desk.auth,
        filters: desk.filters,
      );

      return open == null ? null : LinkText(_w(strings, 'open'), onTap: open);
    }

    final waits = one['state'] == 'waits';
    final asks = waits || one['state'] == 'left' || one['state'] == 'changed';
    if (!desk.mayWrite || !asks) return null;

    final takes = register != null || one['value'] != null;
    final next = mapOf(record['may'])['revise'] != true;
    Future<Json> answer(String outcome, [Json more = const {}]) => desk.repository.compareWithPaper(
      _id,
      {'about': one['about'], 'reading': one['reading'], 'outcome': outcome, ...more},
    );

    final take = register != null
        ? PageAct.asking(
            _w(strings, waits ? 'record' : 'afterAll'),
            (context) => _recordClause(context, one, register, answer),
          )
        : next
        ? PageAct.asking(
            strings('legal.compliance.entry.newVersion'),
            (context) => replace(context, {'${one['about']}': one['value']}),
          )
        : PageAct(_w(strings, waits ? 'take' : 'afterAll'), (_) async {
            await answer('taken');

            return null;
          });

    return ActBar(
      desk,
      firm: false,
      first: takes ? take : null,
      others: [
        if (waits)
          PageAct(_w(strings, 'leave'), (_) async {
            await answer('left');

            return null;
          }),
      ],
    );
  }

  Future<void> _recordClause(
    BuildContext context,
    Json one,
    Json register,
    Future<Json> Function(String outcome, [Json more]) answer,
  ) {
    final strings = Strings.of(context);
    final suggested = mapOf(one['suggested']);
    // The document and the passage are the clause's own, so the form does not ask for either.
    const known = {'legal_document_id', 'citation', 'jurisdiction_id'};

    return desk.ask(
      context,
      title: said(strings, register),
      note: one['quote'] as String?,
      action: _w(strings, 'record'),
      questions: [
        for (final question in entryQuestions(strings, register))
          if (!known.contains(question.key)) question,
      ],
      held: [
        ...starting({'label': suggested['label'], 'label_ar': suggested['label_ar']}),
        ...starting(mapOf(suggested['fields'])),
      ],
      save: (sent) => answer('taken', entryPayload(sent)),
    );
  }
}
