/// How several companies did over the same days, what each expects, where each sells, and what finished
/// reports of a group add up. The one that is chosen in what leads stands open in every part under it.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../core/formats.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart' show AsyncSection;
import '../../legal/act_sheet.dart';
import '../strategy_page.dart';
import '../parts/words.dart' show PartsBelow;
import 'compare_ahead.dart';
import 'compare_lead.dart';
import 'compare_regions.dart';
import 'compare_reports.dart';
import 'group_frame.dart';
import 'group_words.dart';

const _spans = ['year', 'quarter', 'month', 'own'];

/// Whole months before this one. They have to be over for every company, so none of them holds today.
Map<String, String> wholeMonths(int count, DateTime now) => {
  'from': Formats.apiDate(DateTime(now.year, now.month - count)),
  'to': Formats.apiDate(DateTime(now.year, now.month, 0)),
};

class CompareScreen extends StatefulWidget {
  const CompareScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// What a link asked for: `span`, `from`, `to`, `figure` and `months`.
  final Map<String, String> at;

  @override
  State<CompareScreen> createState() => _CompareScreenState();
}

class _CompareScreenState extends State<CompareScreen> {
  static final _day = RegExp(r'^\d{4}-\d{2}-\d{2}$');

  late String _span = _spans.contains(widget.at['span']) ? widget.at['span']! : 'year';
  late (String, String)? _own = switch ((widget.at['from'], widget.at['to'])) {
    (final from?, final to?) when _day.hasMatch(from) && _day.hasMatch(to) => (from, to),
    _ => null,
  };
  late String _figure = widget.at['figure'] == 'net_profit' ? 'net_profit' : 'ledger_revenue';
  late String _months = const ['6', '12'].contains(widget.at['months'])
      ? widget.at['months']!
      : '3';

  /// How those that are shown earn. It is chosen on the page and asked of nobody.
  String _model = '';

  /// The company that stands open in every part. The first of them until another is pressed.
  Object? _company;

  /// Twelve whole months are what the server takes by itself, by the clock of each company.
  Map<String, String> get _days => switch ((_span, _own)) {
    ('quarter', _) => wholeMonths(3, DateTime.now().toUtc()),
    ('month', _) => wholeMonths(1, DateTime.now().toUtc()),
    ('own', (final from, final to)) => {'from': from, 'to': to},
    _ => const {},
  };

  Future<void> _choose(String span) async {
    if (span != 'own') return setState(() => _span = span);

    final said = await showSheet<(String, String)>(
      context,
      FormSheet(
        title: told(context, 'compare.spans.own'),
        action: told(context, 'compare.show'),
        held: {'from': _own?.$1, 'to': _own?.$2},
        asks: (_) => [
          FormAsk.day('from', told(context, 'compare.from'), required: true),
          FormAsk.day('to', told(context, 'compare.to'), required: true),
        ],
        send: (answers) async => ('${answers['from']}', '${answers['to']}'),
      ),
    );
    if (said != null && mounted) {
      setState(() {
        _span = 'own';
        _own = said;
      });
    }
  }

  /// With what each earns with, out of its profile. The figures stand without it as well.
  Future<Json> _performance(GroupDesk desk) async {
    final (answer, ground) = await (
      desk.repository.performance(_days),
      desk.repository.ground().then<Json?>((it) => it, onError: (Object _) => null),
    ).wait;

    return {...answer, 'models': mapOf(mapOf(ground?['data'])['groups'])['model']};
  }

  /// How long they are. Which days that is stands under the name of the piece.
  ScopePick _daysPick(BuildContext context) => pickOf(
    context,
    label: told(context, 'compare.days'),
    choices: [for (final one in _spans) (one, told(context, 'compare.spans.$one'))],
    chosen: _span,
    says: switch ((_span, _own)) {
      ('own', (final from, final to)) => formatsOf(context).range(from, to),
      ('quarter', _) => toldOf(context, 'compare.months', 3),
      ('month', _) => toldOf(context, 'compare.months', 1),
      _ => toldOf(context, 'compare.months', 12),
    },
    onChoose: _choose,
  );

  /// What is expected, and how far ahead.
  List<ScopePick> _aheadPicks(BuildContext context) => [
    pickOf(
      context,
      label: told(context, 'compare.figure'),
      choices: [
        for (final one in const ['ledger_revenue', 'net_profit'])
          (one, told(context, 'compare.figures.$one')),
      ],
      chosen: _figure,
      onChoose: (one) => setState(() => _figure = one),
    ),
    pickOf(
      context,
      label: told(context, 'compare.howFar'),
      choices: [
        for (final one in const ['3', '6', '12'])
          (one, toldOf(context, 'compare.months', int.parse(one))),
      ],
      chosen: _months,
      onChoose: (one) => setState(() => _months = one),
    ),
  ];

  /// What stands over an answer that could not be read: what it was to tell, and what else can be asked for.
  Widget _unread(BuildContext context, String title, List<ScopePick> picks) => PartsBelow(
    spacing: Space.two,
    [Text(told(context, title), style: context.type.titleMedium), ScopeLine(picks)],
  );

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.portfolioCompare',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) => [
      GroupBody(
        auth: widget.auth,
        filters: widget.filters,
        subject: subject,
        current: 'portfolioCompare',
        parts: (context, desk) => [
          Sides([
            // Named by its days: what was read for others is not drawn under these.
            AsyncSection<Json>(
              key: ValueKey('did $_days'),
              load: desk.heard(orRefused(() => _performance(desk))),
              shape: const LeadShape(),
              over: (context) => _unread(context, 'compare.did', [_daysPick(context)]),
              builder: (context, answer) => switch (answer['refused']) {
                final ApiException cause => DaysRefused(cause, days: _daysPick(context)),
                _ => HowTheyDid(
                  desk,
                  answer,
                  company: _company,
                  onCompany: (one) => setState(() => _company = one),
                  days: _daysPick(context),
                  model: _model,
                  onModel: (one) => setState(() => _model = one),
                ),
              },
            ),
            Aside(
              AsyncSection<Json>(
                key: ValueKey('regions $_days'),
                load: desk.heard(orRefused(() => desk.repository.regions(_days))),
                called: told(context, 'compare.regions'),
                panel: true,
                builder: (context, answer) => switch (answer['refused']) {
                  // It is said once, where the days are read first.
                  ApiException() => const SizedBox.shrink(),
                  _ => WhereTheySell(answer, company: _company),
                },
              ),
            ),
            Aside(
              AsyncSection<Json>(
                key: ValueKey('ahead $_figure $_months'),
                load: desk.heard(() => desk.repository.ahead(figure: _figure, months: _months)),
                rows: 6,
                panel: true,
                over: (context) => _unread(context, 'compare.ahead', _aheadPicks(context)),
                builder: (context, answer) =>
                    WhatTheyExpect(answer, company: _company, picks: _aheadPicks(context)),
              ),
            ),
            AsyncSection<Json>(
              load: desk.heard(desk.repository.reports),
              called: told(context, 'compare.reports'),
              panel: true,
              builder: (context, answer) => AddedUp(desk, answer),
            ),
          ]),
        ],
      ),
    ],
  );
}

/// One choice of a piece: what is chosen in sight, all of them in a sheet that closes on the choice.
ScopePick pickOf(
  BuildContext context, {
  required String label,
  required List<(String, String)> choices,
  required String chosen,
  required ValueChanged<String> onChoose,
  String? says,
}) => ScopePick(
  label: label,
  value: says ?? choices.where((one) => one.$1 == chosen).firstOrNull?.$2 ?? isolated(chosen),
  onTap: () => unawaited(
    openSheet<void>(
      context,
      title: label,
      fits: true,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (value, words) in choices)
            ChoiceRow(
              words,
              isChosen: value == chosen,
              onTap: () {
                Navigator.pop(sheet);
                onChoose(value);
              },
            ),
        ],
      ),
    ),
  ),
);
