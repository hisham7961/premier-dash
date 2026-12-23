/// People from outside the business: who is at work for the entity being read and what each of them
/// waits for, and everybody who was ever invited.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/advisers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart';
import 'adviser_pieces.dart';
import 'adviser_screen.dart';
import 'approvals_screen.dart';
import 'compliance_pieces.dart';
import 'engagement_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show bothOf;

class AdvisersScreen extends StatefulWidget {
  const AdvisersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<AdvisersScreen> createState() => _AdvisersScreenState();
}

class _AdvisersScreenState extends State<AdvisersScreen> {
  final _people = GlobalKey<_PeopleState>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.advisors,
      title: strings('legal.modules.advisors'),
      auth: widget.auth,
      filters: widget.filters,
      entity: true,
      floatingAction: FloatingActionButton.extended(
        onPressed: () => _people.currentState?.engage(),
        icon: const Icon(Icons.add_rounded),
        label: Text(strings('legal.adviser.engage.open')),
      ),
      regions: (context, subject) {
        final desk = Desk(auth: widget.auth, filters: widget.filters, entity: subject.entity);

        return [
          AsyncSection<(Json, Json)>(
            load: () =>
                bothOf(engagementsOf(desk).list(), AdvisersRepository(widget.auth.api).list()),
            rows: 5,
            builder: (context, read) =>
                _People(key: _people, desk: desk, engagements: read.$1, advisers: read.$2),
          ),
          // Clear of the button that floats over the last row.
          const SizedBox(height: 50),
        ];
      },
    );
  }
}

class _People extends StatefulWidget {
  const _People({super.key, required this.desk, required this.engagements, required this.advisers});

  final Desk desk;
  final Json engagements;
  final Json advisers;

  @override
  State<_People> createState() => _PeopleState();
}

class _PeopleState extends State<_People> {
  Desk get _desk => widget.desk;

  Future<void> _open(Widget page) async {
    await openPage<void>(context, page);
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> engage() async {
    final done = await showSheet<Object>(
      context,
      engageSheet(
        context,
        _desk,
        rowsOf(widget.advisers['data']),
        mapOf(widget.engagements['meta']),
      ),
    );
    if (done != null && mounted) await SectionedPage.refresh(context);
  }

  Future<void> _invite() async {
    final choices = mapOf(mapOf(widget.advisers['meta'])['choices']);
    final made = await inviteAdviser(context, _desk.auth, choices);
    if (made != null && mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.adviser.$key', args);

    final rows = rowsOf(widget.engagements['data']);
    final now = [
      for (final row in rows)
        if (const {'standing', 'not_begun'}.contains(row['state'])) row,
    ];
    final over = [
      for (final row in rows)
        if (!const {'standing', 'not_begun'}.contains(row['state'])) row,
    ];
    final asked = rowsOf(mapOf(widget.engagements['meta'])['waiting']);
    final people = rowsOf(widget.advisers['data']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        RowsCard(
          title: t('now.title', {'entity': named(_desk.entityName(strings))}),
          rows: [for (final row in now) _engagement(row)],
          empty: t('now.none'),
        ),
        if (asked.isNotEmpty)
          RowsCard(
            title: t('waiting.title'),
            note: t('waiting.body'),
            rows: [for (final row in asked) _asked(row)],
          ),
        if (over.isNotEmpty)
          FoldedRows(
            title: strings.plural('legal.adviser.over', over.length),
            rows: [for (final row in over) _engagement(row)],
          ),
        FirstFew(
          count: people.length,
          most: 8,
          builder: (context, shown, more) => RowsCard(
            title: t('everybody.title'),
            note: t('everybody.body'),
            action: (t('invite.act'), _invite),
            rows: [for (final one in people.take(shown)) _person(one)],
            empty: t('everybody.none'),
            foot: more,
          ),
        ),
      ],
    );
  }

  /// One adviser at work here: in what, until when, and what they are waiting for from us.
  Widget _engagement(Json row) {
    final strings = Strings.of(context);
    final waiting = mapOf(row['waiting']);
    final requests = (waiting['requests'] as num?)?.toInt() ?? 0;
    final reviews = (waiting['reviews'] as num?)?.toInt() ?? 0;

    return RowTile(
      title: isolated('${mapOf(row['adviser'])['name'] ?? ''}'),
      quiet: const {'ended', 'revoked'}.contains(row['state']),
      chips: [
        stateOf(strings, row, engagementSignals),
        if (requests > 0)
          StateChip(strings.plural('legal.adviser.now.requests', requests), Signal.warning),
      ],
      lines: [
        together(strings, [nameOf(strings, row['discipline_label']), daysOf(context, row)]),
        isolated('${row['purpose'] ?? ''}'),
        if (reviews > 0) strings.plural('legal.adviser.now.reviews', reviews),
      ],
      onTap: () => _open(EngagementScreen(desk: _desk, id: idOf(row['id']))),
    );
  }

  /// An engagement somebody asked for and a second person has still to agree to.
  Widget _asked(Json row) {
    final strings = Strings.of(context);

    return RowTile(
      title: isolated('${row['adviser'] ?? ''}'),
      lines: [
        together(strings, [
          ...namesAmong(
            strings,
            mapOf(mapOf(widget.engagements['meta'])['choices'])['disciplines'],
            [row['discipline']],
          ),
          daysOf(context, row),
        ]),
        isolated('${row['purpose'] ?? ''}'),
        strings('legal.adviser.waiting.askedBy', {
          'who': byAndAt(context, row['asked_by'], row['asked_at']),
        }),
      ],
      onTap: () => _open(
        ApprovalsScreen(
          auth: _desk.auth,
          filters: _desk.filters,
          request: (row['approval_id'] as num?)?.toInt(),
        ),
      ),
    );
  }

  Widget _person(Json one) {
    final strings = Strings.of(context);
    final engaged = rowsOf(one['engagements']).where((row) => row['state'] == 'standing').length;

    return RowTile(
      title: isolated('${one['name'] ?? ''}'),
      quiet: one['active'] != true,
      chips: [
        if (one['active'] != true)
          StateChip(strings('legal.adviser.shut'), Signal.none)
        else if (one['invitation'] case final Map<dynamic, dynamic> invitation)
          stateOf(strings, invitation.cast(), invitationSignals),
      ],
      lines: [
        nameOf(strings, one['role']),
        engaged == 0
            ? strings('legal.adviser.everybody.notEngaged')
            : strings.plural('legal.adviser.everybody.engaged', engaged),
      ],
      onTap: () =>
          _open(AdviserScreen(auth: _desk.auth, filters: _desk.filters, id: idOf(one['id']))),
    );
  }
}
