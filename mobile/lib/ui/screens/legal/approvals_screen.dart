/// Requests that wait for somebody's decision, those this reader may take first, and the decisions
/// made.
///
/// Whether a request can be decided here is the server's answer for each row, never a guess from
/// this reader's permissions: one that needs a second person cannot be decided by whoever asked,
/// and a button that only ever answers with a refusal teaches nothing. A row opens the request
/// itself, which is where it is read and decided.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'approval_sheet.dart';
import 'compliance_pieces.dart' show FewRows;
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show RecordRow, WaysOn;
import 'outside_screen.dart';
import 'paper_pieces.dart';
import 'request_words.dart';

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

  Widget _sheetOf(int id) => ApprovalSheet(auth: widget.auth, filters: widget.filters, id: id);

  /// What an office of the workforce asked for is answered on its page there, for whoever may open it. The
  /// office of a group is of no single company, and is named itself. A request that says neither is opened here.
  Future<void> Function()? _inOffice(Json row) {
    final (office, company) = (row['workforce_office_id'], row['legal_entity_id']);
    if (!'${row['operation']}'.startsWith('workforce.') || (office ?? company) == null) return null;

    return legalLink(
      context,
      Uri(
        path: '/workforce/approvals/${row['id']}',
        queryParameters: office != null ? {'office': '$office'} : {'entity': '$company'},
      ).toString(),
      auth: widget.auth,
      filters: widget.filters,
    );
  }

  Future<void> _open(int id) async {
    if (!mounted) return;
    if (await showSheet<Object>(context, _sheetOf(id)) case final answer?) {
      await _after(answer, () async => setState(() => _asked += 1));
    }
  }

  /// A decision was recorded, or the reader goes on to what the request is about and may decide it
  /// there. Either way the list is no longer what it was, and is asked for [again].
  Future<void> _after(Object answer, Future<void> Function() again) async {
    if (answer is String && mounted) {
      await legalLink(context, answer, auth: widget.auth, filters: widget.filters)?.call();
    }
    if (mounted) await again();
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
    String counted(String key, num? n) => strings(key, {'n': formatsOf(context).count(n ?? 0)});

    if (rows.isEmpty) {
      final waits = _status == 'pending';

      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: strings(waits ? 'legal.approval.none' : 'legal.approval.noneOfThese'),
          body: waits ? strings('legal.approval.noneBody') : null,
        ),
      );
    }

    final yours = <Json>[], others = <Json>[], decided = <Json>[];
    for (final row in rows) {
      final part = switch (row) {
        {'status': 'pending', 'may_decide': true} => yours,
        {'status': 'pending'} => others,
        _ => decided,
      };
      part.add(row);
    }
    final waits = decided.length < rows.length;
    // Where other companies were chosen meanwhile, the page has asked for theirs already.
    Future<void> again() async => context.mounted ? SectionedPage.refresh(context) : null;

    List<Widget> part(String? named, List<Json> those, {String? why, int most = 6}) => [
      if (those.isNotEmpty && named != null)
        _PartHead(counted('legal.approval.$named', those.length), why: why),
      if (those.isNotEmpty)
        FewRows(
          [
            for (final row in those)
              _Request(
                row,
                sheet: () => _sheetOf(idOf(row['id'])),
                inOffice: _inOffice(row),
                after: (answer) => _after(answer, again),
              ),
          ],
          most: most,
          isUnderHead: named != null,
        ),
    ];

    return Panel(
      title: waits
          ? counted('legal.approval.waiting', meta['pending'] as num?)
          : strings('legal.outside.tabs.requests'),
      note: meta['note'] == null ? null : '${meta['note']}',
      rows: [
        ...part('forYou', yours, most: 10),
        // Why, once for all of them: whoever asked for one of these sees that they did in its row.
        ...part('forOthers', others, why: strings('legal.approval.forOthersWhy')),
        ...part(waits ? 'decidedAlready' : null, decided),
      ],
      foot: meta['more'] == true
          ? ProseText(
              counted('legal.approval.newestOnly', rows.length),
              style: Theme.of(context).textTheme.bodySmall,
            )
          : null,
    );
  }
}

/// Names a part of the one list, on the ground the card stands on.
class _PartHead extends StatelessWidget {
  const _PartHead(this.title, {this.why});

  final String title;
  final String? why;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return ColoredBox(
      color: theme.colorScheme.surface,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            Semantics(header: true, child: ProseText(title, style: theme.textTheme.labelLarge)),
            if (why case final words?) ProseText(words, style: theme.textTheme.bodySmall),
          ],
        ),
      ),
    );
  }
}

/// What a request is about and asks for, what the decision turns on, whose it is and who asked.
class _Request extends StatelessWidget {
  const _Request(this.row, {required this.sheet, required this.after, this.inOffice});

  final Json row;

  /// The request itself, and what becomes of what was done there.
  final Widget Function() sheet;
  final Future<void> Function(Object answer) after;

  /// Its page in the office it was asked in. There is one place to say yes to it, and it is there.
  final Future<void> Function()? inOffice;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final words = requestWords(strings, row);
    final waits = row['status'] == 'pending';
    final mayDecide = waits && row['may_decide'] == true;
    final whose =
        saidOf(strings, row['whose']) ??
        (row['scope_kind'] == 'global' ? strings('legal.approval.everybody') : null);
    final note = waits
        ? row['request_note']
        : mapOf(row['taken_back'])['reason'] ?? row['decision_note'];

    return RecordRow(
      title: words.lead,
      onTap: () async {
        if (inOffice case final open?) {
          await open();

          return after(true);
        }
        if (await showSheet<Object>(context, sheet()) case final answer?) await after(answer);
      },
      lines: [
        words.act,
        words.facts,
        if (whose != null) named(whose),
        ...requestHistory(strings, row),
        // What the act itself says of it. The general reasons stand over the part it is in.
        if (waits && !mayDecide) saidOf(strings, row['why_not_yours']),
      ],
      chips: [if (!waits) ApprovalChip(standingOf(row))],
      children: [
        if (note != null) QuoteText('$note'),
        // A button only where there is something to be done: to decide it, or to take it back.
        if (inOffice case final open? when waits)
          ActRow([
            RecordAct(strings('legal.approval.look'), () async {
              await open();

              return true;
            }, quiet: true),
          ], done: after)
        else if (mayDecide || (waits && row['is_mine'] == true))
          ActRow([
            RecordAct.asking(
              strings(mayDecide ? 'legal.approval.decide' : 'legal.approval.look'),
              sheet,
              quiet: !mayDecide,
            ),
          ], done: after),
      ],
    );
  }
}
