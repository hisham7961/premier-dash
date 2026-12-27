/// What the registers of the Legal & Compliance Center are narrowed to, and the sheet that changes
/// it. `README.md` beside this file says how a page follows it.
library;

import 'package:flutter/foundation.dart' show setEquals;
import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../data/legal_choices.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart';
import '../../../theme/app_theme.dart';
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'form_asks.dart';

/// One choice at the top of a page: what it is, what it is set to, and the way to change it.
class ChoiceCell extends StatelessWidget {
  const ChoiceCell({
    super.key,
    required this.label,
    required this.value,
    required this.onTap,
    this.onClear,
  });

  final String label;
  final String value;

  /// Null where there is nothing else to choose.
  final VoidCallback? onTap;

  /// Null where there is nothing to take back.
  final VoidCallback? onClear;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    final cell = Semantics(
      button: onTap != null,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(14, 10, 8, 10),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(label, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
                    const SizedBox(height: 1),
                    Text(value, style: theme.textTheme.titleMedium),
                  ],
                ),
              ),
              if (onTap != null) Icon(Signs.down, size: 20, color: colors.muted),
            ],
          ),
        ),
      ),
    );

    return onClear == null
        ? cell
        : Row(
            children: [
              Expanded(child: cell),
              IconButton(
                onPressed: onClear,
                icon: const Icon(Signs.close, size: 20),
                tooltip: Strings.of(context)('legal.view.everything'),
              ),
            ],
          );
  }
}

/// The country, the activity, the day and the legal form the center remembers from page to page, in
/// words.
///
/// It names only what the page's own answer follows, so it never claims that a list was narrowed
/// that was not.
class ViewPicker extends StatefulWidget {
  const ViewPicker({super.key, required this.auth, required this.filters, required this.follows});

  final AuthController auth;
  final FiltersController filters;
  final Set<ViewPart> follows;

  @override
  State<ViewPicker> createState() => _ViewPickerState();
}

class _ViewPickerState extends State<ViewPicker> with Acts {
  Set<int> _askedFor = const {};

  LegalScope get _scope => widget.filters.legal;
  ViewChoices? get _choices => _scope.choicesFor(widget.filters.companyIds);

  bool _follows(ViewPart part) => widget.follows.contains(part);

  @override
  void initState() {
    super.initState();
    _name();
  }

  @override
  void didUpdateWidget(ViewPicker old) {
    super.didUpdateWidget(old);
    _name();
  }

  Future<ViewChoices> _read() async {
    final companies = {...widget.filters.companyIds};
    final choices = await LegalChoices(widget.auth.api).view();
    _scope.rememberChoices(companies, choices);

    return choices;
  }

  /// The name of what was chosen on another page. Where nothing was, there is nothing to ask for
  /// until somebody opens the sheet, which also says why it could not be.
  Future<void> _name() async {
    final companies = widget.filters.companyIds;
    final chosen =
        (_follows(ViewPart.place) && _scope.place != null) ||
        (_follows(ViewPart.activity) && _scope.activity != null);
    if (!chosen || _choices != null || setEquals(companies, _askedFor)) return;

    _askedFor = {...companies};
    try {
      await _read();
      if (mounted) setState(() {});
    } on ApiException {
      return;
    }
  }

  Future<void> _open() async {
    final asked = await act(() => sheetOf(context, () async => _choices ?? await _read(), _sheet));
    if (!asked && mounted && refusals.isNotEmpty) sayDone(context, refusals.first);
  }

  void _clear() => _scope.setView(
    place: _follows(ViewPart.place) ? null : _scope.place,
    activity: _follows(ViewPart.activity) ? null : _scope.activity,
    asOf: _follows(ViewPart.day) ? null : _scope.asOf,
    form: _follows(ViewPart.form) ? (null,) : null,
  );

  /// The countries the reader's own entities have something in come first, and say so.
  List<Choice> _countries(Strings strings, ViewChoices choices) {
    List<Choice> some({required bool own}) => [
      for (final (id, name, _) in placeChoices(strings, [
        for (final place in choices.countries)
          if ((place['is_yours'] == true) == own) place,
      ]))
        (id, name, own ? strings('legal.view.yours') : null),
    ];

    return [...some(own: true), ...some(own: false)];
  }

  List<Choice> _parts(Strings strings, ViewChoices choices, Object? country) {
    final id = int.tryParse('${country ?? ''}');

    return id == null
        ? const []
        : placeChoices(strings, [
            for (final place in choices.partsOf(id))
              {
                ...place,
                // The country itself is said over the list already.
                if (idOf(place['parent_id'] ?? id) != id)
                  'parent': choices.place(place['parent_id']),
              },
          ]);
  }

  Widget _sheet(ViewChoices choices) {
    final strings = Strings.of(context);
    final country = choices.countryOf(_scope.place)?['id'];
    final today = Formats.toBusiness(DateTime.now());

    return FormSheet(
      title: strings('legal.view.title'),
      body: strings('legal.view.note'),
      action: strings('filters.apply'),
      held: {
        'country': country == null ? null : '$country',
        'part': _scope.place == country ? null : '${_scope.place}',
        'activity': _scope.activity,
        'day': _scope.asOf,
        'form': _scope.form,
      },
      // A part is a part of the country it was chosen in.
      settle: (name, answers) {
        if (name == 'country') answers['part'] = null;
      },
      asks: (answers) => [
        if (_follows(ViewPart.place)) ...[
          FormAsk.choice(
            'country',
            strings('legal.view.place'),
            _countries(strings, choices),
            hint: strings('legal.view.everyPlace'),
          ),
          if (_parts(strings, choices, answers['country']) case final parts when parts.isNotEmpty)
            FormAsk.choice(
              'part',
              strings('legal.view.part'),
              parts,
              hint: strings('legal.view.wholeCountry'),
            ),
        ],
        if (_follows(ViewPart.activity))
          FormAsk.choice(
            'activity',
            strings('legal.view.activity'),
            [
              for (final one in choices.activities)
                ('${one['code']}', inLanguage(strings, one['label'], one['label_ar']) ?? '', null),
            ]..sort((a, b) => a.$2.compareTo(b.$2)),
            hint: strings('legal.view.everyActivity'),
          ),
        if (_follows(ViewPart.day))
          FormAsk.day(
            'day',
            strings('legal.view.day'),
            hint: strings('legal.view.dayHint'),
            to: DateTime.utc(today.year, today.month, today.day),
          ),
        if (_follows(ViewPart.form))
          FormAsk.choice('form', strings('legal.view.form'), [
            for (final form in choices.forms) (form, isolated(form), null),
          ], hint: strings(choices.forms.isEmpty ? 'legal.view.noForms' : 'legal.view.everyForm')),
      ],
      send: (answers) async {
        final place = int.tryParse('${answers['part'] ?? answers['country'] ?? ''}');
        _scope.setView(
          place: _follows(ViewPart.place) ? place : _scope.place,
          activity: _follows(ViewPart.activity) ? answers['activity'] as String? : _scope.activity,
          asOf: _follows(ViewPart.day) ? answers['day'] as String? : _scope.asOf,
          form: _follows(ViewPart.form) ? (answers['form'] as String?,) : null,
        );

        return true;
      },
    );
  }

  /// Each choice in words. One whose name has not come yet is still said to be a choice.
  List<String> _words(BuildContext context, Strings strings) {
    String place() {
      final chosen = _choices?.place(_scope.place);

      return chosen == null
          ? strings('legal.view.chosenPlace')
          : placeName(strings, {...chosen, 'parent': _choices?.place(chosen['parent_id'])});
    }

    String activity() {
      final chosen = _choices?.activity(_scope.activity);

      return inLanguage(strings, chosen?['label'], chosen?['label_ar']) ??
          strings('legal.view.chosenActivity');
    }

    return [
      if (_follows(ViewPart.place) && _scope.place != null) isolated(place()),
      if (_follows(ViewPart.activity) && _scope.activity != null) isolated(activity()),
      if (_scope.asOf case final day? when _follows(ViewPart.day))
        strings('legal.view.on', {'date': isolated(formatsOf(context).date(day))}),
      if (_scope.form case final form? when _follows(ViewPart.form)) isolated(form),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final words = _words(context, strings);
    final place = _follows(ViewPart.place) ? _choices?.place(_scope.place) : null;
    final country = _choices?.countryOf(place?['id']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ChoiceCell(
          label: strings('legal.view.shownFor'),
          value: words.isNotEmpty
              ? together(strings, words)
              : strings(switch (widget.follows.first) {
                  ViewPart.place => 'legal.view.everyPlace',
                  ViewPart.activity => 'legal.view.everyActivity',
                  ViewPart.day => 'legal.view.today',
                  ViewPart.form => 'legal.view.everyForm',
                }),
          onTap: busy ? null : _open,
          onClear: words.isEmpty ? null : _clear,
        ),
        // A part of a country leaves out what is recorded for the whole of it.
        if (place != null && country?['id'] != place['id'])
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 0, 14, 10),
            child: ProseText(
              strings('legal.view.partOnly', {'country': named(nameOf(strings, country))}),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
      ],
    );
  }
}
