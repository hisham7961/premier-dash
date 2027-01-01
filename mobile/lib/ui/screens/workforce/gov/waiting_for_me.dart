/// What waits for the word of whoever reads: how many, by the center they come from, the one that waits longest on lime
/// with the way to where it is decided, and the others after it, those of one kind together.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/led_list.dart' show LedPair;
import '../parts/faced_row.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import 'approvals_screen.dart' show RequestRow;
import 'gov_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    govSay(strings, 'approvals.$key', args);

/// The hue of each center, as everywhere in the house.
HueStep Function(Spectrum hues) _hueOf(Object? center) => switch (center) {
  'workforce' => (hues) => hues.sky,
  'strategy' => (hues) => hues.teal,
  'enterprise' => (hues) => hues.aqua,
  'business' => (hues) => hues.violet,
  _ => (hues) => hues.mute,
};

class WaitingForMe extends StatefulWidget {
  const WaitingForMe(this.waits, {super.key, required this.total, required this.open});

  /// The oldest first, as the server gives them.
  final List<Json> waits;

  /// As the server counted them: more than were fetched where there are very many.
  final int? total;
  final VoidCallback? Function(Json one) open;

  @override
  State<WaitingForMe> createState() => _WaitingForMeState();
}

class _WaitingForMeState extends State<WaitingForMe> {
  /// The one center whose requests are looked at; none for all of them.
  String? _of;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = widget.waits;
    final only = [
      for (final one in all)
        if (_of == null || one['of'] == _of) one,
    ];
    final waits = only.isEmpty ? all : only;

    if (all.isEmpty) {
      return LeadWords(_t(strings, 'mineNone'), name: _t(strings, 'mine'));
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LedPair(
          isBeside: true,
          above: (grip) => WaitingByCenter(
            all,
            total: widget.total ?? all.length,
            chosen: waits == all ? null : _of,
            onChoose: (of) => setState(() => _of = of == _of ? null : of),
            grip: grip,
          ),
          below: (grip) => FirstToDecide(waits.first, open: widget.open(waits.first), grip: grip),
        ),
        if (waits.length > 1) AfterIt(waits.sublist(1), open: widget.open),
      ],
    );
  }
}

/// How many wait, a dot for each in the hue of its center, and each center with its number. A press
/// on one leaves only its requests beneath, its oldest first.
class WaitingByCenter extends StatelessWidget {
  const WaitingByCenter(
    this.waits, {
    super.key,
    required this.total,
    required this.chosen,
    required this.onChoose,
    this.grip,
  });

  final List<Json> waits;
  final int total;
  final String? chosen;
  final ValueChanged<String> onChoose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: _t(Strings.of(context), 'mine'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final centers = <String, List<Json>>{};
        for (final one in waits) {
          (centers['${one['of']}'] ??= []).add(one);
        }
        final beyond = total - waits.length;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Row(
              spacing: Space.four,
              children: [
                Digits(Decimal.tryParse('$total')!, style: FigureSize.hero.style(context)),
                Expanded(
                  child: CountDots([
                    for (final MapEntry(key: of, value: rows) in centers.entries)
                      (_t(strings, 'of.$of'), rows.length, _hueOf(of)),
                  ], says: _t(strings, 'mine')),
                ),
              ],
            ),
            LayoutBuilder(
              builder: (context, room) {
                final isLarge = MediaQuery.textScalerOf(context).scale(10) > 13;
                final wide = isLarge || centers.length == 1
                    ? room.maxWidth
                    : (room.maxWidth - Space.two) / 2;

                return Wrap(
                  spacing: Space.two,
                  runSpacing: Space.one,
                  children: [
                    for (final MapEntry(key: of, value: rows) in centers.entries)
                      SizedBox(width: wide, child: _center(context, of, rows)),
                  ],
                );
              },
            ),
            AboveGrip(
              grip,
              child: beyond > 0
                  ? Text(
                      strings.plural('workforce.gov.approvals.beyond', beyond),
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    )
                  : null,
            ),
          ],
        );
      },
    ),
  );

  Widget _center(BuildContext context, String of, List<Json> rows) {
    final strings = Strings.of(context);
    final isChosen = chosen == of;

    return Semantics(
      button: true,
      selected: isChosen,
      child: InkWell(
        onTap: () => onChoose(of),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Container(
          constraints: const BoxConstraints(minHeight: 44),
          padding: const EdgeInsets.symmetric(horizontal: Space.two, vertical: Space.one),
          decoration: BoxDecoration(
            color: isChosen ? context.shades.up : null,
            borderRadius: BorderRadius.circular(Corner.inner),
          ),
          child: Row(
            spacing: Space.two,
            children: [
              Text(
                countOf(context, rows.length),
                style: FigureSize.head.style(context).copyWith(color: _hueOf(of)(context.hues).ink),
              ),
              Expanded(child: Text(_t(strings, 'of.$of'), style: context.type.titleSmall)),
            ],
          ),
        ),
      ),
    );
  }
}

/// The one whose turn it is: what is asked, by whom and since when. It is answered on the page of its own center, where
/// all it rests on stands.
class FirstToDecide extends StatelessWidget {
  const FirstToDecide(this.one, {super.key, required this.open, this.grip});

  final Json one;
  final VoidCallback? open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final by = Somebody.from(one['asked_by']);
        final small = context.type.bodySmall;
        final center = Headline(_t(strings, 'of.${one['of']}'));
        String part(String key, Object? when) =>
            strings('workforce.parts.approval.$key', {'when': momentInRow(context, when)});

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: center) else center,
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: NameText(
                isolated(requestCalled(strings, one)),
                style: FigureSize.head.words(context),
              ),
            ),
            Row(
              spacing: Space.three,
              children: [
                if (by != null) WhoFace(by, size: 36, isMarked: false),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (one['title'] != null)
                        Text(nameIn(strings, one['operation']) ?? '', style: small),
                      Text(
                        by == null ? strings('workforce.parts.nobody') : isolated(by.name(strings)),
                        style: context.type.titleSmall,
                      ),
                      if (one['asked_at'] case final at?) Text(part('asked', at), style: small),
                      if (one['expires_at'] case final at?) Text(part('until', at), style: small),
                    ],
                  ),
                ),
              ],
            ),
            if (open != null)
              Act(
                strings('workforce.parts.approval.decide'),
                kind: ActKind.main,
                isWide: true,
                onPressed: open,
              ),
          ],
        );
      },
    ),
  );
}

/// The others in their turn. Three and more of one kind that have no name of their own are one row that opens: what they
/// are is said once, and under it who asked for each, and when.
class AfterIt extends StatefulWidget {
  const AfterIt(this.rows, {super.key, required this.open});

  final List<Json> rows;
  final VoidCallback? Function(Json one) open;

  @override
  State<AfterIt> createState() => _AfterItState();
}

class _AfterItState extends State<AfterIt> {
  bool _isWhole = false;

  static const _most = 6;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String kindOf(Json one) => '${one['of']} ${mapOf(one['operation'])['key']}';
    final kinds = <String, List<Json>>{};
    for (final one in widget.rows) {
      if (one['title'] == null) (kinds[kindOf(one)] ??= []).add(one);
    }
    kinds.removeWhere((_, rows) => rows.length < 3);
    // A kind takes the place of its oldest.
    final pieces = [
      for (final one in widget.rows)
        if (one['title'] == null && kinds.containsKey(kindOf(one))) ...[
          if (kinds[kindOf(one)]!.first == one) kinds[kindOf(one)]!,
        ] else
          [one],
    ];
    final shown = _isWhole ? pieces : pieces.take(_most).toList();

    return RowPanel(
      title: _t(strings, 'next'),
      children: [
        for (final rows in shown)
          if (rows.length == 1)
            RequestRow(rows.first, usualStatus: 'pending', onOpen: widget.open(rows.first))
          else
            _together(context, strings, rows),
        if (shown.length < pieces.length)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(
              strings('legal.inbox.showAll'),
              onPressed: () => setState(() => _isWhole = true),
            ),
          ),
      ],
    );
  }

  Widget _together(BuildContext context, Strings strings, List<Json> rows) {
    final asker = usualOf([for (final one in rows) mapOf(one['asked_by'])['id']]);
    final name = Somebody.from(
      rows.where((one) => mapOf(one['asked_by'])['id'] == asker).firstOrNull?['asked_by'],
    )?.name(strings);

    return FoldRow(
      key: ValueKey('${mapOf(rows.first['operation'])['key']}'),
      name: requestCalled(strings, rows.first),
      about: _t(strings, 'of.${rows.first['of']}'),
      figureText: countOf(context, rows.length),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (asker != null) UsualLine([if (name != null) isolated(name)]),
          for (final one in rows)
            RequestRow(
              one,
              usualStatus: 'pending',
              usualAsker: asker,
              isOfItsKind: true,
              onOpen: widget.open(one),
            ),
        ],
      ),
    );
  }
}
