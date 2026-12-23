/// A page of the Legal & Compliance Center: its title, the center's navigation, whose filings it
/// reads, and its regions. `README.md` beside this file shows how a page is put together.
library;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart' show together;
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../filter_sheet.dart';
import 'legal_modules.dart';
import 'legal_nav.dart';
import 'legal_view.dart';
import 'register_at_rest.dart';
import 'what_it_needs.dart';

/// What a page is about: the legal entity and the filing period its reader chose, and what its
/// registers are narrowed to.
class LegalSubject {
  const LegalSubject._(this._entity, this._period, this.directory, this.view);

  final Map<String, dynamic>? _entity;
  final FilingPeriod? _period;

  /// The chosen row of `GET /legal/entities`. For a page built with `entity: true`.
  Map<String, dynamic> get entity => _entity!;
  int get entityId => (entity['id'] as num).toInt();

  /// For a page built with `period: true`.
  FilingPeriod get period => _period!;

  /// The whole answer the entity was chosen from, for the page that counts them.
  final Map<String, dynamic> directory;

  /// The country, the activity and the day chosen, as the parameters of a request: those the page
  /// said it `follows`. Every request behind the page's figures and lists carries them.
  final Map<String, String> view;

  /// Something is left out by it, so an empty list is not one that has nothing on record.
  bool get viewed => view.isNotEmpty;
}

class LegalPage extends StatefulWidget {
  const LegalPage({
    super.key,
    required this.module,
    required this.title,
    required this.auth,
    required this.filters,
    required this.regions,
    this.entity = false,
    this.period = false,
    this.follows = const {},
    this.area,
    this.now,
    this.actions = const [],
    this.floatingAction,
    this.foot,
    this.stillTakes = StillTakes.nothing,
  });

  final LegalModule module;
  final String title;
  final AuthController auth;
  final FiltersController filters;

  /// What the page shows, one under the other. Built anew, with nothing kept, whenever the
  /// entity, the period or the companies change.
  final List<Widget> Function(BuildContext context, LegalSubject subject) regions;

  /// The page answers for one legal entity, and shows its regions only once there is one.
  final bool entity;

  /// The page answers for one filing period.
  final bool period;

  /// The parts of the center's view its answer can be narrowed by. The page offers no others.
  final Set<ViewPart> follows;

  /// The part an engagement has to open before an adviser from outside may read this page, for a page
  /// that is read in another part of the center than the one it is listed under.
  final String? area;

  /// The day the periods on offer are counted back from. Stated by a test; today otherwise.
  final DateTime? now;

  final List<Widget> actions;
  final Widget? floatingAction;

  /// What stays in reach under the page while it is read: changes nobody has saved yet, for instance.
  final Widget? foot;

  /// What can still be written here while this register is turned off. Only the tax registers are
  /// read while they are off, and the page says that this one is.
  final StillTakes stillTakes;

  @override
  State<LegalPage> createState() => _LegalPageState();
}

class _LegalPageState extends State<LegalPage> {
  late final List<FilingPeriod> _periods = FilingPeriod.around(
    widget.now ?? Formats.toBusiness(DateTime.now()),
  );

  late Set<int> _companies = {...widget.filters.companyIds};

  LegalScope get _scope => widget.filters.legal;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_onFilters);
    _scope.addListener(_onChoice);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    _scope.removeListener(_onChoice);
    super.dispose();
  }

  void _onChoice() => setState(() {});

  /// Which companies are read decides what this page may show. The dates and the currency of the
  /// reporting screens do not.
  void _onFilters() {
    if (setEquals(_companies, widget.filters.companyIds)) return;
    setState(() => _companies = {...widget.filters.companyIds});
  }

  String get _companiesKey => (_companies.toList()..sort()).join(',');

  /// Asked here as well as by the navigation, because a page is also opened from an alert, a task or
  /// a search hit, and a role can be taken away while the page is on the screen.
  bool get _permitted {
    final reader = widget.auth.user;

    return reader != null &&
        widget.module.opensTo(reader.canSomewhere, reader.engagedFor, area: widget.area);
  }

  /// The permissions this page needs and its reader has for no company, so that they know what to ask
  /// the owner for. Null where one of them has no name among this app's words.
  String? _missing(Strings strings) {
    final missing = [
      for (final one in widget.module.permissions)
        if (!(widget.auth.user?.canSomewhere(one) ?? false))
          strings.or('permissions.named.$one', ''),
    ];
    if (missing.isEmpty || missing.contains('')) return null;

    return strings.plural('state.forbiddenNeeds', missing.length, {
      'names': together(strings, [for (final name in missing) isolated(name)]),
    });
  }

  /// An adviser from outside reads for the one business that engaged them: they choose among no
  /// companies, and what the center needs from its own staff is not theirs to put right.
  bool get _fromOutside => widget.auth.fromOutside;

  /// The one thing they can do about it is to ask whoever engaged them.
  bool get _notPart => _fromOutside && !_permitted;

  /// What the page can be narrowed by. The choices are asked for with every business in view, so
  /// an adviser reads the whole of what the page has on the one of theirs.
  Set<ViewPart> get _follows => _fromOutside ? const {} : widget.follows;

  /// Turned off for everything this reader can open. An alert or a link still reaches the page.
  bool get _isOff => widget.auth.user?.partsOff.contains(widget.module.name) ?? false;

  bool get _isOpen => _permitted && !_isOff;

  Future<Map<String, dynamic>> _directory() async {
    final companies = {..._companies};
    final answer = await LegalRepository(widget.auth.api).entities();
    _scope.remember(companies, answer);
    // Whether something new can be begun here is known only once the entity is.
    if (mounted && widget.floatingAction != null) setState(() {});

    return answer;
  }

  /// This register is turned off for the entity being read: it is read, and nothing new is begun.
  bool get _rests {
    if (!widget.entity) return false;
    final entity = _scope.entityIn([
      for (final row in listOf(_scope.directoryFor(_companies)?['data'])) mapOf(row),
    ]);

    return entity != null && restsFor(entity, widget.module);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: ScreenTitle(widget.title),
      actions: [
        if (_isOpen) ...widget.actions,
        if (!_fromOutside) ScopePill(filters: widget.filters, compact: true),
      ],
    ),
    floatingActionButton: _isOpen && !_rests ? widget.floatingAction : null,
    bottomNavigationBar: _isOpen ? widget.foot : null,
    body: SectionedPage(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          LegalNav(current: widget.module, auth: widget.auth, filters: widget.filters),
          if (!_isOpen)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 28),
              child: StateBlock(
                state: _permitted ? LoadState.off : LoadState.forbidden,
                title: _notPart ? Strings.of(context)('legal.portal.notPart') : null,
                body: _notPart
                    ? Strings.of(context)('legal.portal.notPartBody')
                    : _missing(Strings.of(context)),
              ),
            )
          else if (widget.entity)
            AsyncSection<Map<String, dynamic>>(
              key: ValueKey(_companiesKey),
              initial: _scope.directoryFor(_companies),
              load: _directory,
              rows: 4,
              panel: true,
              builder: _forEntity,
            )
          else
            _regions(context, null, const {}),
        ],
      ),
    ),
  );

  Widget _forEntity(BuildContext context, Map<String, dynamic> directory) {
    final strings = Strings.of(context);
    final rows = [
      for (final row in listOf(directory['data']).whereType<Map<dynamic, dynamic>>())
        // An adviser turns to another business that engaged them on their own page, not here: what
        // the one opened to them is not open in the next.
        if (!_fromOutside || idOf(row['id']) == widget.auth.user?.engagedBy)
          row.cast<String, dynamic>(),
    ];
    final entity = _scope.entityIn(rows);

    if (entity == null) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: strings('legal.frame.noEntity'),
          body: strings('legal.frame.noEntityBody'),
        ),
      );
    }

    return _regions(context, entity, directory, entities: rows);
  }

  Widget _regions(
    BuildContext context,
    Map<String, dynamic>? entity,
    Map<String, dynamic> directory, {
    List<Map<String, dynamic>> entities = const [],
  }) {
    final period = widget.period ? _scope.periodIn(_periods) : null;
    final view = _scope.viewFor(_follows);
    // One company can be without a part of the center that the next one has.
    final isOff = listOf(entity?['parts_off']).contains(widget.module.name);
    final rests = entity != null && restsFor(entity, widget.module);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (entity != null || period != null || _follows.isNotEmpty) ...[
          _Choices(
            entity: entity,
            entities: entities,
            period: period,
            periods: _periods,
            scope: _scope,
            view: _follows.isEmpty
                ? null
                : ViewPicker(auth: widget.auth, filters: widget.filters, follows: _follows),
          ),
          const SizedBox(height: 14),
        ],
        // Named by what the page is about, so that nothing below outlives it: one company's figures
        // never stand under another's name, even while the next ones are on their way.
        Column(
          key: ValueKey('$_companiesKey/${entity?['id']}/${period?.key}/$view'),
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 14,
          children: isOff
              ? const [
                  Padding(
                    padding: EdgeInsets.symmetric(vertical: 28),
                    child: StateBlock(state: LoadState.off),
                  ),
                ]
              : [
                  if (rests)
                    RegisterAtRest(
                      widget.module,
                      auth: widget.auth,
                      entity: (entity['id'] as num).toInt(),
                      takes: widget.stillTakes,
                    ),
                  ...widget.regions(context, LegalSubject._(entity, period, directory, view)),
                ],
        ),
        if (!isOff && !_fromOutside && !needNothing.contains(widget.module)) ...[
          const SizedBox(height: 14),
          WhatItNeeds(module: widget.module, auth: widget.auth, filters: widget.filters),
        ],
      ],
    );
  }
}

/// The choices the center remembers from page to page, and whose books stand behind them.
class _Choices extends StatelessWidget {
  const _Choices({
    required this.entity,
    required this.entities,
    required this.period,
    required this.periods,
    required this.scope,
    required this.view,
  });

  final Map<String, dynamic>? entity;
  final List<Map<String, dynamic>> entities;
  final FilingPeriod? period;
  final List<FilingPeriod> periods;
  final LegalScope scope;

  /// What the registers are narrowed to. Null on a page that follows none of it.
  final Widget? view;

  /// A legal entity and an Odoo company are different things: one with no verified link has no
  /// figures at all, and a reader who is not told that takes the page for a broken one.
  static String _books(Strings strings, Map<String, dynamic> entity) {
    if (entity['kind'] == 'planned') return strings('legal.frame.planned');

    final names = booksOf(entity);
    if (names.isEmpty) {
      return strings(booksAreKept(entity) ? 'legal.frame.closedBooks' : 'legal.frame.noBooks');
    }

    return strings('legal.frame.books', {
      'companies': Formats(strings.locale.languageCode)
          .list([for (final name in names) isolated(name)]),
    });
  }

  Future<void> _chooseEntity(BuildContext context, Strings strings) async {
    final chosen = await showChoiceSheet<int>(
      context,
      title: strings('legal.frame.entity'),
      value: (entity!['id'] as num).toInt(),
      choices: [
        for (final row in entities)
          ((row['id'] as num).toInt(), legalEntityName(strings, row), _books(strings, row)),
      ],
    );
    if (chosen != null) scope.chooseEntity(chosen);
  }

  Future<void> _choosePeriod(BuildContext context, Strings strings) async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('legal.frame.period'),
      value: period!.key,
      choices: [for (final row in periods) (row.key, row.label(strings), null)],
    );
    if (chosen != null) scope.choosePeriod(chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final stacked = MediaQuery.textScalerOf(context).scale(10) > 13;

    final cells = [
      if (entity != null)
        ChoiceCell(
          label: strings('legal.frame.entity'),
          value: isolated(legalEntityName(strings, entity!)),
          onTap: entities.length < 2 ? null : () => _chooseEntity(context, strings),
        ),
      if (period != null)
        ChoiceCell(
          label: strings('legal.frame.period'),
          value: period!.label(strings),
          onTap: () => _choosePeriod(context, strings),
        ),
    ];

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (stacked || cells.length < 2)
            for (final (index, cell) in cells.indexed) ...[if (index > 0) const Divider(), cell]
          else
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Expanded(flex: 3, child: cells.first),
                  const VerticalDivider(width: 1),
                  Expanded(flex: 2, child: cells.last),
                ],
              ),
            ),
          if (entity != null) ...[
            const Divider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 9, 14, 10),
              child: Text(
                _books(strings, entity!),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ),
          ],
          if (view case final picker?) ...[if (cells.isNotEmpty) const Divider(), picker],
        ],
      ),
    );
  }
}
