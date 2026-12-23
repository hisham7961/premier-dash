/// A duty that a person adds to a company, beside the ones the rules find: one a rule here describes,
/// for a period nobody has worked out yet, or one no rule describes.
///
/// One that is on record is shown with its period and is not taken again. Where the name of another
/// turns out to be on record, the form leads to it. A list of them comes in from a file, on a page of
/// its own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'duty_pieces.dart';
import 'duty_screen.dart';
import 'entity_file_screen.dart';
import 'paper_pieces.dart';

/// The button that asks for one, or null for somebody who may not add any.
Widget? addDutyButton(BuildContext context, AuthController auth, VoidCallback onPressed) =>
    auth.user?.can('legal.manage_obligations') ?? false
    ? FloatingActionButton.extended(
        onPressed: onPressed,
        icon: const Icon(Icons.add_rounded),
        label: Text(Strings.of(context)('legal.duty.add.open')),
      )
    : null;

/// Asks for it and opens it once it is on record, or the one that was there before.
Future<void> addDuty(BuildContext context, Desk desk) async {
  final duties = DutiesRepository(desk.auth.api);
  final duty = await showSheet<Json>(
    context,
    LoadedSheet<Json>(
      load: () => duties.toAdd(desk.entityId),
      builder: (context, known) => _AddDuty(desk: desk, known: known),
    ),
  );
  if (duty == null || !context.mounted) return;

  final fromAList = duty['id'] == null;
  if (!fromAList && duty['was_there'] != true) {
    sayDone(context, Strings.of(context)('legal.duty.add.done'));
  }
  await openPage<void>(
    context,
    fromAList
        ? EntityFileScreen(desk: desk, holds: 'duties')
        : DutyScreen(desk: desk, id: idOf(duty['id'])),
  );
  if (context.mounted) await SectionedPage.refresh(context);
}

/// What stands for a duty no rule here describes, among the ones a rule does.
const _another = 'another';

class _AddDuty extends StatelessWidget {
  const _AddDuty({required this.desk, required this.known});

  final Desk desk;

  /// `{places: [{id, name, duties, from_events, unsettled}], topics, longest}`
  final Json known;

  List<Json> get _places => rowsOf(known['places']);

  /// Every duty a rule describes, with the place it is owed in.
  List<(Json, Json)> get _offered => [
    for (final place in _places)
      for (final duty in rowsOf(place['duties'])) (duty, place),
  ];

  static String? _key(Object? answer) => (answer as Choice?)?.$1;

  static bool _isHere(Json period) => period['on_record'] != null;

  List<Json> _periodsOf(Json answers) => rowsOf(
    _offered
        .where((one) => '${one.$1['rule_id']}' == _key(answers['which']))
        .firstOrNull
        ?.$1['periods'],
  );

  bool _isOwn(Json answers) => _offered.isEmpty || _key(answers['which']) == _another;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final asking = Asking(context, desk.auth);

    return FormSheet(
      title: strings('legal.duty.add.open'),
      body: _offered.isEmpty
          ? [strings('legal.duty.add.noRule'), ?_notOffered(strings, asking)].join(' ')
          : strings('legal.duty.add.body'),
      action: strings('legal.duty.add.do'),
      head: [
        if (EntityFileScreen.kindsFor(desk.auth).contains('duties'))
          LinkText(
            strings('legal.duty.add.fromAList'),
            onTap: () => Navigator.of(context).pop(const <String, dynamic>{}),
          ),
      ],
      held: {if (_places case [final only]) 'jurisdiction_id': _placeChoice(strings, only)},
      asks: (answers) => _asks(strings, asking, answers),
      settle: (name, answers) {
        if (name == 'which') answers.remove('period');
      },
      wrong: (name, answers) => _wrong(strings, name, answers),
      send: (answers) => _send(_asks(strings, asking, answers), answers),
      offer: (context, cause, _) => switch (mapOrNull(cause.payload['on_record'])) {
        final there? => LinkText(
          strings('legal.duty.add.openIt'),
          onTap: () => Navigator.of(context).pop({'id': there['id'], 'was_there': true}),
        ),
        null => null,
      },
    );
  }

  Choice _placeChoice(Strings strings, Json place) =>
      ('${place['id']}', nameOf(strings, place) ?? '', null);

  List<FormAsk> _asks(Strings strings, Asking asking, Json answers) {
    final periods = _periodsOf(answers);
    final isOwn = _isOwn(answers);
    final longest = mapOf(known['longest'])['basis'] as num?;

    return [
      if (_offered.isNotEmpty)
        pickAsk(
          'which',
          strings('legal.duty.duty'),
          required: true,
          hint: _notOffered(strings, asking),
          choices: [
            for (final (duty, place) in _offered)
              (
                '${duty['rule_id']}',
                _titled(
                  strings,
                  inLanguage(strings, duty['title'], duty['title_ar']) ?? '',
                  isTaken:
                      rowsOf(duty['periods']).isNotEmpty && rowsOf(duty['periods']).every(_isHere),
                ),
                nameOf(strings, place),
              ),
            (_another, strings('legal.duty.add.another'), null),
          ],
        ),
      if (periods.isNotEmpty)
        FormAsk.choice('period', strings('legal.duty.add.period'), [
          for (final period in periods)
            (
              '${period['key']}',
              _titled(strings, periodName(strings, period['key']), isTaken: _isHere(period)),
              asking.formats.range('${period['from']}', '${period['to']}'),
            ),
        ], required: true),
      if (isOwn) ...[
        ...inBoth(strings, 'title', strings('legal.duty.add.name')),
        pickAsk(
          'jurisdiction_id',
          strings('legal.applies.place'),
          required: true,
          choices: [for (final place in _places) _placeChoice(strings, place)],
        ),
        FormAsk.choice('topic', strings('legal.duty.subject'), [
          for (final topic in rowsOf(known['topics']))
            ('${topic['key']}', strings('legal.topic.${topic['key']}'), null),
        ], required: true),
      ],
      FormAsk.words(
        'basis',
        strings('legal.duty.add.basis'),
        hint: strings('legal.duty.add.basisHint', {'n': asking.formats.count(longest)}),
        required: true,
        lines: 3,
      ),
      if (isOwn) ...[
        FormAsk.day('due_on', strings('legal.duty.due'), hint: strings('legal.duty.add.dueHint')),
        asking.paper(
          desk.entityId,
          label: strings('legal.duty.add.paper'),
          hint: strings('legal.duty.add.paperHint'),
        ),
      ],
    ];
  }

  String _titled(Strings strings, String words, {required bool isTaken}) =>
      isTaken ? strings('legal.duty.add.onRecord', {'what': isolated(words)}) : words;

  /// The rules here that are not among the choices, and why.
  String? _notOffered(Strings strings, Asking asking) {
    final fromEvents = _places.fold(
      0,
      (sum, one) => sum + ((one['from_events'] as num?) ?? 0).toInt(),
    );
    final unsettled = {
      for (final place in _places)
        for (final rule in rowsOf(place['unsettled']))
          isolated(inLanguage(strings, rule['title'], rule['title_ar']) ?? ''),
    }.toList();
    final off = [
      for (final place in _places)
        if (place['is_switched_off'] == true) named(nameOf(strings, place)),
    ];
    final said = [
      if (off.isNotEmpty)
        strings('legal.duty.add.switchedOff', {'places': asking.formats.list(off)}),
      if (fromEvents > 0) strings.plural('legal.duty.add.fromEvents', fromEvents),
      if (unsettled.isNotEmpty)
        strings('legal.duty.add.unsettled', {'rules': asking.formats.list(unsettled)}),
    ];

    return said.isEmpty ? null : said.join(' ');
  }

  String? _wrong(Strings strings, String name, Json answers) {
    bool blank(String one) => '${answers[one] ?? ''}'.trim().isEmpty;

    return switch (name) {
      'title' ||
      'title_ar' when blank('title') && blank('title_ar') => strings('legal.frame.needed'),
      'period' =>
        _periodsOf(answers).any((one) => one['key'] == answers['period'] && _isHere(one))
            ? strings('legal.duty.add.onRecord', {
                'what': isolated(periodName(strings, answers['period'])),
              })
            : null,
      _ => null,
    };
  }

  Future<Json> _send(List<FormAsk> asked, Json answers) {
    final body = sendable(asked, answers);
    final rule = body.remove('which');

    return DutiesRepository(desk.auth.api)
        .add(desk.entityId, {if (rule is int) 'legal_rule_id': rule, ...body});
  }
}
