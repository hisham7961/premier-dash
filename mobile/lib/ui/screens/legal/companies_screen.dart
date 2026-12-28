/// Every company the reader may see: those that exist, and apart from them those that are planned.
///
/// The two are never one total. A company that does not exist yet has nothing to comply with, and
/// counting it with the others would change what every figure about them means.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/entering_repository.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_words.dart';
import 'compliance_pieces.dart' show FirstFew, RowTile, RowsCard;
import 'each_company.dart';
import 'entities_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_view.dart';
import 'market_pieces.dart' show Rights, openAndReturn;
import 'onboarding_screen.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';

/// The list on a page of its own, for whoever reads one company at a time.
class CompaniesScreen extends StatelessWidget {
  const CompaniesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.entities,
    title: Strings.of(context)('legal.entities.title'),
    auth: auth,
    filters: filters,
    regions: (context, _) => [CompaniesFound(auth: auth, filters: filters)],
  );
}

/// The companies with where each is registered, its number, whose books it has and how it stands, and
/// what finds one among them: a name or a number, a country, a legal form.
///
/// What narrows the list stands with it and not in the frame of the page, so that a name somebody
/// typed is still there after they chose a country.
class CompaniesFound extends StatefulWidget {
  const CompaniesFound({super.key, required this.auth, required this.filters, this.every = false});

  final AuthController auth;
  final FiltersController filters;

  /// Every company the reader may open, whichever are chosen at the top. Several together are a
  /// permission of their own, which the page asks for before it offers them.
  final bool every;

  @override
  State<CompaniesFound> createState() => _CompaniesFoundState();
}

class _CompaniesFoundState extends State<CompaniesFound> {
  String _search = '';

  LegalScope get _scope => widget.filters.legal;

  /// How many of a kind are drawn before somebody asks for the rest.
  static const _most = 50;

  /// Opens the company, and is done when its reader is back at the list, which stays as it was.
  /// Whoever reads one company at a time has chosen this one for the rest of the center too.
  Future<void> _open(Json company) async {
    final page = EntitiesScreen(auth: widget.auth, filters: widget.filters, fromTheList: true);

    if (widget.every) {
      await Desk.ofEvery(auth: widget.auth, filters: widget.filters).openUnder(
        context,
        {'legal_entity_id': company['id']},
        (_) => page,
        title: Strings.of(context)('legal.entities.title'),
      );
    } else {
      _scope.chooseEntity(idOf(company['id']));
      await openPage<void>(context, page);
    }
    if (mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final picker = ViewPicker(
      auth: widget.auth,
      filters: widget.filters,
      follows: const {ViewPart.place, ViewPart.form},
    );
    final view = _scope.viewFor(picker.follows);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SearchField(
          label: strings('legal.entities.search'),
          hint: strings('legal.entities.searchHint'),
          value: _search,
          onChanged: (words) => setState(() => _search = words),
        ),
        picker,
        // Named by what was asked, so that no company stands under a country it is not in.
        AsyncSection<Json>(
          key: ValueKey('$view $_search'),
          load: () =>
              LegalRepository(widget.auth.api)
                  .entities(every: widget.every, search: _search, view: view),
          rows: 6,
          builder: (context, answer) => _groups(context, answer, viewed: view.isNotEmpty),
        ),
        if (widget.auth.opens(LegalModule.onboarding)) ...[
          AsyncSection<Json>(
            title: strings('legal.onboarding.unfinished'),
            load: EnteringRepository(widget.auth.api).begun,
            builder: (context, start) => BegunCompanies.areIn(start)
                ? BegunCompanies(start, auth: widget.auth, filters: widget.filters)
                : const SizedBox.shrink(),
          ),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: OutlinedButton(
              onPressed: () => openAndReturn(
                context,
                OnboardingScreen(auth: widget.auth, filters: widget.filters),
              ),
              child: Text(strings('legal.entities.add')),
            ),
          ),
        ],
      ],
    );
  }

  Widget _groups(BuildContext context, Json answer, {required bool viewed}) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer['data']);
    if (rows.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          body: strings(
            _search.isNotEmpty
                ? 'legal.compliance.noMatch'
                : viewed
                ? 'legal.view.nothing'
                : 'legal.entities.noneBody',
          ),
        ),
      );
    }

    final systems = listOf(mapOf(mapOf(answer['meta'])['scope'])['connection_ids']).toSet().length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final kind in const ['registered', 'planned'])
          if ([
                for (final row in rows)
                  if (row['kind'] == kind) row,
              ]
              case final some when some.isNotEmpty)
            FirstFew(
              count: some.length,
              most: _most,
              builder: (context, shown, more) => RowsCard(
                title: strings.plural('legal.entities.group.$kind', some.length),
                note: kind == 'planned' ? strings('legal.entities.plannedBody') : null,
                rows: [for (final company in some.take(shown)) _row(context, company)],
                foot: more,
              ),
            ),
        if (systems > 1)
          ProseText(
            strings.plural('legal.entities.manyConnections', systems),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Json company) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    // A company that is not formed yet is registered nowhere, has no number and no standing.
    final planned = company['kind'] == 'planned';
    final books = booksOf(company);

    Widget line(String label, String value) => FigureRow(
      start: Text(strings(label), style: theme.textTheme.bodySmall),
      end: Text(value, style: theme.textTheme.bodyMedium),
    );

    return RowTile(
      title: isolated(legalEntityName(strings, company)),
      chips: planned ? const [] : standingsOf(strings, company),
      onTap: () => _open(company),
      children: [
        line(
          planned ? 'legal.entities.plannedIn' : 'legal.entities.where',
          isolated(whereIn(strings, company)),
        ),
        if (!planned) ...[
          line('legal.entities.number', switch (company['registration_number']) {
            final Object number when '$number'.isNotEmpty => isolated('$number'),
            _ => strings('legal.record.notRecorded'),
          }),
          if (books.isNotEmpty)
            line(
              'legal.entities.books',
              formatsOf(context).list([for (final name in books) isolated(name)]),
            ),
        ],
      ],
    );
  }
}
