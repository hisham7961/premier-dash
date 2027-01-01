/// The groups whose companies are added up together, each with whose books are in it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show ReadySheet;
import '../legal/market_pieces.dart' show Rights;
import '../legal/form_asks.dart' show numbersOf, pickAsk, picked, saidOf;
import 'group_pieces.dart';
import 'group_screen.dart';

class GroupsScreen extends StatefulWidget {
  const GroupsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<GroupsScreen> createState() => _GroupsScreenState();
}

class _GroupsScreenState extends State<GroupsScreen> {
  final _page = GlobalKey<SectionedPageState>();

  GroupsRepository get _groups => GroupsRepository(widget.auth.api);
  bool get _prepares => widget.auth.may('finance.prepare_consolidation');

  Future<void> _open(Json group) async {
    await openPage<void>(
      context,
      GroupScreen(
        desk: GroupDesk(auth: widget.auth, filters: widget.filters, id: idOf(group['id'])),
      ),
    );
    await _page.currentState?.refresh();
  }

  Future<void> _new() async {
    final opened = await showSheet<Object>(
      context,
      ReadySheet<Json>(
        load: _groups.options,
        builder: (context, options) => _NewGroup(_groups, companies: rowsOf(options['companies'])),
      ),
    );
    if (opened is! Json || !mounted) return;
    toast(context, Strings.of(context)('consolidation.groups.opened'));
    await _open(opened);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return CenterLight(
      HouseCenter.finance,
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(strings('nav.consolidation')),
          actions: [
            if (_prepares)
              RoundAct(Signs.add, says: strings('consolidation.groups.new'), onPressed: _new),
          ],
        ),
        body: SectionedPage(
          key: _page,
          padding: pageRoom(context, hasSides: true),
          child: AsyncSection<List<Json>>(
            load: _groups.all,
            shape: const LeadShape(),
            builder: _list,
          ),
        ),
      ),
    );
  }

  /// The first group leads with what it comes to and what waits in it, and the others stand under it alike.
  Widget _list(BuildContext context, List<Json> groups) {
    final strings = Strings.of(context);
    final putAway = [
      for (final group in groups)
        if (group['archived_at'] != null) group,
    ];
    final standing = [
      for (final group in groups)
        if (group['archived_at'] == null) group,
    ];
    if (groups.isEmpty) {
      return Blank(
        title: strings(_prepares ? 'consolidation.groups.none' : 'consolidation.groups.noneToSee'),
        body: strings('consolidation.groups.subtitle'),
        sign: Signs.tree,
        room: Room.page,
        act: _prepares
            ? Act(
                strings('consolidation.groups.new'),
                kind: ActKind.main,
                sign: Signs.add,
                onPressed: _new,
              )
            : null,
      );
    }

    return Sides([
      if (standing.firstOrNull case final first?)
        _LeadingGroup(
          first,
          desk: GroupDesk(auth: widget.auth, filters: widget.filters, id: idOf(first['id'])),
          onOpen: () => _open(first),
        ),
      if (standing.firstOrNull case final first?) Aside(_companies(context, first)),
      if (standing.length > 1)
        Aside(
          Tile(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final group in standing.skip(1)) _row(context, group)],
            ),
          ),
        ),
      if (putAway.isNotEmpty)
        Aside(
          Tile(
            padding: const EdgeInsets.symmetric(horizontal: 18, vertical: Space.one),
            child: FoldRow(
              name: strings('consolidation.groups.isPutAway'),
              figureText: formatsOf(context).count(putAway.length),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final group in putAway) _row(context, group)],
              ),
            ),
          ),
        ),
    ]);
  }

  /// Whose books the leading group is made of.
  Widget _companies(BuildContext context, Json group) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('consolidation.overview.companies'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final company in rowsOf(group['companies']))
            EntryRow(
              name: named(company['name']),
              about: isolated('${company['currency']}'),
              state: company['id'] == mapOf(group['head'])['id']
                  ? NewsMark(strings('consolidation.overview.head'))
                  : null,
            ),
          if (group['holds_all'] != true)
            ProseText(partOf(context, group), style: context.type.bodySmall),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, Json group) {
    final strings = Strings.of(context);

    return EntryRow(
      name: nameOf(strings, group) ?? '',
      about: [?_headOf(strings, group), _companiesOf(context, group)].join('\n'),
      goesOn: true,
      onTap: () => _open(group),
    );
  }
}

/// Which company is at the head of a group.
String? _headOf(Strings strings, Json group) => switch (mapOrNull(group['head'])) {
  final head? => strings('consolidation.groups.head', {'company': named(head['name'])}),
  null => null,
};

/// Whose books are in a group, and that some of it is not this reader's.
String _companiesOf(BuildContext context, Json group) => [
  formatsOf(context)
      .list([for (final company in rowsOf(group['companies'])) named(company['name'])]),
  if (group['holds_all'] != true) partOf(context, group),
].join('  ·  ');

/// One group, with what its latest report came to and how much waits in it.
class _LeadingGroup extends StatelessWidget {
  const _LeadingGroup(this.group, {required this.desk, required this.onOpen});

  final Json group;
  final GroupDesk desk;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return GroupLead(
      name: nameOf(strings, group) ?? '',
      about: _headOf(strings, group),
      onOpen: onOpen,
      under: [
        // What is known of it comes after its name, and holds nothing up.
        Later<Json>(
          beside: group,
          load: desk.repository.group,
          failed: (context, missed) => missed,
          builder: (context, here) {
            final report = rowsOf(here?['reports']).firstOrNull;
            if (report == null) return const SizedBox.shrink();
            final period = mapOf(report['period']);

            return Pairs([
              (
                strings('consolidation.overview.reports'),
                together(strings, [
                  said(strings, report['kind']),
                  ?formatsOf(context).range('${period['from']}', '${period['to']}'),
                ]),
              ),
              if (countOf(mapOf(here?['in_hand'])['matches_to_check']) case final n when n > 0)
                (
                  strings('consolidation.overview.waiting'),
                  strings.plural('consolidation.overview.matches', n),
                ),
            ]);
          },
        ),
      ],
    );
  }
}

/// Names the companies first. How each is taken in, and in which currency, is written and approved
/// afterwards.
class _NewGroup extends StatelessWidget {
  const _NewGroup(this.groups, {required this.companies});

  final GroupsRepository groups;
  final List<Json> companies;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final offered = companyChoices(strings, companies);

    return FormSheet(
      title: strings('consolidation.groups.new'),
      action: strings('consolidation.groups.open'),
      body: strings('consolidation.groups.newBody'),
      asks: (_) => [
        ...nameAsks(strings),
        FormAsk.choice(
          'head_company_id',
          strings('consolidation.groups.headLabel'),
          offered,
          hint: strings('consolidation.groups.headHint'),
          required: true,
        ),
        pickAsk(
          'company_ids',
          strings('consolidation.groups.companies'),
          offered,
          hint: strings('consolidation.groups.companiesHint'),
          required: true,
        ),
      ],
      send: (answers) => groups.open({
        ...saidOf(answers, const ['name', 'name_ar']),
        ...numbersOf(answers, const ['head_company_id']),
        'company_ids': [for (final id in picked(answers['company_ids'])) int.parse(id)],
      }),
    );
  }
}
