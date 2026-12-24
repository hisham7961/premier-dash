/// A page of the Legal & Compliance Center: its title, the center's navigation, whose filings it
/// reads, and its regions. `README.md` beside this file shows how a page is put together.
library;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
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
  const LegalSubject._(this._entity, this._period, this.directory, this.view, {this.every = false});

  final Map<String, dynamic>? _entity;
  final FilingPeriod? _period;

  /// Every company the reader may open is being read, and no one of them is chosen. Only on a page
  /// built with `several: true`, whose list then names the company of each line and opens it there.
  final bool every;

  /// The chosen row of `GET /legal/entities`. For a page built with `entity: true`, unless it is of
  /// [every] company.
  Map<String, dynamic> get entity => _entity!;
  int get entityId => (entity['id'] as num).toInt();

  /// For a page built with `period: true`.
  FilingPeriod get period => _period!;

  /// The whole answer the entity was chosen from, for the page that counts them.
  final Map<String, dynamic> directory;

  /// The country, the activity, the day and the legal form chosen, as the parameters of a request:
  /// those the page said it `follows`. Every request behind the page's figures and lists carries them.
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
    this.several = false,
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

  /// Its list can be read over every company the reader may open. Any other page goes on showing one
  /// company, and the frame says so.
  final bool several;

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

  /// Where this page stands, and whether every company was asked for there. A record opened out of its
  /// list is read under one company, and what is chosen there is not chosen here.
  late final int _depth;
  late bool _every;

  LegalScope get _scope => widget.filters.legal;

  @override
  void initState() {
    super.initState();
    _depth = _scope.depth;
    _every = _scope.every;
    widget.filters.addListener(_onFilters);
    _scope.addListener(_onChoice);
    _offerOne();
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    _scope.removeListener(_onChoice);
    super.dispose();
  }

  void _onChoice() {
    if (_scope.depth != _depth) return;
    setState(() => _every = _scope.every);
    _offerOne();
  }

  /// Which companies are read decides what this page may show. The dates and the currency of the
  /// reporting screens do not.
  void _onFilters() {
    if (setEquals(_companies, widget.filters.companyIds)) return;
    setState(() => _companies = {...widget.filters.companyIds});
    _offerOne();
  }

  String get _companiesKey => (_companies.toList()..sort()).join(',');

  /// Asked here as well as by the navigation, because a page is also opened from an alert, a task or
  /// a search hit, and a role can be taken away while the page is on the screen.
  bool get _permitted {
    final reader = widget.auth.user;

    return reader != null &&
        widget.module.opensTo(
          reader.canSomewhere,
          reader.engagedFor,
          given: reader.givenPages,
          area: widget.area,
        );
  }

  /// It is in a part they are engaged for, so what is missing is that it was assigned to them.
  bool get _notAssigned {
    final reader = widget.auth.user;

    return reader != null &&
        (reader.engagedFor?.contains(widget.area ?? widget.module.engagedArea) ?? false);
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

  /// Several companies at once are a permission of their own, and somebody from outside reads for one
  /// business at a time. Neither is asked for here, and the server refuses it whatever is asked.
  bool get _mayReadSeveral =>
      !_fromOutside && (widget.auth.user?.can('reports.view_combined') ?? false);

  /// The page is being read over every company, and not over the chosen one.
  bool get _ofEvery => widget.several && _every && _mayReadSeveral;

  /// What the page can be narrowed by. The choices are asked for with every business in view, so
  /// an adviser reads the whole of what the page has on the one of theirs. A legal form chooses among
  /// companies, so there is none to choose where one is read.
  Set<ViewPart> get _follows => _fromOutside
      ? const {}
      : {
          for (final part in widget.follows)
            if (part != ViewPart.form || !widget.entity || _ofEvery) part,
        };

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

  Set<int>? _askedFor;

  /// The companies to choose one of again, on a page that is of all of them and waits for none. Where
  /// they cannot be read, the page is not held up by it.
  Future<void> _offerOne() async {
    if (!_ofEvery || !_isOpen || _scope.directoryFor(_companies) != null) return;
    if (setEquals(_askedFor, _companies)) return;
    _askedFor = {..._companies};
    try {
      await _directory();
      if (mounted) setState(() {});
    } on ApiException {
      _askedFor = null;
    }
  }

  /// This register is turned off for the entity being read: it is read, and nothing new is begun.
  /// Nothing is begun over every company either, because what is written belongs to one.
  bool get _rests {
    if (_ofEvery) return true;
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
                title: !_notPart
                    ? null
                    : Strings.of(context)(
                        _notAssigned ? 'legal.portal.assigned.none' : 'legal.portal.notPart',
                      ),
                body: _notPart
                    ? Strings.of(context)(
                        _notAssigned ? 'legal.portal.assigned.askFor' : 'legal.portal.notPartBody',
                      )
                    : _missing(Strings.of(context)),
              ),
            )
          else if (_ofEvery)
            // Not of the companies chosen at the top, so it stands while they change: a record opened
            // out of it can bring another one into view.
            _regions(
              context,
              null,
              _scope.directoryFor(_companies) ?? const {},
              entities: _entitiesIn(_scope.directoryFor(_companies)),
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

  List<Map<String, dynamic>> _entitiesIn(Map<String, dynamic>? directory) => [
    for (final row in listOf(directory?['data']).whereType<Map<dynamic, dynamic>>())
      // An adviser turns to another business that engaged them on their own page, not here: what
      // the one opened to them is not open in the next.
      if (!_fromOutside || idOf(row['id']) == widget.auth.user?.engagedBy)
        row.cast<String, dynamic>(),
  ];

  Widget _forEntity(BuildContext context, Map<String, dynamic> directory) {
    final strings = Strings.of(context);
    final rows = _entitiesIn(directory);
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
        if (entity != null || _ofEvery || period != null || _follows.isNotEmpty) ...[
          _Choices(
            entity: entity,
            entities: entities,
            several: (
              every: _ofEvery,
              here: widget.several,
              offered: _mayReadSeveral && (_every || _scope.mayOpen(_companies) > 1),
              asked: _every,
            ),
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
          key: ValueKey(
            '${_ofEvery ? 'all' : '$_companiesKey/${entity?['id']}'}/${period?.key}/$view',
          ),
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
                  // It is read from the tax figures of the whole entity.
                  if (rests && (widget.auth.user?.opensWhole('tax_position') ?? false))
                    RegisterAtRest(
                      widget.module,
                      auth: widget.auth,
                      entity: (entity['id'] as num).toInt(),
                      takes: widget.stillTakes,
                    ),
                  ...widget.regions(
                    context,
                    LegalSubject._(entity, period, directory, view, every: _ofEvery),
                  ),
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

/// Whether all of the companies are being read, whether they can be here, whether there is more than one
/// for this reader to choose, and whether they were asked for.
typedef _Several = ({bool every, bool here, bool offered, bool asked});

/// Stands for all of them in the list of companies, where every other choice is a number of its own.
const _everyCompany = 0;

/// The choices the center remembers from page to page, and whose books stand behind them.
class _Choices extends StatelessWidget {
  const _Choices({
    required this.entity,
    required this.entities,
    required this.several,
    required this.period,
    required this.periods,
    required this.scope,
    required this.view,
  });

  final Map<String, dynamic>? entity;
  final List<Map<String, dynamic>> entities;
  final _Several several;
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
      return strings(switch (entity) {
        _ when booksAreKept(entity) => 'legal.frame.closedBooks',
        _ when readsOwnEntries(entity) => 'legal.frame.ownBooks',
        _ => 'legal.frame.noBooks',
      });
    }

    return strings('legal.frame.books', {
      'companies': Formats(strings.locale.languageCode)
          .list([for (final name in names) isolated(name)]),
    });
  }

  /// Every company is the first choice where the page can be read over all of them. Where it cannot,
  /// the list says so in its place.
  Future<void> _chooseEntity(BuildContext context, Strings strings) async {
    final chosen = await showChoiceSheet<int>(
      context,
      title: strings('legal.frame.entity'),
      note: several.offered && !several.here ? strings('legal.frame.everyCompanyNotHere') : null,
      value: several.every ? _everyCompany : (entity!['id'] as num).toInt(),
      choices: [
        if (several.offered && several.here)
          (_everyCompany, strings('legal.frame.everyCompany'), null),
        for (final row in entities)
          ((row['id'] as num).toInt(), legalEntityName(strings, row), _books(strings, row)),
      ],
    );
    if (chosen == null) return;
    chosen == _everyCompany ? scope.chooseEvery() : scope.chooseEntity(chosen);
  }

  /// What stands behind what is shown: that nothing is added up over several companies, or whose books
  /// the one is read from. Whoever asked for all of them and reads one is told that first.
  String _behind(Strings strings) {
    if (several.every) return strings('legal.frame.everyCompanyNote');

    return [
      if (several.asked)
        strings(several.here ? 'legal.frame.everyCompanyNotYours' : 'legal.frame.oneAtATime', {
          'company': isolated(legalEntityName(strings, entity!)),
        }),
      _books(strings, entity!),
    ].join(' ');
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
      if (entity != null || several.every)
        ChoiceCell(
          label: strings('legal.frame.entity'),
          value: several.every
              ? strings('legal.frame.everyCompany')
              : isolated(legalEntityName(strings, entity!)),
          onTap: entities.length > (several.every ? 0 : 1) || (several.offered && !several.every)
              ? () => _chooseEntity(context, strings)
              : null,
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
          if (entity != null || several.every) ...[
            const Divider(),
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 9, 14, 10),
              child: Text(
                _behind(strings),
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
