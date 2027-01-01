/// The pieces a colleague's page is made of: who they are and what goes through their hands, those around them, and what
/// they may say yes to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../closed_office.dart' show listOfActs;
import '../parts/amounts.dart' show CountedDisc;
import '../parts/moments.dart' show momentOf;
import '../parts/who.dart';
import 'employee_parts.dart' show LinkTap;
import 'staff_words.dart';
import 'team_now.dart' show Portraits;

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    peopleSay(strings, 'person.$key', args);

/// Their face, how they stand by their own word, and what goes through their hands, a disc a piece of work.
class PersonLead extends StatelessWidget {
  const PersonLead(this.one, {super.key, this.grip});

  /// `GET colleagues/{user}`.
  final Json one;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
        final who = Somebody.from(one['who']);
        // Somebody who only reaches the office has no part in it, and is said to have none.
        final part = mapOrNull(one['colleague']);
        final isHere = part?['here'] != false;
        final warns = [
          // Their last day is over and things still rest with them: somebody has to say to whom they go.
          if (!isHere && listOfActs(part!).contains('leave')) 'stillTheirs',
          if (one['reaches_the_office'] == false) 'noReach',
        ];
        final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.3;
        final face = who == null
            ? const SizedBox.shrink()
            : WhoFace(who, size: 104, isMarked: false, hue: context.hues.orchid);
        final words = Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.one,
          children: [
            NameText(isolated(who?.name(strings) ?? ''), style: context.type.headlineMedium),
            Text(who?.about(strings) ?? '', style: quiet),
            const SizedBox(height: Space.one),
            if (part == null)
              Text(_t(strings, 'noColleague'), style: context.type.bodyMedium)
            else
              StandingMark(part),
            if (isHere && part?['standing'] != null && part?['standing_at'] != null)
              Text(
                _t(strings, 'saidAt', {'when': momentOf(context, part!['standing_at'])}),
                style: quiet,
              ),
            if (one['is_an_owner'] == true) Text(_t(strings, 'isOwner'), style: quiet),
          ],
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            // Beside large letters the words would have no line of their own.
            if (isLarge) ...[
              Align(alignment: AlignmentDirectional.centerStart, child: face),
              words,
            ] else
              Row(
                spacing: Space.four,
                children: [
                  face,
                  Expanded(child: words),
                ],
              ),
            for (final key in warns)
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  Padding(
                    padding: const EdgeInsets.only(top: 3),
                    child: Icon(Signs.warning, size: 18, color: context.hues.amber.ink),
                  ),
                  Expanded(child: Text(_t(strings, key), style: context.type.bodyMedium)),
                ],
              ),
            _Hands(one),
            if (grip != null) const SizedBox(height: Space.six),
          ],
        );
      },
    ),
  );
}

/// What they have to do, to review and to answer for. What is nought is not there, but where all of it is, that is said.
class _Hands extends StatelessWidget {
  const _Hands(this.one);

  final Json one;

  /// More discs than this are not counted by eye, and the figure tells it.
  static const _most = 40;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hues = context.hues;
    final held = [
      ('in_hand', hues.lime),
      ('to_review', hues.sky),
      ('answered_for', hues.orchid),
    ].where((part) => idOf(one[part.$1] ?? 0) > 0);
    if (held.isEmpty) {
      return Text(_t(strings, 'workNone'), style: context.type.titleMedium);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final (key, hue) in held)
          MergeSemantics(
            child: Row(
              spacing: Space.three,
              children: [
                ConstrainedBox(
                  constraints: BoxConstraints(minWidth: MediaQuery.textScalerOf(context).scale(44)),
                  child: Text('${one[key]}', style: FigureSize.head.style(context)),
                ),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      Text(_t(strings, 'carries.$key'), style: context.type.bodySmall),
                      Wrap(
                        spacing: 4,
                        runSpacing: 4,
                        children: [
                          for (var n = 0; n < idOf(one[key]).clamp(0, _most); n++)
                            CountedDisc(hue.hue),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

/// Whom they answer for, manage and review, and who works for them alone. Whoever is several of these stands here once,
/// under all of them.
class AroundThem extends StatelessWidget {
  const AroundThem(this.one, {super.key, required this.tap, this.grip});

  final Json one;
  final LinkTap tap;
  final Cuts? grip;

  /// So few have a line each, with what they are; more stand beside each other as faces.
  static const _fewest = 3;

  /// Everybody around [one], under what they are to them.
  static Map<String, List<Json>> of(Json one) {
    final is_ = <String, List<String>>{};
    final who = <String, Json>{};
    for (final (part, also) in const [
      ('assistants', null),
      ('answers_for', null),
      ('manages', 'manages_people'),
      ('reviews', null),
    ]) {
      for (final other in [...rowsOf(one[part]), ...rowsOf(one[also])]) {
        final id = '${other['id']}';
        who[id] = other;
        (is_[id] ??= []).add(part);
      }
    }
    final groups = <String, List<Json>>{};
    for (final MapEntry(key: id, value: parts) in is_.entries) {
      (groups[parts.join(' ')] ??= []).add(who[id]!);
    }

    return groups;
  }

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.orchid,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final title = Headline(_t(strings, 'withThem'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: title) else title,
            for (final MapEntry(key: parts, value: some) in of(one).entries)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  Text(_said(strings, parts.split(' ')), style: context.type.titleSmall),
                  if (some.length > _fewest)
                    Portraits(some, open: tap)
                  else
                    for (final other in some) _line(context, strings, other),
                ],
              ),
          ],
        );
      },
    ),
  );

  String _said(Strings strings, List<String> parts) => together(strings, [
    for (final (index, part) in parts.indexed)
      index == 0 ? _t(strings, part) : amidLine(_t(strings, part)),
  ]);

  Widget _line(BuildContext context, Strings strings, Json other) {
    final who = Somebody.from(other);
    if (who == null) return const SizedBox.shrink();
    final open = tap(who.to);

    return RowTouch(
      onTap: open,
      child: Row(
        spacing: Space.three,
        children: [
          WhoFace(who, size: 44),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                NameText(isolated(who.name(strings)), style: context.type.titleSmall),
                Text(who.about(strings), style: context.type.bodySmall),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// What they may say yes to here, and apart from it the rest, with the permission it takes.
class MaySayYes extends StatelessWidget {
  const MaySayYes(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = rowsOf(one['may_approve']);

    return Tile(
      title: _t(strings, one['is_you'] == true ? 'approveYou' : 'approve'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          for (final (key, sign, hue, some) in [
            ('may', Signs.check, context.hues.teal, all.where((what) => what['may'] == true)),
            ('mayNot', Signs.lock, context.hues.mute, all.where((what) => what['may'] != true)),
          ])
            if (some.isNotEmpty)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  Row(
                    spacing: Space.two,
                    children: [
                      Icon(sign, size: 18, color: hue.ink),
                      Text(_t(strings, key), style: context.type.titleSmall),
                    ],
                  ),
                  for (final what in some)
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          strings.or(
                            'workforce.people.approve.${'${what['key']}'.replaceAll('.', '_')}',
                            strings('workforce.people.approve.other'),
                          ),
                          style: context.type.bodyMedium,
                        ),
                        if (what['may'] != true)
                          Text(switch (namedIn(strings, what['permission'])) {
                            final right? => _t(strings, 'without', {'name': right}),
                            null => _t(strings, 'outside'),
                          }, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
                      ],
                    ),
                ],
              ),
        ],
      ),
    );
  }
}
