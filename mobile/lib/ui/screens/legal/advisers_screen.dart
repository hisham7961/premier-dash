/// People from outside the business: who is at work for the entity being read, or for every one the
/// reader may open, and what each of them waits for, and everybody who was ever invited.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/advisers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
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
import 'each_company.dart';
import 'engagement_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedList, bothOf;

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
      several: true,
      follows: const {ViewPart.form},
      floatingAction: FloatingActionButton.extended(
        onPressed: () => _people.currentState?.engage(),
        icon: const Icon(Icons.add_rounded),
        label: Text(strings('legal.adviser.engage.title')),
      ),
      regions: (context, subject) {
        final desk = deskOf(subject, widget.auth, widget.filters);
        final engagements = engagementsOf(desk).list;

        return [
          AsyncSection<(Json, Json)>(
            load: () =>
                bothOf(engagements(subject.view), AdvisersRepository(widget.auth.api).list()),
            rows: 5,
            builder: (context, read) => _People(
              key: _people,
              desk: desk,
              engagements: read.$1,
              page: (page) => engagements({...subject.view, 'page': page}),
              advisers: read.$2,
            ),
          ),
          // Clear of the button that floats over the last row.
          const SizedBox(height: 50),
        ];
      },
    );
  }
}

class _People extends StatefulWidget {
  const _People({
    super.key,
    required this.desk,
    required this.engagements,
    required this.page,
    required this.advisers,
  });

  final Desk desk;
  final Json engagements;

  /// A further page of them, where they are of several companies. One company's come all at once.
  final Future<Json> Function(int page) page;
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

  /// What is about one company opens under it.
  Future<void> _openUnder(Json row, Widget Function(Desk desk) page) async {
    await _desk.openUnder(context, row, page, title: Strings.of(context)('legal.modules.advisors'));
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
    final made = await inviteAdviser(context, _desk.auth, mapOf(widget.advisers['meta']));
    if (made != null && mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.adviser.$key');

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
        if (_desk.every) ...[
          EachCompany(
            mapOf(widget.engagements['meta']),
            desk: _desk,
            figures: [
              (label: t('engagedNow'), count: (counts) => counts['running'], tone: null),
              (
                label: t('waitsForApproval'),
                count: (counts) => counts['asked_for'],
                tone: Urgency.warning,
              ),
            ],
          ),
          PagedList(
            title: t('tabs.engagements'),
            first: widget.engagements,
            page: widget.page,
            row: _engagement,
            none: t('nobodyEngaged'),
          ),
        ] else
          RowsCard(
            title: t('engagedNow'),
            rows: [for (final row in now) _engagement(row)],
            empty: t('nobodyEngaged'),
          ),
        if (asked.isNotEmpty)
          RowsCard(
            title: t('waitsForApproval'),
            note: t('waitsForApprovalBody'),
            rows: [for (final row in asked) _asked(row)],
          ),
        if (over.isNotEmpty && !_desk.every)
          FoldedRows(
            title: strings.plural('legal.adviser.overCount', over.length),
            rows: [for (final row in over) _engagement(row)],
          ),
        FirstFew(
          count: people.length,
          most: 8,
          builder: (context, shown, more) => RowsCard(
            title: t('everybody'),
            note: t('everybodyNote'),
            action: (t('invite.title'), _invite),
            rows: [for (final one in people.take(shown)) _person(one)],
            empty: t('none'),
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
      company: _desk.whose(strings, row),
      quiet: const {'ended', 'revoked'}.contains(row['state']),
      chips: [
        stateOf(strings, row, engagementSignals),
        if (requests > 0)
          StateChip(strings.plural('legal.adviser.waitsForUs', requests), Signal.warning),
      ],
      lines: [
        fieldAndDays(context, row),
        isolated('${row['purpose'] ?? ''}'),
        if (reviews > 0) strings.plural('legal.adviser.waitsForThem', reviews),
      ],
      onTap: () => _openUnder(row, (desk) => EngagementScreen(desk: desk, id: idOf(row['id']))),
    );
  }

  /// An engagement somebody asked for and a second person has still to agree to.
  Widget _asked(Json row) {
    final strings = Strings.of(context);

    return RowTile(
      title: isolated('${row['adviser'] ?? ''}'),
      company: _desk.whose(strings, row),
      lines: [
        fieldAndDays(
          context,
          row,
          field: namesAmong(
            strings,
            mapOf(mapOf(widget.engagements['meta'])['choices'])['disciplines'],
            [row['discipline']],
          ).firstOrNull,
        ),
        isolated('${row['purpose'] ?? ''}'),
        strings('legal.adviser.askedBy', {
          'who': named(row['asked_by']),
          'date': isolated(formatsOf(context).date('${row['asked_at'] ?? ''}')),
        }),
      ],
      onTap: () => _openUnder(
        row,
        (desk) => ApprovalsScreen(
          auth: desk.auth,
          filters: desk.filters,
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
          StateChip(strings('legal.adviser.blocked'), Signal.none)
        else if (one['invitation'] case final Map<dynamic, dynamic> invitation)
          stateOf(strings, invitation.cast(), invitationSignals),
      ],
      lines: [
        nameOf(strings, one['role']),
        engaged == 0
            ? strings('legal.adviser.notEngaged')
            : strings.plural('legal.adviser.engagements', engaged),
        // Whether a signature can be asked of them. Of an account nobody has opened, nothing is said.
        if (one['active'] == true && one['vouched'] != true && hasOpened(one))
          strings('legal.adviser.vouch.missing'),
      ],
      onTap: () =>
          _open(AdviserScreen(auth: _desk.auth, filters: _desk.filters, id: idOf(one['id']))),
    );
  }
}
