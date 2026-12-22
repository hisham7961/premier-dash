/// What is waiting for a decision, and what was decided.
///
/// Whether a request can be decided here is the server's answer for each row, never a guess from
/// this reader's permissions: one that needs a second person cannot be decided by whoever asked,
/// and a button that only ever answers with a refusal teaches nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'approval_sheet.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show WaysOn;
import 'outside_screen.dart';
import 'paper_pieces.dart';

const _statuses = ['pending', 'approved', 'rejected', 'withdrawn', 'superseded', 'all'];

class ApprovalsScreen extends StatefulWidget {
  const ApprovalsScreen({super.key, required this.auth, required this.filters, this.request});

  final AuthController auth;
  final FiltersController filters;

  /// The one a link was about, opened over the list.
  final int? request;

  @override
  State<ApprovalsScreen> createState() => _ApprovalsScreenState();
}

class _ApprovalsScreenState extends State<ApprovalsScreen> {
  String _status = 'pending';
  int _asked = 0;

  @override
  void initState() {
    super.initState();
    if (widget.request case final id?) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _open(id));
    }
  }

  Future<void> _open(int id) async {
    if (!mounted) return;
    final decided = await showSheet<Json>(
      context,
      ApprovalSheet(auth: widget.auth, filters: widget.filters, id: id),
    );
    if (decided != null && mounted) setState(() => _asked += 1);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.approvals,
      title: strings('legal.approval.title'),
      auth: widget.auth,
      filters: widget.filters,
      regions: (context, _) => [
        ChoiceMenu<String>(
          value: _status,
          label: strings('legal.approval.status'),
          choices: [for (final value in _statuses) (value, strings('legal.approval.state.$value'))],
          onChanged: (value) {
            if (value != null) setState(() => _status = value);
          },
        ),
        AsyncSection<Json>(key: ValueKey((_status, _asked)), rows: 4, load: _read, builder: _queue),
        WaysOn([
          (
            title: strings('legal.outside.title'),
            figure: null,
            signal: Signal.none,
            page: () => OutsideScreen(auth: widget.auth, filters: widget.filters),
          ),
        ]),
      ],
    );
  }

  Future<Json> _read() async {
    final answer = await LegalRepository(widget.auth.api)
        .approvals(status: _status == 'all' ? null : _status);
    widget.auth.heardWaiting((mapOf(answer['meta'])['waiting'] as num?)?.toInt());

    return answer;
  }

  Widget _queue(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);

    if (rows.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: strings('legal.approval.none'),
          body: strings('legal.approval.noneBody'),
        ),
      );
    }

    return Panel(
      // One key with its figure in it, never two fragments the layout puts in order.
      title: strings('legal.approval.waiting', {
        'n': formatsOf(context).count((meta['pending'] as num?)?.toInt() ?? 0),
      }),
      note: meta['note'] == null ? null : '${meta['note']}',
      rows: [
        for (final row in rows) _Request(auth: widget.auth, filters: widget.filters, row: row),
      ],
    );
  }
}

class _Request extends StatelessWidget {
  const _Request({required this.auth, required this.filters, required this.row});

  final AuthController auth;
  final FiltersController filters;
  final Json row;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final pending = row['status'] == 'pending';
    final mayDecide = row['may_decide'] == true;
    final isMine = row['is_mine'] == true;
    final letter = isAboutLetter(row) && row['subject_id'] != null;
    // The page of what it is about, where this reader can open it.
    final open = legalLink(context, row['record'] as String?, auth: auth, filters: filters);

    return PanelRow(
      children: [
        FigureRow(
          start: Text(
            '${row['operation_label'] ?? row['operation']}',
            style: theme.textTheme.titleMedium,
          ),
          end: ApprovalChip(row['status']),
        ),
        for (final line in [
          if (!letter && row['subject_id'] != null)
            strings('legal.approval.record', {'id': row['subject_id']}),
          strings('legal.letter.approval.askedBy', {
            'who': named(row['requested_by']),
            'when': formats.dateTime('${row['requested_at'] ?? ''}'),
          }),
          if (row['decided_by'] != null)
            '${strings('legal.approval.decidedBy')}: ${named(row['decided_by'])}',
          if (row['expires_at'] != null)
            '${strings('legal.approval.expiresAt')}: ${formats.dateTime('${row['expires_at']}')}',
        ])
          ProseText(line, style: theme.textTheme.bodySmall),
        for (final note in [row['request_note'], row['decision_note']].nonNulls)
          Text(named(note), style: theme.textTheme.bodyMedium),
        if (pending && !mayDecide)
          ProseText(
            strings(
              isMine && row['needs_a_second_person'] == true
                  ? 'legal.approval.needsSomebodyElse'
                  : 'legal.approval.notYours',
            ),
            style: theme.textTheme.bodySmall,
          ),
        Padding(
          padding: const EdgeInsets.only(top: 4),
          child: ActRow([
            if (!pending || mayDecide || isMine)
              RecordAct.asking(
                strings('legal.approval.look'),
                () => ApprovalSheet(auth: auth, filters: filters, id: idOf(row['id'])),
              ),
            if (open != null)
              RecordAct(
                strings(letter ? 'legal.letter.openOne' : 'legal.approval.openRecord'),
                () => open().then((_) => true),
                quiet: true,
              ),
          ], done: (_) => SectionedPage.refresh(context)),
        ),
      ],
    );
  }
}
