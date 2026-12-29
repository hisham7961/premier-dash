/// A group at a glance: whether a formal consolidation can be asked for and what it waits for, what
/// governs it today, what waits for somebody, its latest reports, and whose books are in it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show NothingToAsk, ReadySheet;
import '../legal/market_pieces.dart' show openAndReturn;
import '../legal/paper_pieces.dart' show RecordAct;
import 'group_links.dart';
import 'group_pieces.dart';
import 'paper_screen.dart';
import 'latest_report.dart';

class GroupScreen extends StatelessWidget {
  const GroupScreen({super.key, required this.desk});

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return GroupPage(
      desk: desk,
      title: strings('nav.consolidation'),
      regions: (context, desk) {
        final waits = _waiting(context, desk);
        final reports = rowsOf(desk.group['reports']);

        return [
          LatestReport(desk),
          if (!desk.seesFigures)
            StateLine([
              Caution(
                title: strings('consolidation.overview.noFigures'),
                body: desk.keysLacking(context),
                sign: Signs.lock,
              ),
            ], inFull: true),
          if (waits.isNotEmpty)
            Tile(
              rank: Rank.signal,
              title: strings('consolidation.overview.waiting'),
              child: waits.first,
            ),
          _Standing(desk),
          Aside(_Parts(desk)),
          if (waits.length > 1)
            Tile(
              title: strings('insights.alsoWaiting'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [...waits.skip(1)],
              ),
            ),
          Aside(
            Tile(
              title: strings('consolidation.overview.reports'),
              beside: reports.isEmpty
                  ? null
                  : Act(
                      strings('consolidation.overview.allReports'),
                      kind: ActKind.plain,
                      onPressed: () => openAndReturn(context, groupPart(desk, GroupPart.reports)),
                    ),
              child: reports.isEmpty
                  ? Blank(title: strings('consolidation.overview.noReports'), room: Room.row)
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [for (final report in reports) ReportTile(desk, report)],
                    ),
            ),
          ),
          _Companies(desk),
          _Foot(desk),
        ];
      },
    );
  }

  /// What somebody has to do before the next report is right: decide on a paper, look at documents, or
  /// say whether two companies are one.
  static List<Widget> _waiting(BuildContext context, GroupDesk desk) {
    final hand = mapOrNull(desk.group['in_hand']);
    if (hand == null || desk.isPutAway) return const [];

    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.overview.$key', args);
    Widget row(String name, String? about, Widget page, {NewsMark? state}) => EntryRow(
      name: name,
      about: about,
      state: state,
      goesOn: true,
      onTap: () => openAndReturn(context, page),
    );

    final (entries, waiting) = (countOf(hand['entries']), countOf(hand['entries_waiting']));
    final matches = countOf(hand['matches_to_check']);

    return [
      if (desk.opens(GroupPart.matches) && matches > 0)
        row(
          strings.plural('consolidation.overview.matches', matches),
          word('matchesBody'),
          groupPart(desk, GroupPart.matches),
        ),
      for (final pair in rowsOf(desk.group['one_company_twice']))
        if (pair['verdict'] == null)
          row(
            word('twice', {
              'company': companyIn(strings, pair['company']),
              'other': companyIn(strings, pair['other']),
            }),
            word('twiceBody', {
              'signs': formats.list([
                for (final sign in rowsOf(pair['signs'])) inSentence(strings, sign),
              ]),
            }),
            groupPart(desk, GroupPart.structures),
          ),
      for (final kind in GroupPart.governing)
        if (mapOrNull(hand[kind.governs]) case final paper?)
          row(
            word('version', {
              'what': strings('consolidation.tabs.${kind.name}'),
              'n': formats.count(countOf(paper['number'])),
            }),
            word('writtenBy', {
              'name': named(paper['prepared_by']),
              'on': isolated(formats.date('${paper['prepared_at']}')),
            }),
            PaperScreen(desk: desk, kind: kind, paper: idOf(paper['id'])),
            state: statusOf(strings, paper['status']),
          ),
      if (desk.opens(GroupPart.entries) && entries > 0)
        row(
          strings.plural('consolidation.overview.entries', entries),
          waiting > 0 ? strings.plural('consolidation.overview.entriesWaiting', waiting) : null,
          groupPart(desk, GroupPart.entries),
        ),
    ];
  }
}

/// Whether a formal consolidation can be asked for, and what it waits for where it cannot.
class _Standing extends StatelessWidget {
  const _Standing(this.desk);

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.overview.$key');

    // Not offered at all to whoever holds a part of the group: what they can ask for leads instead.
    final formal = mapOrNull(mapOf(desk.group['can_be_asked'])['formal']);
    final missing = rowsOf(formal?['missing']);
    final icon = context.shades;

    final (standing, news, within) = switch (formal) {
      null => (
        word('partReady'),
        News.calm,
        ProseText('${partOf(context, desk.group)} ${word('partBody')}'),
      ),
      _ when desk.isPutAway => (word('closed'), News.calm, null),
      {'ready': true} => (word('ready'), News.good, ProseText(word('readyBody'))),
      _ => (
        strings.plural('consolidation.overview.waits', missing.length),
        News.watch,
        Reasons(desk, missing),
      ),
    };
    final name = word(formal == null ? 'leadPart' : 'lead');
    final sign = Icon(news.sign ?? Signs.info, size: 20, color: news.of(icon));

    return Tile(
      padding: const EdgeInsets.symmetric(horizontal: 18, vertical: Space.one),
      child: within == null
          ? EntryRow(name: name, about: standing, lead: sign)
          : FoldRow(
              name: name,
              about: standing,
              lead: sign,
              isOpen: news == News.watch,
              within: (_) => within,
            ),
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

    // The reports have a piece of their own.
    final parts = [
      for (final part in GroupPart.values)
        if (part != GroupPart.reports && desk.opens(part)) part,
    ];

    // What governs the group stands last. Where all of it was approved in one go, that is said once under it.
    final said = {
      for (final part in parts)
        if (part.governs != null) inForce(part),
    };
    final governing = parts.where((part) => part.governs != null).length;
    final once = governing > 1 && said.length == 1 ? said.single : null;

    return parts.isEmpty
        ? const SizedBox.shrink()
        : Tile(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final part in parts)
                  EntryRow(
                    name: strings('consolidation.tabs.${part.name}'),
                    about: once == null ? inForce(part) : null,
                    lead: Icon(_signs[part], size: 20, color: context.shades.text2),
                    goesOn: true,
                    onTap: () => openAndReturn(context, groupPart(desk, part)),
                  ),
                if (once != null)
                  Padding(
                    padding: const EdgeInsets.only(top: Space.one, bottom: Space.two),
                    child: ProseText(
                      once,
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                  ),
              ],
            ),
          );
  }

  static const _signs = {
    GroupPart.matches: Signs.swap,
    GroupPart.entries: Signs.pencil,
    GroupPart.structures: Signs.tree,
    GroupPart.policies: Signs.scale,
    GroupPart.charts: Signs.rows,
  };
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

    return Tile(
      title: word('companies'),
      about: word('companiesBody'),
      beside: desk.prepares
          ? RoundAct(
              Signs.add,
              says: word('add'),
              onPressed: () => askAndSettle(context, _adding(strings)),
            )
          : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final company in desk.companies)
            if (company['id'] != head && desk.prepares)
              FoldRow(
                name: named(company['name']),
                about: _told(strings, company),
                within: (context) => Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(
                    word('remove'),
                    harms: true,
                    onPressed: () => askAndSettle(context, _takingOut(strings, company)),
                  ),
                ),
              )
            else
              EntryRow(
                name: named(company['name']),
                about: _told(strings, company),
                state: company['id'] == head ? NewsMark(word('head')) : null,
              ),
        ],
      ),
    );
  }

  static String _told(Strings strings, Json company) => together(strings, [
    isolated('${company['currency']}'),
    if (mapOrNull(company['connection']) case final account?) named(account['name']),
  ]);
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
            style: context.type.bodySmall,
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
              toast(context, word('putAwayDone'));
              Navigator.of(context).pop();
            },
          ),
        ],
      ],
    );
  }
}
