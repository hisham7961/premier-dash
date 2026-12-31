/// A department as it is read on a phone: who leads and manages it as two places that are taken or empty, the ones it
/// could be led by where nobody does, and a row of it among the others.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/workforce/staff_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show Acts, FormAsk, RefusalNote;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/form_asks.dart' show bothAsks;
import '../parts/amounts.dart' show levelTold;
import '../parts/asking.dart' show askAct, whoChoices;
import '../parts/moments.dart' show momentOf;
import '../parts/states.dart';
import '../parts/who.dart';
import 'people_screen.dart' show departmentChoices;
import 'staff_words.dart';
import 'team_now.dart' show Portrait;

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    peopleSay(strings, 'organisation.$key', args);

/// Which of [all] stands over [one].
Json? departmentOver(Json one, Iterable<Json> all) =>
    all.where((row) => row['id'] == one['under']).firstOrNull;

/// A place in the shape of the face that would stand in it: square for an AI employee, round for a colleague. It is
/// silent, for the words beside it say that nobody has it.
class EmptyPlace extends StatelessWidget {
  const EmptyPlace({super.key, required this.size, this.isRound = false});

  final double size;
  final bool isRound;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: bead(
        context,
        null,
        corner: isRound ? Corner.pill : size * 0.26,
        edge: context.shades.text3,
        width: 1.5,
      ),
      child: Icon(Signs.people, size: size * 0.3, color: context.shades.text3),
    ),
  );
}

/// The name of the department and what it is a part of, how many work in it, and the two who answer for it.
class DepartmentLead extends StatelessWidget {
  const DepartmentLead(
    this.one, {
    super.key,
    required this.open,
    this.over,
    this.leader = const {},
    this.isWanted = false,
    this.grip,
  });

  final Json one;

  /// The department it is a part of.
  final Json? over;

  /// What the lists of the office know of whoever leads it: `state`, `level`, and `now` of the office.
  final Json leader;

  /// That nobody leads it stands on the piece under it, with those who could.
  final bool isWanted;

  /// The way to the page of somebody, or of a department.
  final VoidCallback? Function(String? link) open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
        final isClosed = one['closed_at'] != null;
        final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.3;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: [
                Semantics(
                  header: true,
                  child: NameText(
                    isolated(namedIn(strings, one) ?? ''),
                    style: context.type.headlineMedium,
                  ),
                ),
                Text(staffOf(strings, one), style: quiet),
                if (one['closed_at'] case final at?)
                  NewsMark(
                    _t(strings, 'closedAt', {'when': momentOf(context, at)}),
                    sign: Signs.power,
                  ),
              ],
            ),
            // A closed one waits for nobody.
            if (!isWanted && !(isClosed && one['lead'] == null)) _leader(context, isLarge: isLarge),
            if (!isClosed || one['manager'] != null) _manager(context),
            if (over case final above?)
              _line(
                context,
                const SignMark(Signs.layers, size: 44),
                _t(strings, 'under'),
                isolated(namedIn(strings, above) ?? ''),
                onTap: open('/workforce/organisation?department=${above['id']}'),
              ),
            if (grip != null) const SizedBox(height: Space.six),
          ],
        );
      },
    ),
  );

  /// Whoever leads it, large, with what they are at now.
  Widget _leader(BuildContext context, {required bool isLarge}) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final who = Somebody.from(one['lead']);
    final face = who == null
        ? const EmptyPlace(size: 104)
        : WhoFace(who, size: 104, isMarked: false);
    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        Text(_t(strings, 'lead'), style: quiet),
        NameText(
          isolated(who?.name(strings) ?? strings('workforce.parts.nobody')),
          style: context.type.titleLarge?.copyWith(
            color: who == null ? context.shades.text2 : null,
          ),
        ),
        if (who != null) Text(who.about(strings, withDepartment: false), style: quiet),
        if (leader['now'] case final now?)
          StateMark(StateOf.figure, now)
        else if (leader['state'] case final state? when state != 'active')
          StateMark(StateOf.deployment, state, why: whyOf(leader)),
        if (leader['level'] case final level?)
          Text(levelTold(strings, level, isShort: true), style: quiet),
      ],
    );

    return _pressed(
      who == null ? null : open(who.to),
      // Beside large letters the words would have no line of their own.
      isLarge
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [face, words],
            )
          : Row(
              spacing: Space.four,
              children: [
                face,
                Expanded(child: words),
              ],
            ),
    );
  }

  /// The colleague who stands over it.
  Widget _manager(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(one['manager']);

    return _line(
      context,
      who == null
          ? const EmptyPlace(size: 44, isRound: true)
          : WhoFace(who, size: 44, isMarked: false),
      _t(strings, 'manager'),
      who == null ? null : isolated(who.name(strings)),
      about: who?.about(strings, withDepartment: false),
      onTap: who == null ? null : open(who.to),
    );
  }

  Widget _line(
    BuildContext context,
    Widget sign,
    String part,
    String? name, {
    String? about,
    VoidCallback? onTap,
  }) {
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return _pressed(
      onTap,
      Row(
        spacing: Space.three,
        children: [
          sign,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(part, style: quiet),
                NameText(
                  name ?? Strings.of(context)('workforce.parts.nobody'),
                  style: name == null
                      ? context.type.bodyMedium?.copyWith(color: context.shades.text2)
                      : context.type.titleMedium,
                ),
                if (about != null) Text(about, style: quiet),
              ],
            ),
          ),
          if (onTap != null) Icon(Signs.onward, size: 18, color: context.shades.text3),
        ],
      ),
    );
  }

  Widget _pressed(VoidCallback? onTap, Widget child) => MergeSemantics(
    child: Semantics(
      button: onTap != null,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.small),
        child: ConstrainedBox(constraints: const BoxConstraints(minHeight: 48), child: child),
      ),
    ),
  );
}

/// Nobody leads it: those who could, by their faces. Whoever is pressed stands in the sheet already, and nothing is
/// sent before it is.
class LeadWanted extends StatefulWidget {
  const LeadWanted(this.staff, {super.key, required this.name, this.grip});

  /// The employees of the department: whoever leads it works in it.
  final List<Json> staff;

  /// The act that names one of them.
  final PageAct Function(Json who) name;
  final Cuts? grip;

  @override
  State<LeadWanted> createState() => _LeadWantedState();
}

class _LeadWantedState extends State<LeadWanted> with Acts {
  /// The sheet is opened from the page and not from the lime, whose ink it would take. Opening it asks the server, and
  /// that can fail.
  Future<void> _choose(Json who) => act(() async => widget.name(who).form!(context));

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final title = Headline(strings('workforce.people.department.noLead'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (widget.grip case final cut?) BesideGrip(cut, child: title) else title,
            Text(_t(strings, 'whoCould'), style: context.type.bodyMedium),
            LayoutBuilder(
              builder: (context, room) {
                final letters = MediaQuery.textScalerOf(context).scale(1);
                final across = (room.maxWidth / (76 * letters)).floor().clamp(2, 8);

                return Wrap(
                  runSpacing: Space.three,
                  children: [
                    for (final who in widget.staff)
                      SizedBox(
                        width: room.maxWidth / across,
                        child: Portrait(who, size: 60, press: busy ? null : () => _choose(who)),
                      ),
                  ],
                );
              },
            ),
            if (refusals.isNotEmpty) RefusalNote(refusals),
          ],
        );
      },
    ),
  );
}

/// Everything about a department that can be written, and what of it is sent.
class DepartmentActs {
  const DepartmentActs(this.staff, this.one, this.all);

  final StaffRepository staff;
  final Json one;

  /// `GET departments`, whose others it can stand under.
  final Json all;

  int get _id => idOf(one['id']);

  Json get _held => {
    'name': one['name'],
    'name_ar': one['name_ar'],
    'under': _idIn(one['under']),
    'lead': _idIn(mapOrNull(one['lead'])?['id']),
    'manager': _idIn(mapOrNull(one['manager'])?['id']),
  };

  static String? _idIn(Object? id) => id == null ? null : '$id';

  Future<void> _send(Json said) => staff.changeDepartment(_id, idOf(one['lock_version']), {
    'name_en': said['name'],
    'name_ar': said['name_ar'],
    'parent_id': int.tryParse('${said['under']}'),
    'lead_deployment_id': int.tryParse('${said['lead']}'),
    'manager_user_id': int.tryParse('${said['manager']}'),
  });

  FormAsk _leadAsk(Strings strings, List<Json> employees, {bool required = false}) =>
      FormAsk.choice(
        'lead',
        _t(strings, 'lead'),
        whoChoices(strings, employees),
        hint: _t(strings, 'leadHint'),
        required: required,
      );

  FormAsk _managerAsk(Strings strings, List<Json> people) =>
      FormAsk.choice('manager', _t(strings, 'manager'), whoChoices(strings, people));

  Future<List<Json>> _employees() async =>
      rowsOf((await staff.employees({'department': '$_id', 'per_page': '100'}, 1))['data']);

  /// Its name, what it is a part of, and who leads and manages it.
  PageAct change(Strings strings) => askAct(
    _t(strings, 'change'),
    title: strings('workforce.people.department.changeTitle', {'name': namedIn(strings, one)}),
    about: _id,
    held: _held,
    mayWait: const {'under', 'manager'},
    asks: () async {
      final (employees, people) = await (_employees(), staff.candidates()).wait;

      return (_) => [
        ...bothAsks(strings, 'name', _t(strings, 'name'), required: true),
        _leadAsk(strings, employees),
        FormAsk.choice('under', _t(strings, 'under'), departmentChoices(strings, all, butNot: _id)),
        _managerAsk(strings, people),
      ];
    },
    send: _send,
    done: _t(strings, 'changed'),
  );

  /// Who leads it, and who stands over it: nothing else of the department is asked. [lead] stands in the sheet already.
  PageAct fill(Strings strings, {Json? lead}) => askAct(
    strings('workforce.people.organisation.fill'),
    title: strings('workforce.people.department.fillTitle', {'name': namedIn(strings, one)}),
    about: [_id, lead?['id']],
    held: {..._held, 'lead': ?_idIn(lead?['id'])},
    asks: () async {
      // Whom it could be managed by is asked beside it: where that cannot be told, who leads it still can.
      final (employees, people) = await (
        _employees(),
        staff
            .candidates()
            .then<List<Json>?>((all) => all)
            .catchError((Object _) => null, test: (cause) => cause is ApiException),
      ).wait;

      return (_) => [
        _leadAsk(strings, employees, required: true),
        if (people != null) _managerAsk(strings, people),
      ];
    },
    send: (answers) => _send({..._held, ...answers}),
    done: _t(strings, 'changed'),
  );
}

/// One of the departments in a list of them: the face of whoever leads it or the empty place, how many work there, and
/// their faces where the office told them.
class DepartmentRow extends StatelessWidget {
  const DepartmentRow(
    this.one, {
    super.key,
    required this.onTap,
    this.team = const [],
    this.depth = 0,
    this.isTold = false,
  });

  final Json one;
  final VoidCallback? onTap;

  /// Who works in it, without whoever leads it.
  final List<Json> team;

  /// How deep it stands under others.
  final int depth;

  /// That nobody leads it was said over the list.
  final bool isTold;

  static const double _face = 44;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final lead = Somebody.from(one['lead']);
    final manager = one['manager'];
    final isClosed = one['closed_at'] != null;

    final row = RowTouch(
      onTap: onTap,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          // Deeper ones keep the last step, so that a name always has room.
          if (depth > 0) SizedBox(width: 22.0 * depth.clamp(1, 3) - Space.three),
          if (lead == null)
            const EmptyPlace(size: _face)
          else
            WhoFace(lead, size: _face, isMarked: false),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 3,
              children: [
                NameText(
                  isolated(namedIn(strings, one) ?? ''),
                  style: context.type.titleSmall?.copyWith(
                    color: isClosed ? context.shades.text2 : null,
                  ),
                ),
                if (lead != null)
                  Text(_t(strings, 'leadIs', {'name': lead.told(strings)}), style: quiet)
                else if (!isTold && !isClosed)
                  Text(strings('workforce.people.department.noLead'), style: quiet),
                if (manager != null)
                  Text(_t(strings, 'managerIs', {'name': namedIn(strings, manager)}), style: quiet),
                Text(staffOf(strings, one), style: quiet),
                if (team.isNotEmpty) ...[const SizedBox(height: 1), FacesOf(team)],
              ],
            ),
          ),
          if (onTap != null)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: Icon(Signs.onward, size: 18, color: context.shades.text3),
            ),
        ],
      ),
    );

    return MergeSemantics(
      child: Semantics(button: onTap != null, child: row),
    );
  }
}

/// Those who work together as small faces beside each other, as many as the line holds and how many more there are.
/// Silent, for the words beside it say how many they are.
class FacesOf extends StatelessWidget {
  const FacesOf(this.all, {super.key});

  final List<Json> all;

  static const double _face = 28;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: LayoutBuilder(
      builder: (context, room) {
        final fits = ((room.maxWidth + Space.one) / (_face + Space.one)).floor();
        final shown = all.length <= fits ? all.length : fits - 1;

        return Row(
          spacing: Space.one,
          children: [
            for (final one in all.take(shown))
              if (Somebody.from(one) case final who?) WhoFace(who, size: _face, isMarked: false),
            if (shown < all.length)
              Text(
                '\u200e+${all.length - shown}',
                textDirection: TextDirection.ltr,
                style: context.type.bodySmall,
              ),
          ],
        );
      },
    ),
  );
}
