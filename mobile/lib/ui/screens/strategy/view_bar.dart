/// What is in view in a center, above every page of it: the company, what the page is narrowed to, and
/// the views somebody kept. It offers only what the page being read follows. The strategic center and
/// the connectivity center have the same bar.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show together;
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../state/strategy_view.dart';
import '../../../theme/app_theme.dart' show Space;
import '../../kit/scope.dart';
import '../../kit/signs.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../legal/act_sheet.dart';
import '../legal/legal_view.dart' show ChoiceCell;
import 'several_companies.dart';
import 'strategy_modules.dart';

/// What a page can be narrowed to now. Several companies have no brand and no market in common.
Set<StrategyFilter> takenBy(Set<StrategyFilter> takes, {required bool several}) => {
  for (final filter in StrategyFilter.values)
    if (takes.contains(filter) && !(several && filter.isOfACompany)) filter,
};

/// Whose records a page reads, in words.
String companiesInView(
  Strings strings,
  StrategyView view, {
  required About about,
  required Map<String, dynamic>? company,
  required List<int> group,
}) => switch (company) {
  _ when group.isNotEmpty => strings('strategy.web.view.severalNow', {
    'companies': together(strings, [
      for (final row in view.companies)
        if (group.contains(row['id'])) isolated(legalEntityName(strings, row)),
    ]),
  }),
  _ when about == About.group => strings('strategy.phone.unnamed'),
  final row? => companyTold(strings, row),
  null => strings('strategy.phone.unnamed'),
};

/// Stands for several companies in the list of them, where every other choice is a number.
const _several = 0;

/// Another company for the page, or several beside one another where it can show them.
Future<void> chooseCompany(
  BuildContext context,
  StrategyView view, {
  required FiltersController filters,
  required About about,
  required bool compares,
  required Map<String, dynamic>? company,
  required List<int> group,
}) async {
  final strings = Strings.of(context);
  final offersSeveral =
      about != About.company && compares && view.companies.where(view.isOpenFor).length > 1;
  final chosen = await showChoiceSheet<int>(
    context,
    title: strings('strategy.web.view.company'),
    value: group.isNotEmpty ? _several : (company == null ? null : idOf(company['id'])),
    choices: [
      if (about != About.group)
        for (final row in view.companies) (idOf(row['id']), companyTold(strings, row), null),
      if (offersSeveral) (_several, strings('strategy.web.view.several'), null),
    ],
  );
  if (chosen == null || !context.mounted) return;
  if (chosen == _several) return chooseSeveral(context, view);

  view.chooseCompany(chosen, alone: about != About.company);
  filters.bringIntoView(
    StrategyView.booksOf(view.companies.firstWhere((row) => row['id'] == chosen)),
  );
}

class ViewBar extends StatefulWidget {
  const ViewBar({
    super.key,
    required this.about,
    required this.takes,
    required this.view,
    required this.compares,
    required this.auth,
    required this.filters,
    required this.company,
    required this.group,
    this.choices,
    this.saved,
    this.asks,
    this.row,
  });

  /// Whom the page is about, and which filters it follows.
  final About about;
  final Set<StrategyFilter> takes;

  /// What the center of the page has in view.
  final StrategyView view;

  /// Whether this reader may put several companies beside one another here.
  final bool compares;

  /// Asks what the profile of a company names, in a center whose pages are narrowed by that.
  final Future<Map<String, dynamic>> Function(int company)? choices;

  /// The sheet with the views somebody kept, in a center that keeps them.
  final Widget Function(int company, {required bool several})? saved;

  /// What a page asks for in a sheet of its own, in place of what it is shown for.
  final List<ChoiceCell> Function(BuildContext context)? asks;

  /// The row of the pages, where the head says whose records are read: it takes what can be chosen besides as signs, and
  /// only what the page is narrowed to by now has a line of its own.
  final Widget Function(List<Widget> marks)? row;
  final AuthController auth;
  final FiltersController filters;

  /// The company in view, whether it is open or not. Null where the one a link named is not theirs.
  final Map<String, dynamic>? company;

  /// The several beside one another on a page that can show them.
  final List<int> group;

  @override
  State<ViewBar> createState() => _ViewBarState();
}

class _ViewBarState extends State<ViewBar> with Acts {
  /// What the profile of a company names, and whose that is.
  Map<String, dynamic> _choices = const {};
  int? _choicesOf;
  int? _askedOf;

  StrategyView get _view => widget.view;
  bool get _isSeveral => widget.group.isNotEmpty;
  Set<StrategyFilter> get _takes => takenBy(widget.takes, several: _isSeveral);

  int? get _open => switch (widget.company) {
    final row? when _view.isOpenFor(row) => idOf(row['id']),
    _ => null,
  };

  @override
  void initState() {
    super.initState();
    _name();
  }

  @override
  void didUpdateWidget(ViewBar old) {
    super.didUpdateWidget(old);
    _name();
  }

  /// The names of what a link narrowed the page to. Where nothing is without a name there is nothing to
  /// ask for until somebody opens the sheet, which also says why it could not be.
  Future<void> _name() async {
    final isUnnamed = _takes.any(
      (filter) => filter.isOfACompany && _view.chosen(filter) != null && _named(filter) == null,
    );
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
    final ask = widget.choices;
    if (id == null || ask == null || _choicesOf == id) return;
    final choices = await ask(id);
    if (id != _open) return;
    _choices = choices;
    _choicesOf = id;
  }

  List<Map<String, dynamic>> _of(StrategyFilter filter) => [
    if (_choicesOf == _open)
      for (final row in listOf(_choices[filter.name])) mapOf(row),
  ];

  Map<String, dynamic>? _named(StrategyFilter filter) {
    final chosen = _view.chosen(filter);

    return chosen?.named ??
        _of(filter).where((row) => '${row['value']}' == chosen?.value).firstOrNull;
  }

  Future<void> _narrow() async {
    // What a company is narrowed to is named by its profile. A failure is said on the sheet, which has
    // the others all the same.
    var hasFailed = false;
    if (_takes.any((filter) => filter.isOfACompany)) {
      final read = await act(_read);
      hasFailed = !read;
      if (!mounted) return;
      setState(() => refusals = const []);
    }
    await showSheet<void>(
      context,
      _Narrowing(
        view: _view,
        auth: widget.auth,
        filters: widget.filters,
        takes: _takes,
        of: _of,
        hasFailed: hasFailed,
      ),
    );
  }

  /// Each choice in words. Where none is made, that nothing is left out.
  List<String> _words(Strings strings) {
    String of(StrategyFilter filter) => switch (_view.chosen(filter)) {
      null => '',
      final chosen when filter == StrategyFilter.country =>
        countryName(strings, chosen.value) ?? chosen.value,
      _ => switch (_named(filter)) {
        final row? => legalEntityName(strings, row),
        null => strings('strategy.web.view.chosen'),
      },
    };

    final words = [
      for (final filter in _takes)
        switch (filter) {
          StrategyFilter.days => _days(strings),
          StrategyFilter.basis => strings(
            widget.filters.taxBasis == 'including_tax'
                ? 'filters.includingTax'
                : 'filters.excludingTax',
          ),
          StrategyFilter.currency => widget.filters.currency ?? '',
          _ => of(filter),
        },
    ].where((word) => word.isNotEmpty);

    return words.isEmpty
        ? [strings('strategy.web.view.everything')]
        : [for (final word in words) isolated(word)];
  }

  String _days(Strings strings) {
    final (start, end) = (widget.filters.customStart, widget.filters.customEnd);
    if (widget.filters.preset != 'custom' || start == null || end == null) {
      return strings('range.${widget.filters.preset}');
    }
    final formats = Formats(strings.locale.languageCode);

    return '${formats.date(isoDay(start))} – ${formats.date(isoDay(end))}';
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final readsOne = widget.about == About.company && _view.group.isNotEmpty;

    final row = widget.row;
    final words = _words(strings);
    final isWhole = words.length == 1 && words.single == strings('strategy.web.view.everything');

    final saved = switch (widget.saved) {
      final saved? when _open != null => ChoiceCell(
        label: strings('strategy.web.saved.title'),
        value: strings('strategy.web.saved.${_isSeveral ? 'title' : 'keep'}'),
        sign: Signs.bookmark,
        isBare: true,
        onTap: () => showSheet<void>(context, saved(_open!, several: _isSeveral)),
      ),
      _ => null,
    };
    final narrowed = _takes.isNotEmpty && (_isSeveral || _open != null)
        ? ChoiceCell(
            label: strings('strategy.web.view.shownFor'),
            value: together(strings, words),
            sign: row != null && isWhole ? Signs.filter : null,
            isBare: row != null && isWhole,
            onTap: busy ? null : _narrow,
          )
        : null;
    final notes = [if (readsOne) strings('strategy.web.view.oneHere')];

    if (row != null) {
      final line = [if (narrowed != null && !isWhole) narrowed];

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          row([if (isWhole) ?narrowed, ?saved]),
          if (line.isNotEmpty || notes.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: ScopeLine(line, notes: notes),
            ),
        ],
      );
    }

    final asked = switch (widget.asks) {
      final asks? when _isSeveral || _open != null => asks(context),
      _ => null,
    };
    final cells = [
      // Which page is read is chosen more often than of whom.
      if (asked != null && asked.length > 1) asked.first,
      ChoiceCell(
        label: strings('strategy.web.view.company'),
        value: companiesInView(
          strings,
          _view,
          about: widget.about,
          company: widget.company,
          group: widget.group,
        ),
        onTap: _view.companies.length > 1 || widget.company == null
            ? () => chooseCompany(
                context,
                _view,
                filters: widget.filters,
                about: widget.about,
                compares: widget.compares,
                company: widget.company,
                group: widget.group,
              )
            : null,
      ),
      if (asked != null) ...(asked.length > 1 ? asked.skip(1) : asked) else ?narrowed,
      ?saved,
    ];

    return ScopeLine(cells, notes: notes);
  }
}

/// What a page is narrowed to, chosen together and taken up only by the button, so that a half chosen
/// span of days asks nothing.
class _Narrowing extends StatelessWidget {
  const _Narrowing({
    required this.view,
    required this.auth,
    required this.filters,
    required this.takes,
    required this.of,
    required this.hasFailed,
  });

  final StrategyView view;
  final AuthController auth;
  final FiltersController filters;
  final Set<StrategyFilter> takes;
  final List<Map<String, dynamic>> Function(StrategyFilter filter) of;
  final bool hasFailed;

  StrategyView get _view => view;

  List<(String, String, String?)> _choices(Strings strings, StrategyFilter filter) {
    if (filter == StrategyFilter.country) {
      return [
        for (final MapEntry(key: code, value: name) in countriesOf(strings).entries)
          (code, name, null),
      ];
    }
    if (filter == StrategyFilter.basis) {
      return [
        ('excluding_tax', strings('filters.excludingTax'), null),
        ('including_tax', strings('filters.includingTax'), null),
      ];
    }
    if (filter == StrategyFilter.currency) {
      // The ones in use here, and not a list of every currency there is.
      final used = {
        auth.user?.reportingCurrency,
        for (final company in filters.available) company.currency,
        filters.currency,
      };

      return [for (final code in used.nonNulls.toList()..sort()) (code, isolated(code), null)];
    }
    final named = [
      for (final row in of(filter))
        (
          '${row['value']}',
          row['is_planned'] == true
              ? strings('strategy.web.view.planned', {'market': legalEntityName(strings, row)})
              : legalEntityName(strings, row),
          null as String?,
        ),
    ];
    final chosen = _view.chosen(filter)?.value;

    return [
      ...named,
      // Something the profile no longer names is still what the page is narrowed by.
      if (chosen != null && !named.any((one) => one.$1 == chosen))
        (chosen, strings('strategy.web.view.chosen'), null),
    ];
  }

  FormAsk _ask(Strings strings, StrategyFilter filter) {
    final choices = _choices(strings, filter);

    return FormAsk.choice(
      filter.name,
      strings('strategy.web.view.filters.${filter.name}'),
      choices,
      required: filter == StrategyFilter.basis,
      hint: filter == StrategyFilter.basis
          ? null
          : strings(
              filter.isOfACompany && choices.isEmpty && !hasFailed
                  ? 'strategy.web.view.noneNamed'
                  : 'strategy.web.view.any.${filter.name}',
            ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.web.view.$key');

    return FormSheet(
      title: t('shownFor'),
      body: hasFailed ? t('choicesFailed') : null,
      action: t('apply'),
      held: {
        'days': filters.preset,
        'from': filters.customStart == null ? null : isoDay(filters.customStart!),
        'to': filters.customEnd == null ? null : isoDay(filters.customEnd!),
        'basis': filters.taxBasis,
        'currency': filters.currency,
        for (final filter in takes)
          if (filter.isKeptHere) filter.name: _view.chosen(filter)?.value,
      },
      asks: (answers) => [
        if (takes.contains(StrategyFilter.days)) ...[
          FormAsk.choice('days', t('filters.days'), [
            for (final range in [...FiltersController.presets, 'custom'])
              (range, strings('range.$range'), null),
          ], required: true),
          if (answers['days'] == 'custom') ...[
            FormAsk.day('from', t('filters.from'), required: true),
            FormAsk.day('to', t('filters.to'), required: true),
          ],
        ],
        for (final filter in takes)
          if (filter != StrategyFilter.days) _ask(strings, filter),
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
    if (takes.contains(StrategyFilter.days)) {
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
    final basis = answers['basis'];
    if (takes.contains(StrategyFilter.basis) && basis is String && basis != filters.taxBasis) {
      filters.setTaxBasis(basis);
    }
    final currency = answers['currency'] as String?;
    if (takes.contains(StrategyFilter.currency) && currency != filters.currency) {
      filters.setCurrency(currency);
    }
    _view.narrow({
      for (final filter in takes)
        if (filter.isKeptHere)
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
