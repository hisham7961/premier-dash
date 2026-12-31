/// The assistant of whoever reads, met face to face: what it says of itself and what it can be asked, what waits for the
/// reader, and what it may see, each with the skills it opens. Where there is none yet, the way of one to its work.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../people/departments.dart' show EmptyPlace;
import 'talk_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    talkSay(strings, 'assistant.$key', args);

/// The face of the piece beside its words, or over them where large letters would have no line of their own there.
class _Facing extends StatelessWidget {
  const _Facing({required this.face, required this.child});

  final Widget face;
  final Widget child;

  @override
  Widget build(BuildContext context) => MediaQuery.textScalerOf(context).scale(10) > 13
      ? Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [face, child],
        )
      : Row(
          spacing: Space.four,
          children: [
            face,
            Expanded(child: child),
          ],
        );
}

/// It begins the talk itself. While it is not at work, its way there stands in the place of the talk.
class MyAssistant extends StatelessWidget {
  const MyAssistant(
    this.one, {
    super.key,
    required this.isReady,
    required this.speaksFreely,
    required this.mayAsk,
    required this.isMain,
    required this.speak,
    this.grip,
  });

  final Json one;

  /// It can be spoken with.
  final bool isReady;

  /// A language model may put into words what it finds.
  final bool speaksFreely;
  final bool mayAsk;

  /// Nothing waits, so that speaking with it is the act of the page.
  final bool isMain;
  final void Function({String? first}) speak;
  final Cuts? grip;

  static const _asks = ['waits', 'messages', 'meetings', 'doing'];

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final who = Somebody.from(one);
        final name = isolated(who?.name(strings) ?? '');
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
        final at = WayToWork.stops.indexOf('${one['state']}');
        String talk(String key, [Map<String, Object?>? args]) =>
            talkSay(strings, 'with.$key', args);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            _Facing(
              face: who == null ? const SizedBox.shrink() : WhoFace(who, size: 96),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.one,
                children: [
                  MediaQuery.withClampedTextScaling(
                    maxScaleFactor: 1.25,
                    child: isReady && mayAsk
                        ? ProseText(
                            talk('beginMine', {'name': name}),
                            style: FigureSize.row.words(context),
                          )
                        : NameText(name, style: context.type.headlineMedium),
                  ),
                  Text(
                    [
                      ?inLanguage(strings, one['title'], one['title_ar']),
                      ?inLanguage(strings, one['department'], one['department_ar']),
                    ].join(strings.isArabic ? '، ' : ', '),
                    style: quiet,
                  ),
                  if (one['state'] != null && one['state'] != 'active' && (isReady || at < 0))
                    StateMark(StateOf.deployment, one['state']),
                ],
              ),
            ),
            if (!isReady) ...[
              ProseText(
                _t(strings, at < 0 ? 'resting' : 'notReady'),
                style: context.type.bodyMedium,
              ),
              if (at >= 0) WayToWork(at: at),
              AboveGrip(grip),
            ] else if (!mayAsk) ...[
              Text(talk('notPermitted'), style: context.type.bodyMedium),
              AboveGrip(grip),
            ] else ...[
              if (!speaksFreely) ProseText(_t(strings, 'records'), style: quiet),
              MoreAside(
                child: SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    spacing: Space.two,
                    children: [
                      for (final key in _asks)
                        Act(talk('ask.$key'), onPressed: () => speak(first: talk('ask.$key'))),
                    ],
                  ),
                ),
              ),
              AboveGrip(
                grip,
                child: Act(
                  talkPhone(strings, 'speak', {'name': name}),
                  kind: isMain ? ActKind.main : ActKind.usual,
                  isWide: true,
                  onPressed: speak,
                ),
              ),
            ],
          ],
        );
      },
    ),
  );
}

/// The five stations between being asked for and being at work: full behind it, ringed where it stands.
class WayToWork extends StatelessWidget {
  const WayToWork({super.key, required this.at});

  static const stops = ['draft', 'testing', 'in_review', 'approved', 'active'];

  /// The station it stands at. Less than nought where nobody asked for it yet.
  final int at;

  static const double _bead = 22;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hue = context.hues.sky;

    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            _t(strings, 'way'),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
          for (final (n, state) in stops.indexed)
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  ExcludeSemantics(
                    child: SizedBox(
                      width: _bead,
                      child: Column(
                        children: [
                          _line(context, isDrawn: n > 0, isBehind: n <= at),
                          Container(
                            width: _bead,
                            height: _bead,
                            decoration: n < at
                                ? bead(context, hue.hue)
                                : bead(
                                    context,
                                    null,
                                    edge: n == at ? hue.hue : context.shades.text3,
                                    width: n == at ? 6 : 1.5,
                                  ),
                            child: n < at ? Icon(Signs.check, size: 14, color: hue.on) : null,
                          ),
                          _line(context, isDrawn: n < stops.length - 1, isBehind: n < at),
                        ],
                      ),
                    ),
                  ),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.symmetric(vertical: Space.two),
                      child: Text(
                        stateWord(strings, StateOf.deployment, state),
                        style: n == at
                            ? context.type.titleSmall
                            : context.type.bodyMedium?.copyWith(color: context.shades.text2),
                      ),
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }

  Widget _line(BuildContext context, {required bool isDrawn, required bool isBehind}) => Expanded(
    child: Container(
      width: 2,
      color: !isDrawn
          ? null
          : isBehind
          ? context.hues.sky.hue
          : context.shades.edge,
    ),
  );
}

/// The place beside the reader that nobody has yet: what somebody there would do, and the way of one to it.
class NoAssistantYet extends StatelessWidget {
  const NoAssistantYet({super.key, required this.says});

  /// What comes after asking stands over the button; where the reader cannot ask, it is said here.
  final bool says;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            _Facing(
              face: const EmptyPlace(size: 96),
              child: MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.25,
                child: Text(_t(strings, 'none'), style: FigureSize.head.words(context)),
              ),
            ),
            ProseText(_t(strings, 'noneBody'), style: context.type.bodyMedium),
            const WayToWork(at: -1),
            if (says) ProseText(_t(strings, 'noneThen'), style: context.type.bodyMedium),
          ],
        );
      },
    ),
  );
}

/// What in this office waits for the reader: the first kind large, the others beneath it, each a way to where it is
/// answered. One piece of work can wait in two ways, so they are never added up.
class WaitsForMe extends StatelessWidget {
  const WaitsForMe(this.waits, {super.key, required this.open, this.grip});

  /// The kind, the address it is worked through at, and how many there are.
  final List<(String, String, num)> waits;
  final VoidCallback? Function(String to) open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: waits.isEmpty ? Rank.usual : Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final title = Headline(_t(strings, 'waits.title'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: title) else title,
            if (waits.isEmpty)
              Text(_t(strings, 'waits.none'), style: context.type.bodyMedium)
            else ...[
              _kind(context, waits.first, isFirst: true),
              LayoutBuilder(
                builder: (context, room) {
                  final isLarge = MediaQuery.textScalerOf(context).scale(10) > 13;
                  final wide = isLarge ? room.maxWidth : (room.maxWidth - Space.three) / 2;

                  return Wrap(
                    spacing: Space.three,
                    children: [
                      for (final one in waits.skip(1))
                        SizedBox(width: wide, child: _kind(context, one)),
                    ],
                  );
                },
              ),
            ],
          ],
        );
      },
    ),
  );

  Widget _kind(BuildContext context, (String, String, num) one, {bool isFirst = false}) {
    final (key, to, many) = one;

    return Semantics(
      button: true,
      child: InkWell(
        onTap: open(to),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Row(
            spacing: Space.three,
            children: [
              Digits(
                Decimal.tryParse('$many')!,
                style: (isFirst ? FigureSize.lead : FigureSize.head).style(context),
              ),
              Expanded(
                child: Text(
                  _t(Strings.of(context), 'waits.$key'),
                  style: isFirst ? context.type.titleMedium : context.type.titleSmall,
                ),
              ),
              if (isFirst) const Icon(Signs.onward, size: 20),
            ],
          ),
        ),
      ),
    );
  }
}

/// What it may see and use of what the reader holds. Under each stand the skills that need it, full once
/// all they need is ticked.
class MaySeeAndUse extends StatelessWidget {
  const MaySeeAndUse(
    this.offered, {
    super.key,
    required this.ticked,
    required this.onTick,
    this.since,
  });

  final List<Json> offered;
  final Set<String> ticked;
  final void Function(String permission, {required bool isOn}) onTick;
  final Object? since;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Tile(
      title: _t(strings, 'allows'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (offered.isEmpty)
            Text(_t(strings, 'nothingToAllow'), style: context.type.bodyMedium)
          else
            Text(_t(strings, 'allowsNote'), style: quiet),
          for (final one in offered) _one(context, strings, one),
          if (since != null)
            Text(_t(strings, 'since', {'when': momentOf(context, since)}), style: quiet),
        ],
      ),
    );
  }

  /// A skill can need two of them: it opens with the last.
  bool _lacks(Strings strings, String skill) => offered.any(
    (one) =>
        !ticked.contains('${one['permission']}') &&
        rowsOf(one['opens']).any((its) => saidOf(strings, its) == skill),
  );

  Widget _one(BuildContext context, Strings strings, Json one) {
    final permission = '${one['permission']}';
    final isOn = ticked.contains(permission);
    final skills = [for (final its in rowsOf(one['opens'])) ?saidOf(strings, its)];

    return CheckboxListTile(
      value: isOn,
      contentPadding: EdgeInsets.zero,
      controlAffinity: ListTileControlAffinity.trailing,
      title: Text(isolated(inLanguage(strings, one['name'], one['name_ar']) ?? '')),
      subtitle: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.two,
        children: [
          ProseText(
            [
              ?inLanguage(strings, one['says'], one['says_ar']),
              if (skills.isEmpty) _t(strings, 'readsOnly'),
            ].join(' '),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
          if (skills.isNotEmpty)
            Semantics(
              label: _t(strings, 'usedFor', {'skills': together(strings, skills)}),
              excludeSemantics: true,
              child: Wrap(
                spacing: Space.two,
                runSpacing: Space.two,
                children: [
                  for (final skill in skills)
                    _Skill(skill, isBegun: isOn, isOpen: isOn && !_lacks(strings, skill)),
                ],
              ),
            ),
        ],
      ),
      onChanged: (now) => onTick(permission, isOn: now == true),
    );
  }
}

class _Skill extends StatelessWidget {
  const _Skill(this.name, {required this.isBegun, required this.isOpen});

  final String name;

  /// This one of what it needs is allowed.
  final bool isBegun;

  /// All it needs is allowed.
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final hue = context.hues.teal;

    return AnimatedContainer(
      duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.quick,
      padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.one),
      decoration: bead(context, isOpen ? hue.hue : null, edge: isBegun ? hue.hue : null),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        spacing: Space.one,
        children: [
          if (isOpen) Icon(Signs.check, size: 14, color: hue.on),
          Flexible(
            child: Text(
              name,
              style: context.type.labelMedium?.copyWith(
                color: isOpen ? hue.on : context.shades.text2,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// What holds for every assistant, whatever is ticked.
class HoldsAlways extends StatelessWidget {
  const HoldsAlways(this.limits, {super.key});

  final List<Json> limits;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: _t(strings, 'limits'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          for (final line in [
            for (final one in limits) ?saidOf(strings, one),
            talkPhone(strings, 'voiceless'),
          ])
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: [
                Icon(Signs.lock, size: 18, color: context.shades.text3),
                Expanded(child: ProseText(line, style: context.type.bodyMedium)),
              ],
            ),
        ],
      ),
    );
  }
}
