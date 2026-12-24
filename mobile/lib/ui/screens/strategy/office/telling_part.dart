/// How and when this reader wants to be told of briefs, who stands in for them, and which ways are there at
/// all. Everything here is the reader's own, and on their own clock.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../notifications_screen.dart';
import '../parts/asked_acts.dart';
import '../parts/said.dart';
import '../parts/words.dart' show PartsBelow;
import 'office_parts.dart';
import 'write_brief.dart' show rhythms;

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'settings.$key', args);

/// An hour of a clock, as every clock of the application is written.
String _clock(Object? hour) => '${'$hour'.padLeft(2, '0')}:00';

/// Sunday is 0, as the server counts them.
String _weekday(BuildContext context, Object? day) => Strings.of(context)('weekday.$day');

class HowToldPart extends StatelessWidget {
  const HowToldPart({super.key, required this.desk});

  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<(Json, List<Json>)>(
    rows: 6,
    load: () => (desk.repository.settings(), desk.repository.people()).wait,
    builder: (context, answer) {
      final (settings, people) = answer;

      return PartsBelow([
        RowsCard(
          title: _t(context, 'rhythms'),
          note: _t(context, 'rhythmsNote', {'zone': isolated('${settings['zone']}')}),
          rows: [for (final kind in rhythms) _Rhythm(kind, settings: settings, desk: desk)],
        ),
        _Mine(settings, people: people, desk: desk),
        _Ways(rowsOf(settings['channels']), desk: desk),
      ]);
    },
  );
}

/// Whether they are told of one kind of brief, and when. Each change is kept as it is made.
class _Rhythm extends StatefulWidget {
  const _Rhythm(this.kind, {required this.settings, required this.desk});

  final String kind;
  final Json settings;
  final OfficeDesk desk;

  @override
  State<_Rhythm> createState() => _RhythmState();
}

class _RhythmState extends State<_Rhythm> with Acts {
  Json get _set => mapOf(mapOf(widget.settings['rhythms'])[widget.kind]);

  /// What the rhythm of this kind asks for besides its hour.
  List<String> get _parts => switch (widget.kind) {
    'daily' => const ['weekdays'],
    'weekly' => const ['weekday'],
    'annual' => const ['day', 'month'],
    _ => const ['day'],
  };

  String get _dayLabel => _t(context, widget.kind == 'quarterly' ? 'dayOfQuarter' : 'day');

  Future<void> _keep(Json change) => widget.desk.repository.set({
    'rhythms': {widget.kind: change},
  });

  String get _when {
    final formats = formatsOf(context);
    String says(String name, String value) =>
        Strings.of(context)('strategy.parts.says', {'name': name, 'value': value});

    return [
      says(_t(context, 'hour'), isolated(_clock(_set['hour']))),
      for (final part in _parts)
        switch (part) {
          'weekdays' => says(
            _t(context, 'weekdays'),
            formats.list([for (final day in listOf(_set[part])) _weekday(context, day)]),
          ),
          'weekday' => says(_t(context, 'weekday'), _weekday(context, _set[part])),
          'month' => says(_t(context, 'month'), formats.monthName(howMany(_set[part]))),
          _ => says(_dayLabel, countOf(context, _set[part])),
        },
    ].join('\n');
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final name =
        sentence(
          context,
          rowsOf(widget.settings['kinds'])
              .where((one) => one['kind'] == widget.kind)
              .firstOrNull?['name'],
        ) ??
        say(context, 'kinds.${widget.kind}');
    final isOn = _set['is_on'] == true;

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(name),
            subtitle: isOn ? Text(_when, style: small) : null,
            value: isOn,
            onChanged: busy
                ? null
                : (on) => act(() async {
                    await _keep({'is_on': on});
                    if (context.mounted) await settledOn(context, _t(context, 'saved'));
                  }),
          ),
          if (isOn)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(
                style: TextButton.styleFrom(
                  minimumSize: const Size(48, 44),
                  padding: const EdgeInsets.symmetric(horizontal: 4),
                ),
                onPressed: busy ? null : () => act(() => _change(name).form!(context)),
                child: Text(strings('app.edit'), semanticsLabel: '${strings('app.edit')}: $name'),
              ),
            ),
          RefusalNote(refusals),
        ],
      ),
    );
  }

  PageAct _change(String name) {
    final formats = formatsOf(context);
    List<(String, String, String?)> upTo(int from, int to, String Function(int) called) => [
      for (var one = from; one <= to; one++) ('$one', called(one), null),
    ];

    return askAct(
      Strings.of(context)('app.edit'),
      title: name,
      action: _t(context, 'save'),
      done: _t(context, 'saved'),
      held: {
        for (final part in ['hour', ..._parts])
          part: part == 'weekdays' ? [...listOf(_set[part])] : '${_set[part] ?? ''}',
      },
      asks: () async =>
          (_) => [
            FormAsk.choice('hour', _t(context, 'hour'), upTo(0, 23, _clock), required: true),
            for (final part in _parts)
              switch (part) {
                'weekdays' => FormAsk.own(
                  part,
                  _t(context, part),
                  (value, onChanged, _) => _Weekdays(listOf(value), onChanged: onChanged),
                ),
                'weekday' => FormAsk.choice(
                  part,
                  _t(context, part),
                  upTo(0, 6, (day) => _weekday(context, day)),
                  required: true,
                ),
                'month' => FormAsk.choice(
                  part,
                  _t(context, part),
                  upTo(1, 12, formats.monthName),
                  required: true,
                ),
                _ => FormAsk.choice(
                  part,
                  _dayLabel,
                  upTo(1, 28, (day) => formats.count(day)),
                  required: true,
                ),
              },
          ],
      send: (answers) {
        final days = [for (final day in listOf(answers['weekdays'])) howMany(day)]..sort();

        return _keep(
          // Without any day it is turned off, and not left on with nothing.
          _parts.contains('weekdays') && days.isEmpty
              ? {'is_on': false}
              : {
                  for (final part in ['hour', ..._parts])
                    part: part == 'weekdays' ? days : howMany(answers[part]),
                },
        );
      },
    );
  }
}

class _Weekdays extends StatelessWidget {
  const _Weekdays(this.chosen, {required this.onChanged});

  final List<dynamic> chosen;
  final ValueChanged<Object?> onChanged;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 6,
    children: [
      Text(_t(context, 'weekdays'), style: Theme.of(context).textTheme.titleSmall),
      Wrap(
        spacing: 8,
        runSpacing: 4,
        children: [
          for (var day = 0; day < 7; day++)
            FilterChip(
              label: Text(_weekday(context, day)),
              selected: chosen.contains(day),
              onSelected: (on) => onChanged([
                for (final one in chosen)
                  if (one != day) one,
                if (on) day,
              ]),
            ),
        ],
      ),
    ],
  );
}

/// What comes first in a brief, its language, what is told at once, and who is asked instead.
class _Mine extends StatelessWidget {
  const _Mine(this.settings, {required this.people, required this.desk});

  final Json settings;
  final List<Json> people;
  final OfficeDesk desk;

  static const _places = ['first', 'second', 'third'];

  @override
  Widget build(BuildContext context) {
    final standIn = mapOrNull(settings['stand_in']);
    final isGone = standIn != null && standIn['may_still_see_it'] != true;
    final first = listOf(settings['puts_first']);
    final sections = rowsOf(settings['sections']);
    String? named_(Object? key) =>
        sentence(context, sections.where((one) => one['key'] == key).firstOrNull?['name']);
    final within = settings['answer_within_hours'];

    return SectionCard(
      title: _t(context, 'mine'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (isGone)
            NoteBox(
              tone: Urgency.danger,
              lines: [
                _t(context, 'standInGone', {'name': named(standIn['name'])}),
              ],
            ),
          for (final (index, place) in _places.indexed)
            if (index == 0 || first.length > index)
              FactRow(
                _t(context, place),
                value: named_(first.elementAtOrNull(index)) ?? _t(context, 'asWritten'),
              ),
          FactRow(
            _t(context, 'language'),
            value: _t(context, 'languages.${settings['language'] ?? 'none'}'),
          ),
          FactRow(_t(context, 'tellsFrom'), value: _t(context, 'tells.${settings['tells_from']}')),
          if (settings['paused_until'] case final day?)
            FactRow(_t(context, 'paused'), value: isolated(dayOf(context, day) ?? '')),
          if (!isGone)
            FactRow(
              _t(context, 'standIn'),
              value: standIn == null ? _t(context, 'nobody') : named(standIn['name']),
            ),
          if (within != null) FactRow(_t(context, 'within'), value: countOf(context, within)),
          const SizedBox(height: 8),
          ActBar(firm: false, first: _change(context, isGone ? null : standIn)),
        ],
      ),
    );
  }

  PageAct _change(BuildContext context, Json? standIn) {
    final first = listOf(settings['puts_first']);
    List<(String, String, String?)> choices(String group, List<String> keys) => [
      for (final key in keys) (key, _t(context, '$group.$key'), null),
    ];

    return askAct(
      Strings.of(context)('app.edit'),
      title: _t(context, 'mine'),
      action: _t(context, 'save'),
      done: _t(context, 'saved'),
      held: {
        for (final (index, place) in _places.indexed) place: first.elementAtOrNull(index),
        'language': settings['language'],
        'tells_from': settings['tells_from'],
        'paused_until': settings['paused_until'],
        'stand_in_id': standIn == null ? null : '${standIn['id']}',
        'answer_within_hours': '${settings['answer_within_hours'] ?? ''}',
      },
      asks: () async =>
          (_) => [
            for (final place in _places)
              FormAsk.choice(place, _t(context, place), hint: _t(context, 'asWritten'), [
                for (final one in rowsOf(settings['sections']))
                  ('${one['key']}', sentence(context, one['name']) ?? '${one['key']}', null),
              ]),
            FormAsk.choice(
              'language',
              _t(context, 'language'),
              hint: _t(context, 'languages.none'),
              choices('languages', const ['ar', 'en']),
            ),
            FormAsk.choice(
              'tells_from',
              _t(context, 'tellsFrom'),
              choices('tells', const ['critical', 'high', 'none']),
              required: true,
            ),
            FormAsk.day('paused_until', _t(context, 'paused'), hint: _t(context, 'pausedHint')),
            FormAsk.choice('stand_in_id', _t(context, 'standIn'), hint: _t(context, 'nobody'), [
              for (final one in people) ('${one['id']}', named(one['name']), null),
            ]),
            FormAsk.words(
              'answer_within_hours',
              _t(context, 'within'),
              hint: _t(context, 'withinHint'),
              number: true,
            ),
          ],
      send: (answers) {
        Object? said(String name) => switch ('${answers[name] ?? ''}'.trim()) {
          '' => null,
          final words => words,
        };
        final hours = said('answer_within_hours');

        return desk.repository.set({
          // The same one named twice is named once.
          'puts_first': {for (final place in _places) ?said(place)}.toList(),
          'language': said('language'),
          'tells_from': answers['tells_from'],
          'paused_until': said('paused_until'),
          'stand_in_id': shareOf(said('stand_in_id'))?.toInt(),
          // What is no number goes as it was typed, and is refused there with the reason.
          'answer_within_hours': int.tryParse('$hours') ?? hours,
        });
      },
    );
  }
}

/// Which ways a message can go. One that is not set up says why.
class _Ways extends StatelessWidget {
  const _Ways(this.ways, {required this.desk});

  final List<Json> ways;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: _t(context, 'channels'),
      note: _t(context, 'channelsNote'),
      rows: [
        for (final one in ways)
          RowTile(
            title: nameOf(strings, one) ?? '',
            chips: [
              one['available'] == true
                  ? StateChip(_t(context, 'ready'), Signal.positive)
                  : StateChip(_t(context, 'notReady'), Signal.none),
            ],
            lines: [inLanguage(strings, one['reason'], one['reason_ar'])],
          ),
      ],
      foot: [
        if (desk.auth.opensPage('notifications'))
          LinkLine(
            _t(context, 'toNotifications'),
            () => openPage<void>(
              context,
              NotificationsScreen(auth: desk.auth, filters: desk.filters),
            ),
          ),
      ],
    );
  }
}
