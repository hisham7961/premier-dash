/// The approval queue on a handset — V4 §4, and the screen that makes a shipped defect fixable.
///
/// `ApprovalGate` could approve and reject from the day it landed and nothing called either.
/// Three acts spend an approval — accepting a source version, publishing a country pack, putting
/// a rule in force — and all three refuse unless the request is approved. So a curator could ask,
/// and wait, and nothing in the product could ever answer.
///
/// ## Why the payload is on the screen
///
/// A decision is recorded against a digest of the payload, and the server checks the digest sent
/// back against the one it holds. That check only means something if the decider actually saw
/// what they are deciding — a hash beside a title proves nothing to a person — so opening a
/// request shows its payload, and the button sends back the digest of exactly that.
///
/// ## Why a button can be absent on a row this reader may otherwise decide
///
/// Two operations need a second person, and for those the requester may not decide their own
/// request however senior they are. The server answers that per row in `may_decide`, and this
/// screen draws from that rather than from the reader's permissions: a button the gate will
/// refuse teaches a reader the product is broken rather than that the rule is deliberate.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_modules.dart';

const _statuses = <String>['pending', 'approved', 'rejected', 'withdrawn', 'superseded', 'all'];

class ApprovalsScreen extends StatefulWidget {
  const ApprovalsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ApprovalsScreen> createState() => _ApprovalsScreenState();
}

class _ApprovalsScreenState extends State<ApprovalsScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  String _status = 'pending';

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  /// A company-scoped request is in the queue only while its company is in the selection, so a
  /// scope change genuinely changes the answer and the list has to be asked again.
  void _reload() => _view.currentState?.refresh();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings('legal.approval.title'))),
      body: AsyncView<Map<String, dynamic>>(
        key: _view,
        skeleton: const PanelSkeleton(rows: 4),
        load: () => LegalRepository(
          widget.auth.api,
        ).approvals(status: _status == 'all' ? null : _status),
        builder: (context, payload, state) => _Body(
          auth: widget.auth,
          filters: widget.filters,
          status: _status,
          onStatus: (value) {
            setState(() => _status = value);
            _reload();
          },
          onDecided: _reload,
          rows: listOf(payload['data']),
          meta: mapOf(payload['meta']),
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.auth,
    required this.filters,
    required this.status,
    required this.onStatus,
    required this.onDecided,
    required this.rows,
    required this.meta,
  });

  final AuthController auth;
  final FiltersController filters;
  final String status;
  final ValueChanged<String> onStatus;
  final VoidCallback onDecided;
  final List<dynamic> rows;
  final Map<String, dynamic> meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
      children: [
        LegalModuleStrip(current: LegalModule.approvals, auth: auth, filters: filters),

        SectionCard(
          title: strings('legal.approval.status'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (meta['note'] != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Text(
                    '${meta['note']}',
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
                ),
              DropdownButtonFormField<String>(
                initialValue: status,
                isExpanded: true,
                decoration: InputDecoration(labelText: strings('legal.approval.status')),
                items: [
                  for (final value in _statuses)
                    DropdownMenuItem<String>(
                      value: value,
                      child: Text(strings('legal.approval.state.$value')),
                    ),
                ],
                onChanged: (value) {
                  if (value != null) onStatus(value);
                },
              ),
              const SizedBox(height: 8),
              Text(
                // One key with its figure in it, never two fragments the layout puts in order.
                isolateFiguresInProse(
                  strings('legal.approval.waiting', {
                    'n': '${(meta['pending'] as num?)?.toInt() ?? 0}',
                  }),
                ),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
              ),
            ],
          ),
        ),

        if (rows.isEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 24),
            child: StateBlock(
              state: LoadState.empty,
              title: strings('legal.approval.none'),
              body: strings('legal.approval.noneBody'),
            ),
          )
        else
          for (final row in rows.whereType<Map>())
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: _Request(
                auth: auth,
                row: row.cast<String, dynamic>(),
                onDecided: onDecided,
              ),
            ),
      ],
    );
  }
}

class _Request extends StatelessWidget {
  const _Request({required this.auth, required this.row, required this.onDecided});

  final AuthController auth;
  final Map<String, dynamic> row;
  final VoidCallback onDecided;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final status = '${row['status']}';
    final pending = status == 'pending';
    final mayDecide = row['may_decide'] == true;
    final isMine = row['is_mine'] == true;

    String? when(Object? value) =>
        value == null ? null : formats.dateTime('$value');

    return SectionCard(
      title: '${row['operation_label'] ?? row['operation']}',
      subtitle: '${row['subject_type']}'
          '${row['subject_id'] == null ? '' : ' #${row['subject_id']}'}'
          '${row['subject_version'] == null ? '' : ' ${row['subject_version']}'}',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Align(
            alignment: AlignmentDirectional.centerStart,
            // State is a word plus a shape, never colour alone.
            child: StatusChip(
              strings('legal.approval.state.$status'),
              tone: status == 'pending' || status == 'approved' ? colors.text : colors.muted,
            ),
          ),
          const SizedBox(height: 10),

          _Fact(
            label: strings('legal.approval.requestedBy'),
            value: '${row['requested_by'] ?? '—'}',
          ),
          if (when(row['requested_at']) != null)
            _Fact(
              label: strings('legal.approval.requestedAt'),
              value: when(row['requested_at'])!,
              ltr: true,
            ),
          if (row['decided_by'] != null)
            _Fact(label: strings('legal.approval.decidedBy'), value: '${row['decided_by']}'),
          if (when(row['expires_at']) != null)
            _Fact(
              label: strings('legal.approval.expiresAt'),
              value: when(row['expires_at'])!,
              ltr: true,
            ),

          for (final note in [row['request_note'], row['decision_note']])
            if (note != null)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(
                  '$note',
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ),

          // Drawn from the server's own per-row answer, never from this reader's permissions.
          if (pending && !mayDecide)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                isMine && row['needs_a_second_person'] == true
                    ? strings('legal.approval.needsSomebodyElse')
                    : strings('legal.approval.notYours'),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ),

          if (pending && (mayDecide || isMine))
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: FilledButton.tonal(
                  onPressed: () => _open(context),
                  child: Text(strings('legal.approval.look')),
                ),
              ),
            ),
        ],
      ),
    );
  }

  /// The decision sheet: the payload, then the buttons.
  ///
  /// A bottom sheet rather than a push, because the decision is about the row the reader is
  /// looking at and the list behind it is the context — the house rule for a phone is that a
  /// filter or a decision keeps its subject visible.
  void _open(BuildContext context) {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      // The bound goes on the route. `isScrollControlled` hands the builder unbounded height, and
      // a scroll view given unbounded height has nothing to scroll within — a constraint applied
      // inside the sheet is measured after that is already true. Capped below the full screen so
      // the list the reader was looking at stays visible behind it: on a phone a decision keeps
      // its subject in view.
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.82),
      builder: (sheet) => _DecisionSheet(
        auth: auth,
        id: (row['id'] as num).toInt(),
        digest: '${row['payload_digest']}',
        mayDecide: row['may_decide'] == true,
        isMine: row['is_mine'] == true,
        needsQualification: row['needs_a_stated_qualification'] == true,
        onDecided: onDecided,
      ),
    );
  }
}

class _DecisionSheet extends StatefulWidget {
  const _DecisionSheet({
    required this.auth,
    required this.id,
    required this.digest,
    required this.mayDecide,
    required this.isMine,
    required this.needsQualification,
    required this.onDecided,
  });

  final AuthController auth;
  final int id;
  final String digest;
  final bool mayDecide;
  final bool isMine;
  final bool needsQualification;
  final VoidCallback onDecided;

  @override
  State<_DecisionSheet> createState() => _DecisionSheetState();
}

class _DecisionSheetState extends State<_DecisionSheet> {
  final _note = TextEditingController();
  final _qualification = TextEditingController();

  Map<String, dynamic>? _detail;
  List<String> _problems = const [];
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _note.dispose();
    _qualification.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final body = await LegalRepository(widget.auth.api).approval(widget.id);

    if (mounted) setState(() => _detail = mapOf(mapOf(body)['data']));
  }

  Future<void> _decide(String action) async {
    if (_busy) return;

    setState(() {
      _busy = true;
      _problems = const [];
    });

    final repository = LegalRepository(widget.auth.api);

    try {
      // The digest the sheet rendered, echoed back. If the payload changed since, the server
      // refuses — which is the point of sending it rather than looking it up.
      if (action == 'approve') {
        await repository.approveRequest(
          widget.id,
          seenDigest: widget.digest,
          note: _note.text.isEmpty ? null : _note.text,
          qualification: _qualification.text.isEmpty ? null : _qualification.text,
        );
      } else if (action == 'reject') {
        await repository.rejectRequest(
          widget.id,
          seenDigest: widget.digest,
          note: _note.text.isEmpty ? null : _note.text,
        );
      } else {
        await repository.withdrawRequest(
          widget.id,
          note: _note.text.isEmpty ? null : _note.text,
        );
      }

      if (!mounted) return;

      Navigator.of(context).pop();
      widget.onDecided();
    } on ApiException catch (error) {
      // The gate's own machine keys, carried through `ApiException.problems`. A sentence
      // composed here would be a second vocabulary that could only drift from the server's.
      if (mounted) {
        setState(() => _problems = error.problems.isEmpty ? const ['unknown'] : error.problems);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final detail = _detail;

    return Padding(
      padding: EdgeInsets.fromLTRB(
        16,
        16,
        16,
        16 + MediaQuery.viewInsetsOf(context).bottom,
      ),
      // A column that sizes to its content, not a scroll view. The app's own scroll behaviour
      // wraps every scrollable in a stretching overscroll indicator, which needs a bounded height
      // of its own, and a sheet route hands its builder an unbounded one — so a scroll view here
      // lays out nothing and the sheet draws empty. The content is a short payload, two fields and
      // three buttons; the route's `constraints` cap it, and `layout_fit` would catch the day it
      // stops fitting.
      child: SafeArea(
        top: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(strings('legal.approval.payload'), style: theme.textTheme.titleSmall),
            const SizedBox(height: 8),

            if (detail == null)
              // `scrollable: false`, which the widget's own docblock asks for inside a sheet:
              // its default is a ListView, and a list in a column that sizes to its content
              // is a viewport with no height to lay out in.
              const PanelSkeleton(rows: 2, panel: false, scrollable: false)
            else ...[
              // The payload, as it is — the digest check only means anything if the decider saw
              // what they are deciding. Or, where the server withheld it, the reason it did: the
              // payload goes to whoever may act on the operation and to the requester who wrote
              // it, and a reader who saw an empty box here would read a request about nothing.
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  border: Border.all(
                    color: colors.muted.withValues(alpha: 0.28),
                    // Dashed is not a border style Flutter draws, so the withheld state says so in
                    // words and in a fainter hand instead of in the edge.
                  ),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: detail['payload'] == null
                    ? Text(
                        strings(
                          'legal.approval.withheld.'
                          '${detail['payload_withheld_because'] ?? 'unknown'}',
                        ),
                        style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                      )
                    : Directionality(
                        textDirection: TextDirection.ltr,
                        child: Text(
                          _payloadText(detail['payload']),
                          style: theme.textTheme.bodySmall,
                        ),
                      ),
              ),
              const SizedBox(height: 14),

              TextField(
                controller: _note,
                maxLines: 2,
                decoration: InputDecoration(labelText: strings('legal.approval.note')),
              ),
              if (widget.needsQualification) ...[
                const SizedBox(height: 10),
                TextField(
                  controller: _qualification,
                  decoration: InputDecoration(
                    labelText: strings('legal.approval.qualification'),
                  ),
                ),
              ],

              if (_problems.isNotEmpty) ...[
                const SizedBox(height: 10),
                Text(
                  '${strings('legal.approval.refused')} '
                  '${_problems.map((p) => strings('legal.approval.problem.$p')).join(strings('list.separator'))}',
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.negative),
                ),
              ],

              const SizedBox(height: 14),
              Wrap(
                spacing: 10,
                runSpacing: 10,
                children: [
                  if (widget.mayDecide)
                    FilledButton(
                      onPressed: _busy ? null : () => _decide('approve'),
                      child: Text(strings('legal.approval.approve')),
                    ),
                  if (widget.mayDecide)
                    OutlinedButton(
                      onPressed: _busy ? null : () => _decide('reject'),
                      child: Text(strings('legal.approval.reject')),
                    ),
                  if (widget.isMine)
                    TextButton(
                      onPressed: _busy ? null : () => _decide('withdraw'),
                      child: Text(strings('legal.approval.withdraw')),
                    ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }

  /// The payload rendered as lines a person can read, not as a blob of JSON punctuation.
  String _payloadText(Object? payload) {
    final map = mapOf(payload);

    if (map.isEmpty) return '—';

    return map.entries.map((entry) => '${entry.key}: ${entry.value}').join('\n');
  }
}

/// A label over its value, which is the shape a narrow screen reads without a table.
class _Fact extends StatelessWidget {
  const _Fact({required this.label, required this.value, this.ltr = false});

  final String label;
  final String value;

  /// Whether the value is one left-to-right run.
  ///
  /// A date and time is: "21 December 2026, 09:12" read right-to-left puts the comma on the far
  /// side of the year, which looks like a typographic accident and makes a reader check whether
  /// they have misread the date. The label above it stays in the paragraph's own direction.
  final bool ltr;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle)),
          if (ltr)
            Directionality(
              textDirection: TextDirection.ltr,
              child: Text(value, style: theme.textTheme.bodyMedium),
            )
          else
            Text(value, style: theme.textTheme.bodyMedium),
        ],
      ),
    );
  }
}
