/// Every company the reader may see: those that exist, and apart from them those that are planned.
///
/// The two are never one total. A company that does not exist yet has nothing to comply with, and
/// counting it with the others would change what every figure about them means.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../data/entering_repository.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_words.dart';
import 'compliance_pieces.dart' show FirstFew;
import 'each_company.dart';
import 'entities_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_view.dart';
import 'market_pieces.dart' show Rights, openAndReturn;
import 'onboarding_screen.dart';
import 'paper_pieces.dart';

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

    final mayEnter = widget.auth.opens(LegalModule.onboarding);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Row(
          spacing: Space.two,
          children: [
            Expanded(child: picker),
            FindPick(
              term: _search,
              says: strings('legal.entities.searchHint'),
              onFind: (words) => setState(() => _search = words),
            ),
          ],
        ),
        // Named by what was asked, so that no company stands under a country it is not in.
        AsyncSection<(Json, Json?)>(
          key: ValueKey('$view $_search'),
          load: () async {
            final (found, begun) = (
              LegalRepository(widget.auth.api)
                  .entities(every: widget.every, search: _search, view: view),
              mayEnter ? EnteringRepository(widget.auth.api).begun() : Future<Json?>.value(),
            );
            await Future.wait<Object?>([found, begun]);

            return (await found, await begun);
          },
          rows: 6,
          panel: true,
          builder: (context, read) => _groups(context, read.$1, read.$2, viewed: view.isNotEmpty),
        ),
        if (mayEnter)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(
              strings('legal.entities.add'),
              sign: Signs.add,
              onPressed: () => openAndReturn(
                context,
                OnboardingScreen(auth: widget.auth, filters: widget.filters),
              ),
            ),
          ),
      ],
    );
  }

  Widget _groups(BuildContext context, Json answer, Json? start, {required bool viewed}) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer['data']);
    List<Json> of(String kind) => [
      for (final row in rows)
        if (row['kind'] == kind) row,
    ];
    // The one with the most on record first: those with little are what this page is opened for, and stand together at the end.
    final registered = of('registered')..sort((a, b) => _held(b).compareTo(_held(a)));
    final planned = of('planned');
    final begun = start != null && BegunCompanies.areIn(start)
        ? ([Cuts? grip]) => BegunCompanies(
            start,
            auth: widget.auth,
            filters: widget.filters,
            rank: Rank.signal,
            grip: grip,
          )
        : null;
    final plans = planned.isEmpty ? null : ([Cuts? grip]) => _planned(planned, grip);
    if (rows.isEmpty) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Tile(
            child: Blank(
              title: strings(
                _search.isNotEmpty
                    ? 'legal.compliance.noMatch'
                    : viewed
                    ? 'legal.view.nothing'
                    : 'legal.entities.noneBody',
              ),
            ),
          ),
          ?begun?.call(),
        ],
      );
    }

    final systems = listOf(mapOf(mapOf(answer['meta'])['scope'])['connection_ids']).toSet().length;
    Widget lead([Cuts? grip]) => _standing(registered, systems, grip);
    final second = registered.isEmpty ? null : begun ?? plans;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (second != null && Gripping.isFor(context))
          Gripping(above: lead, below: second, beneath: [if (second != plans) ?plans?.call()])
        else ...[
          if (registered.isNotEmpty) lead(),
          ?second?.call(),
          if (second != plans) ?plans?.call(),
        ],
        if (second != begun) ?begun?.call(),
      ],
    );
  }

  /// Null where the server does not say, as to somebody from outside: that is not none.
  static num? _counted(Json company) => company['fact_count'] as num?;
  static num _held(Json company) => _counted(company) ?? -1;

  /// Those that exist, each on one scale by how much of it is on record.
  Widget _standing(List<Json> some, int systems, [Cuts? grip]) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: FirstFew(
      count: some.length,
      most: _most,
      builder: (context, shown, more) {
        final strings = Strings.of(context);
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text3);
        final onOdoo = some.where((one) => connectionsOf(one).isNotEmpty).length;
        final without = some.where(_isAlone).length;
        final saysOnce = without > 1;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Headline(strings('legal.entities.all')),
            const SizedBox(height: Space.two),
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Expanded(
                  child: Text(
                    formatsOf(context).count(some.length),
                    style: FigureSize.hero.style(context),
                  ),
                ),
                if (onOdoo > 0)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(strings('legal.folder.onOdoo'), style: quiet),
                      Text(formatsOf(context).count(onOdoo), style: FigureSize.head.style(context)),
                    ],
                  ),
              ],
            ),
            const SizedBox(height: Space.four),
            if (some.every((company) => _counted(company) == null))
              for (final company in some.take(shown))
                EntryRow(
                  name: isolated(legalEntityName(strings, company)),
                  about: _about(strings, company, saysAlone: !saysOnce),
                  goesOn: true,
                  onTap: () => _open(company),
                )
            else ...[
              Text(strings('legal.entities.onRecord'), style: quiet),
              const SizedBox(height: Space.one),
              InHue(
                (hues) => hues.sky,
                child: Bars([
                  for (final company in some.take(shown))
                    Bar(
                      isolated(legalEntityName(strings, company)),
                      Decimal.tryParse('${_counted(company)}'),
                      about: _about(strings, company, saysAlone: !saysOnce),
                      onTap: () => _open(company),
                    ),
                ], measure: const Measure()),
              ),
            ],
            ...more,
            if (systems > 1)
              ProseText(strings.plural('legal.entities.manyConnections', systems), style: quiet),
            if (saysOnce) ...[
              const SizedBox(height: Space.three),
              AboveGrip(
                grip,
                child: Text(
                  '${strings('legal.entities.source.standalone')}: ${isolated(formatsOf(context).count(without))}',
                  style: quiet,
                ),
              ),
            ] else if (grip != null)
              AboveGrip(grip),
          ],
        );
      },
    ),
  );

  /// Without books on a system of accounts. Where several are, they are counted once under the rows and no row repeats it.
  static bool _isAlone(Json company) =>
      company['source'] == 'standalone' && booksOf(company).isEmpty;

  /// Where it is registered and under what number, whose books it has, and how it stands where that is not the usual.
  String _about(Strings strings, Json company, {bool saysAlone = true}) {
    final books = booksOf(company);
    final status = company['status'];

    return together(
      strings,
      amidLines([
        if (status != 'active') strings('legal.governance.entityStatus.$status'),
        isolated(whereIn(strings, company)),
        ?switch (company['registration_number']) {
          final Object number when '$number'.isNotEmpty => named(number),
          // Kept from somebody from outside, whether there is one or not.
          null when widget.auth.fromOutside => null,
          _ =>
            '${strings('legal.entities.number')}: ${amidLine(strings('legal.record.notRecorded'))}',
        },
        if ((books.isEmpty && (saysAlone || !_isAlone(company))) ||
            const {'multi_source', 'link_proposed'}.contains(company['source']))
          strings('legal.entities.source.${company['source']}'),
        if (books.isNotEmpty) formatsOf(context).list([for (final name in books) isolated(name)]),
      ]),
    );
  }

  /// Those nobody has formed yet: registered nowhere, without a number and without a standing.
  Widget _planned(List<Json> some, [Cuts? grip]) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.entities.source.planned'))),
            for (final company in some.take(_most))
              EntryRow(
                name: isolated(legalEntityName(strings, company)),
                about:
                    '${strings('legal.entities.plannedIn')}: ${isolated(whereIn(strings, company))}',
                goesOn: true,
                onTap: () => _open(company),
              ),
            const SizedBox(height: Space.one),
            ProseText(
              strings('legal.entities.plannedBody'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
          ],
        );
      },
    ),
  );
}
