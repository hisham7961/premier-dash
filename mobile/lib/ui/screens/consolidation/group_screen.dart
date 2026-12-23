/// A group at a glance: whether a formal consolidation can be asked for and what it waits for, what
/// governs it today, what waits for somebody, its latest reports, and whose books are in it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal, countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show NothingToAsk, ReadySheet;
import '../legal/compliance_pieces.dart' show PageAct, RowTile, RowsCard, StateChip;
import '../legal/market_pieces.dart' show StandingLead, openAndReturn;
import '../legal/paper_pieces.dart' show RecordAct, RecordHead;
import 'group_links.dart';
import 'group_pieces.dart';
import 'paper_screen.dart';
import 'report_asking.dart';

class GroupScreen extends StatelessWidget {
  const GroupScreen({super.key, required this.desk});

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return GroupPage(
      desk: desk,
      title: strings('nav.consolidation'),
      regions: (context, desk) => [
        RecordHead(
          title: desk.nameIn(strings),
          lines: [
            if (mapOrNull(desk.group['head']) case final head?)
              strings('consolidation.groups.head', {'company': named(head['name'])}),
          ],
        ),
        if (!desk.seesFigures)
          NoteBox(
            tone: Urgency.info,
            title: strings('consolidation.overview.noFigures'),
            lines: [desk.keysLacking(context)],
          ),
        _Standing(desk),
        _Parts(desk),
        _Waiting(desk),
        _Reports(desk),
        _Companies(desk),
        _Foot(desk),
      ],
    );
  }
}

/// Whether a formal consolidation can be asked for, and what it waits for where it cannot.
class _Standing extends StatelessWidget {
  const _Standing(this.desk);

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final words = Theme.of(context).textTheme.bodyMedium;
    String word(String key) => strings('consolidation.overview.$key');

    // Not offered at all to whoever holds a part of the group: what they can ask for leads instead.
    final formal = mapOrNull(mapOf(desk.group['can_be_asked'])['formal']);
    final missing = rowsOf(formal?['missing']);

    final (standing, signal, body) = switch (formal) {
      null => (
        word('partReady'),
        Signal.none,
        ProseText('${partOf(context, desk.group)} ${word('partBody')}', style: words),
      ),
      _ when desk.isPutAway => (word('closed'), Signal.none, null),
      {'ready': true} => (
        word('ready'),
        Signal.positive,
        ProseText(word('readyBody'), style: words),
      ),
      _ => (
        strings.plural('consolidation.overview.waits', missing.length),
        Signal.warning,
        Reasons(desk, missing),
      ),
    };

    return StandingLead(
      label: word(formal == null ? 'leadPart' : 'lead'),
      standing: standing,
      signal: signal,
      answer: [?body, if (AskForReport.isOffered(desk)) AskForReport(desk)],
    );
  }
}

/// The pages of the group this reader can open, each of those that govern it with what is in force.
class _Parts extends StatelessWidget {
  const _Parts(this.desk);

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final governs = mapOf(desk.group['governs']);

    String? inForce(GroupPart part) {
      if (part.governs == null) return null;
      final paper = mapOrNull(governs[part.governs]);

      return paper == null
          ? strings('consolidation.overview.none.${part.name}')
          : strings('consolidation.overview.inForce', {
              'version': formats.count(countOf(paper['number'])),
              'from': isolated(formats.date('${paper['effective_from']}')),
              'name': named(paper['decided_by']),
            });
    }

    return GroupRows(
      rows: [
        for (final part in GroupPart.values)
          if (desk.opens(part))
            RowTile(
              title: strings('consolidation.tabs.${part.name}'),
              lines: [inForce(part)],
              onTap: () => openAndReturn(context, groupPart(desk, part)),
            ),
      ],
      empty: '',
    );
  }
}

/// What somebody has to do before the next report is right: decide on a paper, look at documents, or
/// say whether two companies are one.
class _Waiting extends StatelessWidget {
  const _Waiting(this.desk);

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final hand = mapOrNull(desk.group['in_hand']);
    if (hand == null || desk.isPutAway) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.overview.$key', args);
    VoidCallback to(Widget page) =>
        () => openAndReturn(context, page);

    final (entries, waiting) = (countOf(hand['entries']), countOf(hand['entries_waiting']));
    final matches = countOf(hand['matches_to_check']);

    final rows = [
      for (final pair in rowsOf(desk.group['one_company_twice']))
        if (pair['verdict'] == null)
          RowTile(
            title: word('twice', {
              'company': companyIn(strings, pair['company']),
              'other': companyIn(strings, pair['other']),
            }),
            lines: [
              word('twiceBody', {
                'signs': formats.list([
                  for (final sign in rowsOf(pair['signs'])) inSentence(strings, sign),
                ]),
              }),
            ],
            onTap: to(groupPart(desk, GroupPart.structures)),
          ),
      for (final kind in GroupPart.governing)
        if (mapOrNull(hand[kind.governs]) case final paper?)
          RowTile(
            title: word('version', {
              'what': strings('consolidation.tabs.${kind.name}'),
              'n': formats.count(countOf(paper['number'])),
            }),
            lines: [
              word('writtenBy', {
                'name': named(paper['prepared_by']),
                'on': isolated(formats.date('${paper['prepared_at']}')),
              }),
            ],
            chips: [StatusOf(paper['status'])],
            onTap: to(PaperScreen(desk: desk, kind: kind, paper: idOf(paper['id']))),
          ),
      if (desk.opens(GroupPart.entries) && entries > 0)
        RowTile(
          title: strings.plural('consolidation.overview.entries', entries),
          lines: [
            if (waiting > 0) strings.plural('consolidation.overview.entriesWaiting', waiting),
          ],
          onTap: to(groupPart(desk, GroupPart.entries)),
        ),
      if (desk.opens(GroupPart.matches) && matches > 0)
        RowTile(
          title: strings.plural('consolidation.overview.matches', matches),
          lines: [word('matchesBody')],
          onTap: to(groupPart(desk, GroupPart.matches)),
        ),
    ];

    return rows.isEmpty ? const SizedBox.shrink() : RowsCard(title: word('waiting'), rows: rows);
  }
}

class _Reports extends StatelessWidget {
  const _Reports(this.desk);

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final reports = rowsOf(desk.group['reports']);

    return RowsCard(
      title: strings('consolidation.overview.reports'),
      action: reports.isEmpty
          ? null
          : (
              strings('consolidation.overview.allReports'),
              () => openAndReturn(context, groupPart(desk, GroupPart.reports)),
            ),
      rows: [for (final report in reports) ReportTile(desk, report)],
      empty: strings('consolidation.overview.noReports'),
    );
  }
}

class _Companies extends StatelessWidget {
  const _Companies(this.desk);

  final GroupDesk desk;

  Widget _adding(Strings strings) {
    String word(String key) => strings('consolidation.overview.$key');
    final here = {for (final company in desk.companies) company['id']};

    return ReadySheet<Json>(
      load: GroupsRepository(desk.auth.api).options,
      builder: (context, options) {
        final left = [
          for (final company in rowsOf(options['companies']))
            if (!here.contains(company['id'])) company,
        ];
        if (left.isEmpty) return NothingToAsk(title: word('add'), why: word('noneLeft'));

        return FormSheet(
          title: word('add'),
          action: word('addAction'),
          asks: (_) => [
            FormAsk.choice(
              'company',
              word('company'),
              companyChoices(strings, left),
              required: true,
            ),
          ],
          send: (answers) async {
            await desk.repository.addCompany(int.parse('${answers['company']}'));

            return word('added');
          },
        );
      },
    );
  }

  /// Its own books are not touched, and a company the group already names somewhere stays.
  Widget _takingOut(Strings strings, Json company) {
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.overview.$key', args);

    return FormSheet(
      title: word('removeTitle', {'company': named(company['name'])}),
      body: word('removeBody'),
      action: word('remove'),
      danger: true,
      send: (_) async {
        await desk.repository.removeCompany(idOf(company['id']));

        return word('removed');
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.overview.$key');
    final head = mapOf(desk.group['head'])['id'];

    return RowsCard(
      title: word('companies'),
      note: word('companiesBody'),
      action: desk.prepares ? (word('add'), () => askAndSettle(context, _adding(strings))) : null,
      rows: [
        for (final company in desk.companies)
          RowTile(
            title: named(company['name']),
            lines: [
              together(strings, [
                isolated('${company['currency']}'),
                if (mapOrNull(company['connection']) case final account?) named(account['name']),
              ]),
            ],
            chips: [if (company['id'] == head) StateChip(word('head'), Signal.none)],
            acts: [
              if (desk.prepares && company['id'] != head)
                PageAct.asking(
                  word('remove'),
                  (context) => askAndSettle(context, _takingOut(strings, company)),
                ),
            ],
          ),
      ],
    );
  }
}

/// Who opened the group, and what is done to it as a whole.
class _Foot extends StatelessWidget {
  const _Foot(this.desk);

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final group = desk.group;
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.overview.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        if (group['opened_by'] != null)
          ProseText(
            word('openedBy', {
              'name': named(group['opened_by']),
              'on': isolated(formatsOf(context).date('${group['opened_at']}')),
            }),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        if (desk.prepares) ...[
          GroupActs([
            RecordAct.asking(
              word('rename'),
              () => FormSheet(
                title: word('rename'),
                action: strings('app.save'),
                held: {'name': group['name'], 'name_ar': group['name_ar_given']},
                asks: (_) => nameAsks(strings),
                send: (answers) => desk.repository.rename({
                  'name': answers['name'],
                  'name_ar': '${answers['name_ar'] ?? ''}'.trim().isEmpty
                      ? null
                      : answers['name_ar'],
                }),
              ),
              quiet: true,
            ),
          ]),
          GroupActs(
            [
              RecordAct.asking(
                word('putAway'),
                () => FormSheet(
                  title: word('putAwayTitle', {'group': named(desk.nameIn(strings))}),
                  body: word('putAwayBody'),
                  action: word('putAway'),
                  danger: true,
                  send: (_) async {
                    await desk.repository.putAway();

                    return true;
                  },
                ),
                quiet: true,
              ),
            ],
            // It has left the list this page was opened from.
            done: (_) async {
              sayDone(context, word('putAwayDone'));
              Navigator.of(context).pop();
            },
          ),
        ],
      ],
    );
  }
}
