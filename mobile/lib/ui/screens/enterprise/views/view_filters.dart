/// Everything a page told by the server can be asked, in one sheet: the days, what they are compared with, what the
/// page can be narrowed by, the currency and the tax. It is taken up as a whole by the button, so that a half chosen
/// span of days asks nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/enterprise/views_repository.dart' show narrowing;
import '../../../../l10n/strings.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/legal_view.dart' show ChoiceCell;
import '../../../../models/enterprise_view.dart';
import '../../../../models/papers.dart' show amidLines;
import 'figures.dart';
import 'view_question.dart';

String _daysOf(Strings strings, FiltersController filters) =>
    switch ((filters.preset, filters.customStart, filters.customEnd)) {
      ('custom', final start?, final end?) =>
        Formats(strings.locale.languageCode).range(isoDay(start), isoDay(end)) ?? '',
      _ => strings('range.${filters.preset}'),
    };

/// What stands beneath the company: which page of the area is read, where there are several, and what it is asked.
List<ChoiceCell> asksOf(BuildContext context, ViewQuestion question, List<ViewHead> views) {
  final strings = Strings.of(context);
  final open = views.where((one) => one.key == question.view).firstOrNull ?? question.head;
  // Until a page has answered nobody knows whether it is one of days.
  final isOfDays = question.head?.isOfDays ?? true;
  final set = question.set - (isOfDays || question.against == null ? 0 : 1);

  return [
    if (open != null && (views.length > 1 || (views.isNotEmpty && views.first.key != open.key)))
      ChoiceCell(
        label: phoneSay(strings, 'page'),
        value: open.title.of(strings),
        onTap: () async {
          final chosen = await showChoiceSheet<String>(
            context,
            title: groundSay(strings, 'contents.label'),
            value: question.view,
            choices: [
              // What is unusual for this kind of business stands last, and is opened like any other.
              for (final fits in const [true, false])
                for (final one in views)
                  if (one.fits == fits)
                    (
                      one.key,
                      one.title.of(strings),
                      fits ? one.about?.of(strings) : groundSay(strings, 'contents.unusual'),
                    ),
            ],
          );
          if (chosen != null) question.open(chosen);
        },
      ),
    ChoiceCell(
      label: groundSay(strings, 'filters'),
      value: [
        if (isOfDays) isolated(_daysOf(strings, question.filters)),
        if (set > 0 || !isOfDays) strings.plural('enterprise.ground.filtersSet', set),
      ].join(groundSay(strings, 'apart')),
      onTap: () => showSheet<void>(context, _Asks(question)),
    ),
  ];
}

/// Each amount in the currency it was booked in: what holds while no currency is chosen.
const _own = 'own';

class _Asks extends StatelessWidget {
  const _Asks(this.question);

  final ViewQuestion question;

  FiltersController get _filters => question.filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => groundSay(strings, 'filter.$key');
    final head = question.head;
    final takes = head?.filters ?? const <String>{};
    final isOfDays = head?.isOfDays ?? true;
    final currencies = {
      for (final one in question.choices['currency'] ?? const <ChoiceOf>[]) one.value,
      ?_filters.currency,
    };

    return FormSheet(
      title: groundSay(strings, 'filters'),
      action: phoneSay(strings, 'choose'),
      // They hold for every page of the app and are seldom changed for one: one line says what they are set to.
      folds: [
        (
          name: formatsOf(context).list(amidLines([word('currency'), word('tax_basis')])),
          asks: const {'currency', 'tax_basis'},
        ),
      ],
      held: {
        'days': _filters.preset,
        'from': _filters.customStart == null ? null : isoDay(_filters.customStart!),
        'to': _filters.customEnd == null ? null : isoDay(_filters.customEnd!),
        'against': question.against ?? 'none',
        'currency': _filters.currency ?? _own,
        'tax_basis': _filters.taxBasis,
        ...question.narrowed,
      },
      asks: (answers) => [
        if (isOfDays) ...[
          FormAsk.choice('days', word('days'), [
            for (final range in [...FiltersController.presets, 'custom'])
              (range, strings('range.$range'), null),
          ], required: true),
          if (answers['days'] == 'custom') ...[
            FormAsk.day('from', word('from'), required: true),
            FormAsk.day('to', word('to'), required: true),
          ],
          FormAsk.choice('against', word('against'), [
            for (final one in const ['none', 'previous', 'last_year'])
              (one, groundSay(strings, 'against.$one'), null),
          ], required: true),
        ],
        for (final name in narrowing)
          if (takes.contains(name))
            if (name == 'search')
              FormAsk.words(name, word(name), hint: word('searchFor'))
            else if (_choices(strings, name) case final choices when choices.isNotEmpty)
              // What an empty field means is no word for one that is filled.
              FormAsk.choice(
                name,
                word(name),
                choices,
                hint: '${answers[name] ?? ''}'.isEmpty ? word('any') : null,
              ),
        if (currencies.isNotEmpty)
          FormAsk.choice('currency', word('currency'), [
            (_own, word('ownCurrency'), null),
            for (final code in currencies) (code, isolated(code), null),
          ], required: true),
        FormAsk.choice('tax_basis', word('tax_basis'), [
          for (final one in const ['excluding_tax', 'including_tax'])
            (one, groundSay(strings, 'tax.$one'), null),
        ], required: true),
      ],
      wrong: (name, answers) =>
          name == 'to' &&
              answers['days'] == 'custom' &&
              '${answers['to'] ?? ''}'.compareTo('${answers['from'] ?? ''}') < 0
          ? word('daysTurned')
          : null,
      send: (answers) async {
        _apply(answers);

        return true;
      },
    );
  }

  /// Those the server names, and what a link chose besides.
  List<(String, String, String?)> _choices(Strings strings, String name) {
    final named = question.choices[name] ?? const <ChoiceOf>[];
    final chosen = question.narrowed[name];

    return [
      for (final one in named)
        (
          one.value,
          one.title.isName ? isolated(one.title.of(strings)) : one.title.of(strings),
          null,
        ),
      if (chosen != null && !named.any((one) => one.value == chosen))
        (chosen, strings('strategy.web.view.chosen'), null),
    ];
  }

  void _apply(Map<String, dynamic> answers) {
    String? said(String name) => switch (answers[name]) {
      final String value when value.trim().isNotEmpty => value.trim(),
      _ => null,
    };
    final (from, to) = (DateTime.tryParse(said('from') ?? ''), DateTime.tryParse(said('to') ?? ''));
    final range = said('days');
    if (range == 'custom' && from != null && to != null) {
      if (_filters.preset != 'custom' || from != _filters.customStart || to != _filters.customEnd) {
        _filters.setCustom(from, to);
      }
    } else if (range != null && range != 'custom' && range != _filters.preset) {
      _filters.setPreset(range);
    }
    final currency = said('currency') == _own ? null : said('currency');
    if (currency != _filters.currency) _filters.setCurrency(currency);
    if (said('tax_basis') case final tax? when tax != _filters.taxBasis) _filters.setTaxBasis(tax);

    final against = said('against');
    question.narrow({
      for (final name in narrowing)
        // A page that is not known yet keeps what a link chose of it.
        if (question.head == null || question.head!.filters.contains(name)) name: ?said(name),
    }, against: against == 'none' ? null : against);
  }
}
