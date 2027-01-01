/// What is in view in the workforce center, over every page. The head names the office under the page and changes it
/// there ([chooseOffice]); the row of the pages takes the views somebody kept and what the page can be narrowed to as
/// signs. Only what it *is* narrowed to stands in words, and only a page that can be drawn has a line for the way it is
/// read. It offers what the page being read follows and nothing else.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../data/workforce/workforce_desk.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show together;
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../state/workforce_view.dart';
import '../../kit/kit.dart' hide openPage;
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../center/kept_views.dart';
import '../legal/act_sheet.dart';
import '../legal/legal_view.dart' show ChoiceCell;
import '../strategy/parts/listing.dart' show CenterTabs;
import 'workforce_links.dart';
import 'workforce_modules.dart';

/// An office by its name, a group as one, and in words whatever keeps it from opening.
String officeTold(Strings strings, Map<String, dynamic> office) {
  String t(String key, String name) => strings('workforce.shell.bar.$key', {'name': name});
  final own = isolated(legalEntityName(strings, office));
  final name = WorkforceView.isGroup(office) ? t('group', own) : own;
  final why = office['why'];
  final state = why != null && why != 'off'
      ? 'closed'
      : office['id'] == null
      ? 'none'
      : '${office['state']}';

  return const {'off', 'paused', 'stopped', 'none', 'closed'}.contains(state)
      ? t('states.$state', name)
      : name;
}

/// The list a record is out of, where the reader may open it. In another office that list is opened, and not a record of
/// the same number.
WorkforceModule? _listOf(WorkforceModule module, AuthController auth) =>
    switch (workforceModule(module.behind ?? '')) {
      final list? when auth.opensPage(list.page) => list,
      _ => null,
    };

String _companies(Strings strings, Map<String, dynamic> group) => together(strings, [
  for (final one in WorkforceView.companiesOf(group)) isolated(legalEntityName(strings, one)),
]);

/// Whether the page can be asked for of another office than the one it is read for.
bool mayChooseOffice(WorkforceModule module, AuthController auth, WorkforceView view) =>
    view.offices.length > 1 && (!module.isRecord || _listOf(module, auth) != null);

/// Another office for the page [context] stands in. A record gives way to the list it is out of.
Future<void> chooseOffice(
  BuildContext context, {
  required WorkforceModule module,
  required AuthController auth,
  required FiltersController filters,
  required Map<String, dynamic>? office,
}) async {
  final strings = Strings.of(context);
  final view = filters.workforce;
  final chosen = await showChoiceSheet<String>(
    context,
    title: strings('workforce.shell.bar.office'),
    value: keyOfOffice(office),
    choices: [
      for (final one in view.offices)
        (
          keyOfOffice(one)!,
          officeTold(strings, one),
          WorkforceView.isGroup(one) ? _companies(strings, one) : null,
        ),
    ],
  );
  if (chosen == null || !context.mounted || chosen == keyOfOffice(office)) return;

  view.choose(chosen);
  if (module.isRecord) {
    Navigator.of(context).pushReplacement(
      MaterialPageRoute<void>(builder: (_) => _listOf(module, auth)!.screen(auth, filters)),
    );
  }
}

class OfficeBar extends StatefulWidget {
  const OfficeBar({
    super.key,
    required this.row,
    required this.module,
    required this.auth,
    required this.filters,
    required this.office,
    this.isFixed = false,
  });

  /// The row of the pages, with what else is chosen as signs in it.
  final Widget Function(List<Widget> marks) row;
  final WorkforceModule module;
  final AuthController auth;
  final FiltersController filters;

  /// The office in view, whether it is open or not. Null on a page that is about none.
  final Map<String, dynamic>? office;

  /// It only says which office is written for.
  final bool isFixed;

  @override
  State<OfficeBar> createState() => _OfficeBarState();
}

class _OfficeBarState extends State<OfficeBar> with Acts {
  /// What the office can be narrowed to, and which office that is.
  Map<String, dynamic> _choices = const {};
  int? _choicesOf;
  int? _askedOf;

  WorkforceView get _view => widget.filters.workforce;

  int? get _open => switch (widget.office) {
    final office? when _view.isOpenFor(office) => idOf(office['id']),
    _ => null,
  };

  /// A company is chosen among those of a group. The office of a single one has none to choose.
  Set<WorkforceFilter> get _takes => {
    for (final filter in WorkforceFilter.values)
      if (!widget.isFixed &&
          widget.module.takes.contains(filter) &&
          (filter == WorkforceFilter.days || widget.office != null) &&
          (filter != WorkforceFilter.entity || WorkforceView.isGroup(widget.office)))
        filter,
  };

  static const _named = {WorkforceFilter.department, WorkforceFilter.role};

  OfficeViewRepository get _repository =>
      OfficeViewRepository(WorkforceDesk.ofOffice(widget.auth.api, _open!));

  @override
  void initState() {
    super.initState();
    _name();
  }

  @override
  void didUpdateWidget(OfficeBar old) {
    super.didUpdateWidget(old);
    _name();
  }

  /// The names of what a link narrowed the page to. Where nothing is without a name there is nothing to ask
  /// for until somebody opens the sheet, which also says why it could not be.
  Future<void> _name() async {
    final isUnnamed = _takes
        .intersection(_named)
        .any((filter) => _view.chosen(filter) != null && _calledBy(filter) == null);
    if (!isUnnamed || _open == null || _askedOf == _open) return;
    _askedOf = _open;
    try {
      await _read();
      if (mounted) setState(() {});
    } on ApiException {
      return;
    }
  }

  Future<void> _read() async {
    final id = _open;
    if (id == null || _choicesOf == id) return;
    final choices = await _repository.choices();
    if (!mounted || id != _open) return;
    _choices = choices;
    _choicesOf = id;
  }

  List<Map<String, dynamic>> _of(WorkforceFilter filter) => switch (filter) {
    WorkforceFilter.entity => [
      for (final one in WorkforceView.companiesOf(widget.office ?? const {}))
        {...one, 'value': one['id']},
    ],
    _ when _choicesOf == _open => [for (final row in listOf(_choices[filter.name])) mapOf(row)],
    _ => const [],
  };

  Map<String, dynamic>? _calledBy(WorkforceFilter filter) {
    final chosen = _view.chosen(filter);

    return chosen?.named ??
        _of(filter).where((row) => '${row['value']}' == chosen?.value).firstOrNull;
  }

  Future<void> _narrow() async {
    // A failure is said on the sheet, which has the others all the same.
    var hasFailed = false;
    if (_takes.intersection(_named).isNotEmpty) {
      hasFailed = !await act(_read);
      if (!mounted) return;
      setState(() => refusals = const []);
    }
    await showSheet<void>(
      context,
      _Narrowing(filters: widget.filters, takes: _takes, of: _of, hasFailed: hasFailed),
    );
  }

  /// Each choice in words. Where none is made, that nothing is left out.
  String _words(Strings strings) {
    final words = [
      for (final filter in _takes)
        if (filter == WorkforceFilter.days)
          _daysTold(strings, widget.filters)
        else if (_view.chosen(filter) != null)
          switch (_calledBy(filter)) {
            final row? => legalEntityName(strings, row),
            null => strings('workforce.shell.bar.chosen'),
          },
    ];

    return words.isEmpty
        ? strings('workforce.shell.bar.everybody')
        : together(strings, [for (final word in words) isolated(word)]);
  }

  void _keptViews() {
    final repository = _repository;
    final office = _open!;
    showSheet<void>(
      context,
      KeptViews(
        words: 'workforce.shell.saved',
        load: repository.views,
        drop: repository.drop,
        nameOf: (page) => workforceModule(page)?.label,
        note: 'note',
        to: (context, view) => switch (workforceModule('${view['page']}')) {
          null => null,
          final module => workforceLink(
            context,
            '${Uri(path: module.address, queryParameters: {'office': '$office', for (final MapEntry(:key, :value) in mapOf(view['view']).entries) key: '$value'})}',
            auth: widget.auth,
            filters: widget.filters,
          ),
        },
        // The page of one record is no list that somebody narrowed.
        keep: widget.module.isRecord
            ? null
            : (name) => repository.keep(
                name: name,
                page: widget.module.page,
                view: {
                  ..._view.query(widget.module.takes),
                  if (widget.module.isDrawn) 'view': _view.way.name,
                },
              ),
      ),
    );
  }

  /// The days are always some, and are said; of the rest only what was chosen is.
  bool get _isNarrowed =>
      _takes.any((filter) => filter == WorkforceFilter.days || _view.chosen(filter) != null);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('workforce.shell.bar.$key', args);
    final office = widget.office;
    final canNarrow = _takes.isNotEmpty && (office == null || _open != null);
    final held = [
      if (canNarrow && _isNarrowed)
        ChoiceCell(label: t('shownFor'), value: _words(strings), onTap: busy ? null : _narrow),
    ];
    final notes = [
      if (WorkforceView.isGroup(office)) t('groupOf', {'companies': _companies(strings, office!)}),
    ];
    final isDrawn = widget.module.isDrawn && _open != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        widget.row([
          if (canNarrow && !_isNarrowed)
            RoundAct(
              Signs.tune,
              says: '${t('shownFor')}: ${t('everybody')}',
              onPressed: busy ? null : _narrow,
            ),
          if (_open != null && !widget.isFixed)
            RoundAct(
              Signs.bookmark,
              says: strings('workforce.shell.saved.title'),
              onPressed: _keptViews,
            ),
        ]),
        if (held.isNotEmpty || notes.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.two),
            child: ScopeLine(held, notes: notes),
          ),
        if (isDrawn)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.two),
            child: Semantics(
              container: true,
              label: t('views.label'),
              child: CenterTabs(
                tabs: [for (final way in OfficeWay.values) (way.name, t('views.${way.name}'))],
                value: _view.way.name,
                onChanged: (way) => _view.readAs(OfficeWay.values.byName(way)),
              ),
            ),
          ),
      ],
    );
  }
}

String _daysTold(Strings strings, FiltersController filters) {
  final (start, end) = (filters.customStart, filters.customEnd);
  if (filters.preset != 'custom' || start == null || end == null) {
    return strings('range.${filters.preset}');
  }

  return Formats(strings.locale.languageCode).range(isoDay(start), isoDay(end)) ?? '';
}

/// What a page is narrowed to, chosen together and taken up only by the button, so that a half chosen span
/// of days asks nothing.
class _Narrowing extends StatelessWidget {
  const _Narrowing({
    required this.filters,
    required this.takes,
    required this.of,
    required this.hasFailed,
  });

  final FiltersController filters;
  final Set<WorkforceFilter> takes;
  final List<Map<String, dynamic>> Function(WorkforceFilter filter) of;
  final bool hasFailed;

  WorkforceView get _view => filters.workforce;

  FormAsk _ask(Strings strings, WorkforceFilter filter) {
    String t(String key) => strings('workforce.shell.bar.$key');
    final named = [
      for (final row in of(filter))
        ('${row['value']}', legalEntityName(strings, row), null as String?),
    ];
    final chosen = _view.chosen(filter)?.value;

    return FormAsk.choice(filter.name, t('filters.${filter.name}'), [
      ...named,
      // Something the office no longer names is still what the page is narrowed by.
      if (chosen != null && !named.any((one) => one.$1 == chosen)) (chosen, t('chosen'), null),
    ], hint: t('any.${filter.name}'));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('workforce.shell.bar.$key');

    return FormSheet(
      title: t('shownFor'),
      body: hasFailed ? t('choicesFailed') : null,
      action: t('apply'),
      held: {
        'days': filters.preset,
        'from': filters.customStart == null ? null : isoDay(filters.customStart!),
        'to': filters.customEnd == null ? null : isoDay(filters.customEnd!),
        for (final filter in takes)
          if (filter.isOfAnOffice) filter.name: _view.chosen(filter)?.value,
      },
      asks: (answers) => [
        for (final filter in takes)
          if (filter.isOfAnOffice) _ask(strings, filter),
        if (takes.contains(WorkforceFilter.days)) ...[
          FormAsk.choice('days', t('filters.days'), [
            for (final range in [...FiltersController.presets, 'custom'])
              (range, strings('range.$range'), null),
          ], required: true),
          if (answers['days'] == 'custom') ...[
            FormAsk.day('from', t('filters.from'), required: true),
            FormAsk.day('to', t('filters.to'), required: true),
          ],
        ],
      ],
      wrong: (name, answers) =>
          name == 'to' &&
              answers['days'] == 'custom' &&
              '${answers['to'] ?? ''}'.compareTo('${answers['from'] ?? ''}') < 0
          ? t('daysWrong')
          : null,
      send: (answers) async {
        _apply(answers);

        return true;
      },
    );
  }

  void _apply(Map<String, dynamic> answers) {
    if (takes.contains(WorkforceFilter.days)) {
      final range = '${answers['days']}';
      final (from, to) = (
        DateTime.tryParse('${answers['from']}'),
        DateTime.tryParse('${answers['to']}'),
      );
      if (range == 'custom' && from != null && to != null) {
        if (range != filters.preset || from != filters.customStart || to != filters.customEnd) {
          filters.setCustom(from, to);
        }
      } else if (range != filters.preset) {
        filters.setPreset(range);
      }
    }
    _view.narrow({
      for (final filter in takes)
        if (filter.isOfAnOffice)
          filter: switch (answers[filter.name]) {
            final String value when value.isNotEmpty => (
              value: value,
              named: of(filter).where((row) => '${row['value']}' == value).firstOrNull,
            ),
            _ => null,
          },
    });
  }
}
