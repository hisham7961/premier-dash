/// The groups whose companies are added up together, each with whose books are in it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/consolidation_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../kit/panes.dart';
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/choosing.dart' show ReadySheet;
import '../legal/compliance_pieces.dart' show FootButton, RowTile, StateChip;
import '../legal/form_asks.dart' show numbersOf, pickAsk, picked, saidOf;
import '../legal/market_pieces.dart' show Rights;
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
  bool _withPutAway = false;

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
    sayDone(context, Strings.of(context)('consolidation.groups.opened'));
    await _open(opened);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('nav.consolidation'))),
      floatingActionButton: _prepares
          ? FloatingActionButton.extended(
              onPressed: _new,
              icon: const Icon(Signs.add),
              label: Text(strings('consolidation.groups.new')),
            )
          : null,
      body: SectionedPage(
        key: _page,
        // The last row stays clear of the button that floats over the page.
        padding: pageRoom(context, below: _prepares ? 92 : 28),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            ProseText(
              strings('consolidation.groups.subtitle'),
              style: Theme.of(context).textTheme.bodyMedium,
            ),
            AsyncSection<List<Json>>(load: _groups.all, rows: 5, builder: _list),
          ],
        ),
      ),
    );
  }

  Widget _list(BuildContext context, List<Json> groups) {
    final strings = Strings.of(context);
    final putAway = groups.where((group) => group['archived_at'] != null).length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        GroupRows(
          rows: [
            for (final group in groups)
              if (_withPutAway || group['archived_at'] == null)
                _GroupRow(group, onTap: () => _open(group)),
          ],
          empty: strings(
            _prepares ? 'consolidation.groups.none' : 'consolidation.groups.noneToSee',
          ),
        ),
        if (putAway > 0)
          FootButton(
            _withPutAway
                ? strings('consolidation.groups.hidePutAway')
                : strings.plural('consolidation.groups.showPutAway', putAway),
            () => setState(() => _withPutAway = !_withPutAway),
          ),
      ],
    );
  }
}

class _GroupRow extends StatelessWidget {
  const _GroupRow(this.group, {required this.onTap});

  final Json group;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final companies = rowsOf(group['companies']);

    return RowTile(
      title: nameOf(strings, group) ?? '',
      lines: [
        if (mapOrNull(group['head']) case final head?)
          strings('consolidation.groups.head', {'company': named(head['name'])}),
        formatsOf(context).list([for (final company in companies) named(company['name'])]),
        if (group['holds_all'] != true) partOf(context, group),
      ],
      chips: [
        if (group['archived_at'] != null)
          StateChip(strings('consolidation.groups.isPutAway'), Signal.none),
      ],
      onTap: onTap,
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
