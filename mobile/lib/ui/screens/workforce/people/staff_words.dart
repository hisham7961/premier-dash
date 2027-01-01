/// How the staff of an office is told on more than one page: a row of an employee and of a colleague, and
/// what changes when somebody is moved.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show FactRow;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/amounts.dart' show levelTold;
import '../parts/faced_row.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';

/// A sentence of `workforce.people`. Where the phone says it in its own way, that is what is said.
String peopleSay(Strings strings, String key, [Map<String, Object?>? args]) {
  final own = 'workforce.phone.people.$key';
  final said = strings(own, args);

  return said == own ? strings('workforce.people.$key', args) : said;
}

/// `{id, name, name_ar}`, or null.
String? namedIn(Strings strings, Object? row) => switch (mapOrNull(row)) {
  final one? => switch (inLanguage(strings, one['name'], one['name_ar'])) {
    final name? => isolated(name),
    null => null,
  },
  null => null,
};

/// How many work in a department, of either kind.
String staffOf(Strings strings, Json department) {
  final said = [
    for (final kind in const ['employees', 'people'])
      if (idOf(department[kind] ?? 0) case final many when many > 0)
        strings.plural('workforce.phone.people.organisation.$kind', many),
  ];

  return said.isEmpty
      ? peopleSay(strings, 'organisation.nobody')
      : together(strings, [said.first, for (final more in said.skip(1)) amidLine(more)]);
}

/// Why an employee is where it is, in the reader's language.
Map<String, dynamic> whyOf(Json employee) => {
  'text': employee['state_reason'],
  'text_ar': employee['state_reason_ar'],
};

/// The kind of an employee: of this company, shared, of the group, or somebody's own assistant.
String kindTold(Strings strings, Json employee) => switch (employee['assistant_of']) {
  final Object person => peopleSay(strings, 'kinds.assistantOf', {
    'name': namedIn(strings, person),
  }),
  null =>
    const {'dedicated', 'shared', 'group', 'personal'}.contains(employee['kind'])
        ? peopleSay(strings, 'kinds.${employee['kind']}')
        : '',
};

/// What the rows of a list of employees say once under them: how they stand and how far they may go.
typedef UsualEmployee = ({Object? state, Object? level});

/// One employee of a list: who, what it does here and is at now, and what differs from the others.
class EmployeeRow extends StatelessWidget {
  const EmployeeRow(
    this.employee, {
    super.key,
    this.onTap,
    this.usual,
    this.doing,
    this.isOfDepartment = false,
  });

  /// The page is that of their department, which no row says again.
  final bool isOfDepartment;

  final Json employee;
  final VoidCallback? onTap;
  final UsualEmployee? usual;

  /// The piece of work in its hands, by its title, where the office may be seen.
  final String? doing;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final style = context.type.bodySmall;
    final who = Somebody.from(employee);
    final state = employee['state'];
    final isUsual = state == usual?.state && state == 'active';
    final kind = employee['kind'];

    return FacedRow(
      name: isolated(who?.name(strings) ?? ''),
      who: who,
      onTap: onTap,
      states: [
        if (!isUsual)
          StateMark(StateOf.deployment, state, why: state == 'active' ? null : whyOf(employee)),
        // Set to work and still not at work today.
        for (final line in rowsOf(employee['held_back']))
          ProseText(
            inLanguage(strings, line['en'], line['ar']) ?? '',
            style: style?.copyWith(color: PremierColors.of(context).warning),
          ),
      ],
      lines: [
        together(strings, [
          // A person and an AI employee are told apart by a word wherever they stand.
          ?who?.about(strings, withDepartment: !isOfDepartment),
          if (kind != 'dedicated') kindTold(strings, employee),
        ]),
        if (doing case final work?) '${peopleSay(strings, 'employees.now')}: ${isolated(work)}',
        if (employee['level'] != usual?.level) levelTold(strings, employee['level'], isShort: true),
      ],
    );
  }
}

/// Whether a colleague is there, as they said it themselves. Nobody is watched, so without a word of
/// theirs it is not known.
class StandingMark extends StatelessWidget {
  const StandingMark(this.colleague, {super.key});

  final Json colleague;

  static const _icons = {
    'available': Signs.circle,
    'busy': Signs.minusCircle,
    'away': Signs.clock,
    'off': Signs.power,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    if (colleague['here'] == false) {
      final (key, day) = colleague['begins_later'] == true
          ? ('beginsOn', colleague['from_on'])
          : ('leftOn', colleague['until_on']);

      return ProseText(
        day == null
            ? peopleSay(strings, 'person.former')
            : peopleSay(strings, 'person.$key', {'day': dayOf(context, day)}),
        style: theme.bodySmall,
      );
    }
    final standing = _icons.containsKey(colleague['standing'])
        ? '${colleague['standing']}'
        : 'unknown';
    final until = colleague['standing_until'];
    final tone = standing == 'available' ? colors.positive : colors.muted;

    return Text.rich(
      TextSpan(
        children: [
          WidgetSpan(
            alignment: PlaceholderAlignment.middle,
            child: Padding(
              padding: const EdgeInsetsDirectional.only(end: 4),
              child: UprightIcon(_icons[standing] ?? Signs.remove, size: 16, color: tone),
            ),
          ),
          TextSpan(
            text: until == null
                ? peopleSay(strings, 'standing.$standing')
                : peopleSay(strings, 'standing.until', {
                    'standing': peopleSay(strings, 'standing.$standing'),
                    'when': momentOf(context, until),
                  }),
          ),
        ],
      ),
      style: theme.bodySmall?.copyWith(color: tone, fontWeight: FontWeight.w500),
    );
  }
}

/// A colleague as [Somebody] reads one: the person, with the title and the department they have here.
Json asSomebody(Json colleague) => {
  ...mapOf(colleague['person']),
  'title': colleague['title'],
  'title_ar': colleague['title_ar'],
  'department': colleague['department'],
};

/// Somebody the registry names without saying that they are a person, as [Somebody] reads one.
Json? asPerson(Object? said) => switch (mapOrNull(said)) {
  final one? => {'kind': 'person', ...one},
  null => null,
};

String partTold(Strings strings, Object? part) =>
    const {'manager', 'reviewer', 'member', 'expert'}.contains(part)
    ? peopleSay(strings, 'parts.$part')
    : '';

class ColleagueRow extends StatelessWidget {
  const ColleagueRow(this.colleague, {super.key, this.onTap, this.isOfDepartment = false});

  /// The page is that of their department, which no row says again.
  final bool isOfDepartment;

  final Json colleague;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(asSomebody(colleague));

    return FacedRow(
      name: isolated(who?.name(strings) ?? ''),
      who: who,
      onTap: onTap,
      states: [StandingMark(colleague)],
      lines: [
        together(strings, [
          // A person and an AI employee are told apart by a word wherever they stand.
          ?who?.about(strings, withDepartment: !isOfDepartment),
          partTold(strings, colleague['part']),
        ]),
      ],
      children: [
        if (colleague['reaches_the_office'] == false)
          ProseText(
            peopleSay(strings, 'person.noReach'),
            style: context.type.bodySmall?.copyWith(color: PremierColors.of(context).warning),
          ),
      ],
    );
  }
}

/// What a move changes: each thing with how it is now and how it is then, as the server foresees it.
class ChangesList extends StatelessWidget {
  const ChangesList(this.changes, {super.key});

  /// `[{what, from, to}]`.
  final Object? changes;

  static const _told = {
    'title',
    'next_level',
    'state',
    'version',
    'level',
    'department',
    'manager',
    'reviewer',
    'responsible',
    'from_on',
    'until_on',
    'leads',
    'manages',
    'reviews',
    'desk',
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final rows = [
      for (final one in rowsOf(changes))
        if (_told.contains(one['what'])) one,
    ];
    if (rows.isEmpty) return ProseText(peopleSay(strings, 'move.nothing'));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in rows)
          FactRow(
            strings('workforce.parts.move.what.${one['what']}'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                ProseText(
                  peopleSay(strings, 'move.then', {
                    'value': _value(context, '${one['what']}', one['to']),
                  }),
                  style: theme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
                ),
                ProseText(
                  peopleSay(strings, 'move.now', {
                    'value': _value(context, '${one['what']}', one['from']),
                  }),
                  style: theme.bodySmall,
                ),
              ],
            ),
          ),
      ],
    );
  }

  static String _value(BuildContext context, String what, Object? value) {
    final strings = Strings.of(context);
    String none(String key) => peopleSay(strings, 'move.none.$key');

    return switch (what) {
      'state' => stateWord(strings, StateOf.deployment, value),
      'next_level' when value == null => none('thing'),
      'level' || 'next_level' => levelTold(strings, value, isShort: true),
      'version' => value == null ? none('thing') : isolated(countOf(context, value)),
      'from_on' || 'until_on' => value == null ? none('day') : dayOf(context, value),
      'manager' || 'reviewer' || 'responsible' => nameOrNobody(strings, value),
      'desk' => _desk(strings, mapOrNull(value)) ?? none('desk'),
      'leads' || 'manages' || 'reviews' => switch ([
        for (final one in listOf(value)) ?namedIn(strings, one),
      ]) {
        [] => none('thing'),
        final names => together(strings, names),
      },
      _ => namedIn(strings, value) ?? none('thing'),
    };
  }

  static String? _desk(Strings strings, Json? desk) => desk == null
      ? null
      : switch (inLanguage(strings, desk['label'], desk['label_ar'])) {
          final room? => isolated(room),
          null => peopleSay(strings, 'move.aDesk'),
        };
}
