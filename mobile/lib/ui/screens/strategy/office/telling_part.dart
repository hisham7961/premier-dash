/// How and when this reader wants to be told of briefs, who stands in for them, and which ways are there at
/// all. Everything here is the reader's own, and on their own clock.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct, settledOn;
import '../../notifications_screen.dart';
import '../parts/asked_acts.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'brief_points.dart';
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
    shape: const LeadShape(),
    load: () => (desk.repository.settings(), desk.repository.people()).wait,
    builder: (context, answer) {
      final (settings, people) = answer;

      return Sides([
        _Week(settings),
        RowPanel(
          about: _t(context, 'rhythmsNote', {'zone': isolated('${settings['zone']}')}),
          children: [for (final kind in rhythms) _Rhythm(kind, settings: settings, desk: desk)],
        ),
        Aside(_Mine(settings, people: people, desk: desk)),
        Aside(_Ways(rowsOf(settings['channels']), desk: desk)),
      ]);
    },
  );
}

/// Each kind of brief that has a day of the week has a hue of its own on the drawing and beside its name.
HueStep? _hueOfRhythm(String kind, Spectrum hues) => switch (kind) {
  'daily' => hues.teal,
  'weekly' => hues.violet,
  _ => null,
};

/// The week as this reader is told of it: on which days a brief comes, and at what hour. What is turned off is not there.
class _Week extends StatelessWidget {
  const _Week(this.settings);

  final Json settings;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = mapOf(settings['rhythms']);
    final comes = [
      for (final kind in const ['daily', 'weekly'])
        if (mapOf(all[kind]) case final one when one['is_on'] == true)
          (
            kind,
            one['hour'],
            kind == 'daily'
                ? [for (final day in listOf(one['weekdays'])) howMany(day)]
                : [howMany(one['weekday'])],
          ),
    ];

    return Tile(
      rank: Rank.lead,
      title: _t(context, 'rhythms'),
      child: Builder(
        builder: (context) => Semantics(
          label: [
            for (final (kind, hour, days) in comes)
              beside(strings, [
                say(context, 'kinds.$kind'),
                _clock(hour),
                for (final day in days) _weekday(context, day),
              ]),
          ].join('. '),
          excludeSemantics: true,
          child: Row(
            // Time runs from left to right in both languages.
            textDirection: TextDirection.ltr,
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.one,
            children: [
              for (var day = 0; day < 7; day++)
                Expanded(
                  child: Column(
                    spacing: Space.one,
                    children: [
                      FittedBox(
                        fit: BoxFit.scaleDown,
                        child: Text(
                          strings('weekday.short.$day'),
                          style: context.type.labelSmall?.copyWith(color: context.shades.text2),
                        ),
                      ),
                      for (final kind in const ['daily', 'weekly'])
                        switch (comes
                            .where((one) => one.$1 == kind && one.$3.contains(day))
                            .firstOrNull) {
                          final one? => _Hour(_clock(one.$2), _hueOfRhythm(kind, context.hues)),
                          null => const _Hour(null, null),
                        },
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// A brief that comes at an hour of a day, or the place it would have.
class _Hour extends StatelessWidget {
  const _Hour(this.at, this.hue);

  final String? at;
  final HueStep? hue;

  @override
  Widget build(BuildContext context) => Container(
    height: 44,
    alignment: Alignment.center,
    padding: const EdgeInsets.symmetric(horizontal: Space.one),
    decoration: BoxDecoration(
      color: hue?.hue ?? context.shades.up,
      borderRadius: BorderRadius.circular(Corner.mark),
    ),
    child: at == null
        ? null
        : FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              at!,
              textDirection: TextDirection.ltr,
              style: context.type.labelSmall?.copyWith(color: hue?.on),
            ),
          ),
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
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String says(String name, String value) =>
        strings('strategy.parts.says', {'name': name, 'value': value});

    return beside(strings, [
      isolated(_clock(_set['hour'])),
      for (final part in _parts)
        switch (part) {
          'weekdays' =>
            listOf(_set[part]).length == 7
                ? strings('strategy.phone.brief.everyDay')
                : formats.list([for (final day in listOf(_set[part])) _weekday(context, day)]),
          'weekday' => _weekday(context, _set[part]),
          'month' => formats.monthName(howMany(_set[part])),
          _ => says(_dayLabel, countOf(context, _set[part])),
        },
    ]);
  }

  Future<void> _turn({required bool isOn}) => act(() async {
    await _keep({'is_on': isOn});
    if (mounted) await settledOn(context, _t(context, 'saved'));
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name =
        sentence(
          context,
          rowsOf(widget.settings['kinds'])
              .where((one) => one['kind'] == widget.kind)
              .firstOrNull?['name'],
        ) ??
        say(context, 'kinds.${widget.kind}');
    final isOn = _set['is_on'] == true;
    final hue = _hueOfRhythm(widget.kind, context.hues);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          spacing: Space.two,
          children: [
            Expanded(
              child: Semantics(
                button: true,
                label: isOn ? '${strings('app.edit')}: $name' : name,
                value: isOn ? _when : null,
                excludeSemantics: true,
                child: EntryRow(
                  name: name,
                  about: isOn ? _when : null,
                  lead: PointLight(isOn ? hue ?? context.hues.teal : null),
                  goesOn: isOn,
                  // One that is told of is changed by its row, one that is not is turned on by it.
                  onTap: busy
                      ? null
                      : isOn
                      ? () => act(() => _change(name).form!(context))
                      : () => _turn(isOn: true),
                ),
              ),
            ),
            Semantics(
              label: name,
              child: Switch(
                value: isOn,
                onChanged: busy ? null : (on) => _turn(isOn: on),
              ),
            ),
          ],
        ),
        RefusalNote(refusals),
      ],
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
            Choice(
              _weekday(context, day),
              isOn: chosen.contains(day),
              onChange: (on) => onChanged([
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

    return Tile(
      title: _t(context, 'mine'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (isGone)
            StateLine([
              Caution(
                title: _t(context, 'standInGone', {'name': named(standIn['name'])}),
                news: News.critical,
                isGrave: true,
              ),
            ]),
          Pairs([
            (_t(context, 'tellsFrom'), _t(context, 'tells.${settings['tells_from']}')),
            if (settings['paused_until'] case final day?)
              (_t(context, 'paused'), isolated(dayOf(context, day) ?? '')),
            if (!isGone)
              (
                _t(context, 'standIn'),
                standIn == null ? _t(context, 'nobody') : named(standIn['name']),
              ),
            if (within != null) (_t(context, 'within'), countOf(context, within)),
            (_t(context, 'language'), _t(context, 'languages.${settings['language'] ?? 'none'}')),
            for (final (index, place) in _places.indexed)
              if (index == 0 || first.length > index)
                (
                  _t(context, place),
                  named_(first.elementAtOrNull(index)) ?? _t(context, 'asWritten'),
                ),
          ]),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: _Edit(_change(context, isGone ? null : standIn)),
          ),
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
            FormAsk.choice(
              'tells_from',
              _t(context, 'tellsFrom'),
              choices('tells', const ['critical', 'high', 'none']),
              required: true,
            ),
            FormAsk.choice('stand_in_id', _t(context, 'standIn'), hint: _t(context, 'nobody'), [
              for (final one in people) ('${one['id']}', named(one['name']), null),
            ]),
            FormAsk.words(
              'answer_within_hours',
              _t(context, 'within'),
              hint: _t(context, 'withinHint'),
              number: true,
            ),
            FormAsk.day('paused_until', _t(context, 'paused'), hint: _t(context, 'pausedHint')),
            FormAsk.choice(
              'language',
              _t(context, 'language'),
              hint: _t(context, 'languages.none'),
              choices('languages', const ['ar', 'en']),
            ),
            for (final place in _places)
              FormAsk.choice(place, _t(context, place), hint: _t(context, 'asWritten'), [
                for (final one in rowsOf(settings['sections']))
                  ('${one['key']}', sentence(context, one['name']) ?? '${one['key']}', null),
              ]),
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

class _Edit extends StatefulWidget {
  const _Edit(this.change);

  final PageAct change;

  @override
  State<_Edit> createState() => _EditState();
}

class _EditState extends State<_Edit> with Acts {
  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Act(
        Strings.of(context)('app.edit'),
        isUnderWay: busy,
        onPressed: () => act(() => widget.change.form!(context)),
      ),
      RefusalNote(refusals),
    ],
  );
}

/// Which ways a message can go: a light for one that works, a ring and the reason for one that does not.
class _Ways extends StatelessWidget {
  const _Ways(this.ways, {required this.desk});

  final List<Json> ways;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: _t(context, 'channels'),
      children: [
        for (final one in ways)
          EntryRow(
            name: nameOf(strings, one) ?? '',
            about: [
              '${_t(context, one['available'] == true ? 'ready' : 'notReady')}.',
              ?inLanguage(strings, one['reason'], one['reason_ar']),
            ].join(' '),
            lead: PointLight(one['available'] == true ? context.hues.teal : null),
          ),
        if (desk.auth.opensPage('notifications'))
          EntryRow(
            name: _t(context, 'toNotifications'),
            about: _t(context, 'channelsNote'),
            lead: Icon(Signs.bell, size: 16, color: context.shades.text2),
            goesOn: true,
            onTap: () => openPage<void>(
              context,
              NotificationsScreen(auth: desk.auth, filters: desk.filters),
            ),
          )
        else
          ProseText(_t(context, 'channelsNote'), style: context.type.bodySmall),
      ],
    );
  }
}
