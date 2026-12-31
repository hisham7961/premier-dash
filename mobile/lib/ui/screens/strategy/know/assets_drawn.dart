/// The places the company is found at, as doors: open where the last visit read it, crossed where nobody comes in,
/// half where something was held back, hatched where nobody was there yet.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/said.dart';
import '../parts/words.dart';
import 'brands_drawn.dart';
import 'know_parts.dart';
import 'know_words.dart';

/// What the last visit found at a place.
enum Visit { open, shut, held, never }

/// Null for a name and a word, which are no place.
Visit? lookOf(Json one) => isAWord(one['kind'])
    ? null
    : switch (one['look_state']) {
        'read' || 'unchanged' => Visit.open,
        'gone' || 'failed' => Visit.shut,
        null => Visit.never,
        _ => Visit.held,
      };

const _accounts = {'instagram', 'facebook', 'tiktok', 'snapchat', 'youtube', 'x', 'linkedin'};

/// By its nature: `places`, `accounts`, `names`.
String familyOf(Json one) => isAWord(one['kind'])
    ? 'names'
    : _accounts.contains(one['kind'])
    ? 'accounts'
    : 'places';

/// How the last visit went, and on which day. Null for a name and a word.
String? lookedAt(BuildContext context, KnowWords words, Json one) => isAWord(one['kind'])
    ? null
    : one['looked_at'] is String
    ? words.together([
        words.nameOf('look_states', one['look_state']),
        formatsOf(context).date('${one['looked_at']}'),
      ])
    : words.strings('strategy.know.assets.neverLooked');

/// Starts a visit now, which the server makes in its own time.
PageAct readItNow(KnowDesk desk, Json one) =>
    PageAct(desk.strings('strategy.know.assets.lookNow'), (_) async {
      await desk.repository.lookAt(idOf(one['id']));

      return desk.strings('strategy.know.assets.lookStarted');
    });

class Door extends StatelessWidget {
  const Door(this.look, {super.key, this.width, required this.height});

  const Door.small(this.look, {super.key}) : width = 18, height = 26;

  final Visit look;
  final double? width;
  final double height;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      painter: _Door(look, context),
      child: SizedBox(width: width, height: height),
    ),
  );
}

class _Door extends Painted {
  _Door(this.look, super.context);

  final Visit look;

  @override
  List<Object?> get drawn => [look];

  @override
  void paint(Canvas canvas, Size size) {
    final isSmall = size.height < 40;
    final thick = isSmall ? 2.0 : 3.0;
    final arch = Radius.circular(size.width / 2);
    final foot = Radius.circular(isSmall ? 3 : Corner.mark);
    final door = RRect.fromRectAndCorners(
      Offset.zero & size,
      topLeft: arch,
      topRight: arch,
      bottomLeft: foot,
      bottomRight: foot,
    );
    void edge(Color color) => canvas.drawRRect(
      door.deflate(thick / 2),
      Paint()
        ..color = color
        ..style = PaintingStyle.stroke
        ..strokeWidth = thick,
    );
    switch (look) {
      case Visit.open:
        column(canvas, door, hue: hues.teal, hasBead: false);
        // It stands ajar: what is behind it is bright.
        canvas
          ..save()
          ..clipRRect(door)
          ..drawPath(
            Path()
              ..moveTo(size.width, 0)
              ..lineTo(size.width * 0.62, size.height * 0.14)
              ..lineTo(size.width * 0.62, size.height * 0.9)
              ..lineTo(size.width, size.height)
              ..close(),
            Paint()..color = hues.teal.lit.withValues(alpha: 0.55),
          )
          ..restore();
      case Visit.shut:
        canvas.drawRRect(door, Paint()..color = hues.coral.hue.withValues(alpha: 0.16));
        edge(hues.coral.hue);
        final cross = Paint()
          ..color = hues.coral.hue
          ..strokeWidth = thick
          ..strokeCap = StrokeCap.round;
        final reach = size.width * 0.22;
        final middle = Offset(size.width / 2, size.height * 0.56);
        canvas
          ..drawLine(middle + Offset(-reach, -reach), middle + Offset(reach, reach), cross)
          ..drawLine(middle + Offset(reach, -reach), middle + Offset(-reach, reach), cross);
      case Visit.held:
        canvas
          ..save()
          ..clipRRect(door)
          ..drawRect(
            Rect.fromLTRB(0, size.height / 2, size.width, size.height),
            Paint()..color = hues.amber.hue,
          )
          ..restore();
        edge(hues.amber.hue);
      case Visit.never:
        notYet(canvas, door);
    }
  }
}

/// How many of our places the last visit could open, over a door for each of them.
class DoorsLead extends StatelessWidget {
  const DoorsLead(
    this.places, {
    super.key,
    required this.words,
    required this.isWhole,
    required this.onOpen,
    this.grip,
  });

  /// Sites and shops first, the accounts after them.
  final List<Json> places;
  final KnowWords words;

  /// All of them are here. Of a part of them no figure is said.
  final bool isWhole;
  final void Function(Json one) onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = words.strings;
    final open = places.where((one) => lookOf(one) == Visit.open).length;
    final isMany = places.length > 12;
    final formats = formatsOf(context);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: strings('strategy.know.assets.board'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (isWhole)
              Wrap(
                crossAxisAlignment: WrapCrossAlignment.end,
                spacing: Space.two,
                children: [
                  Digits(Decimal.tryParse(open), style: FigureSize.lead.style(context)),
                  Text(
                    strings('strategy.phone.know.opened', {'all': formats.count(places.length)}),
                    style: context.type.bodyMedium,
                  ),
                ],
              ),
            LayoutBuilder(
              builder: (context, box) {
                final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.2;
                final across = isMany ? 7 : (box.maxWidth / 104).floor().clamp(isLarge ? 3 : 4, 8);
                final wide = (box.maxWidth - Space.two * (across - 1)) / across;

                return Wrap(
                  spacing: Space.two,
                  runSpacing: Space.three,
                  children: [
                    for (final one in places)
                      SizedBox(
                        width: wide,
                        child: _door(context, one, wide, isMany: isMany),
                      ),
                  ],
                );
              },
            ),
            if (grip != null) AboveGrip(grip),
          ],
        ),
      ),
    );
  }

  Widget _door(BuildContext context, Json one, double wide, {required bool isMany}) {
    final kind = words.nameOf('asset_kinds', one['kind']) ?? '';
    final name = words.named(one) ?? kind;

    return Semantics(
      button: true,
      label: words.together([words.nameOfAsset(one), kind, lookedAt(context, words, one)]),
      excludeSemantics: true,
      child: InkWell(
        onTap: () => onOpen(one),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Column(
          spacing: Space.one,
          children: [
            Door(
              lookOf(one)!,
              width: double.infinity,
              height: isMany ? 52 : (wide * 1.15).clamp(88, 132),
            ),
            if (!isMany)
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.15,
                child: Text(
                  isolated(name),
                  style: context.type.bodySmall,
                  textAlign: TextAlign.center,
                  maxLines: 3,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// The places of ours nobody can open: the first by its name with the visit that is asked for now, the others
/// under it. On the signal only for a reader who may ask for that visit.
class ShutPlaces extends StatelessWidget {
  const ShutPlaces(this.places, {super.key, required this.desk, required this.onOpen, this.grip});

  final List<Json> places;
  final KnowDesk desk;
  final void Function(Json one) onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final (strings, words) = (desk.strings, desk.words);
    final may = words.mayWriteAssets;
    final first = places.first;

    return Tile(
      rank: may ? Rank.signal : Rank.usual,
      block: may ? null : (hues) => hues.coral,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(
            grip,
            child: Text(strings('strategy.know.assets.lost'), style: context.type.titleSmall),
          ),
          InkWell(
            onTap: () => onOpen(first),
            child: PartsBelow(spacing: 0, [
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.25,
                child: ProseText(
                  isolated(words.nameOfAsset(first)),
                  style: context.type.titleLarge,
                ),
              ),
              ProseText(lookedAt(context, words, first) ?? '', style: context.type.bodySmall),
            ]),
          ),
          if (may) ActBar(first: readItNow(desk, first)),
          for (final one in places.skip(1).take(3))
            EntryRow(
              name: isolated(words.nameOfAsset(one)),
              about: lookedAt(context, words, one),
              goesOn: true,
              onTap: () => onOpen(one),
            ),
        ]),
      ),
    );
  }
}

/// One place: its door, and beside it what the last visit found and when. A name or a word stands alone.
class AssetLead extends StatelessWidget {
  const AssetLead(this.one, {super.key, required this.desk, this.isAsked = false, this.grip});

  final Json one;
  final KnowDesk desk;

  /// What is to be done with it stands on the piece under this one.
  final bool isAsked;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final (strings, words) = (desk.strings, desk.words);
    final look = lookOf(one);
    final kind = words.nameOf('asset_kinds', one['kind']);
    final day = one['looked_at'] is String ? formatsOf(context).date('${one['looked_at']}') : null;
    Widget says(BuildContext context) => PartsBelow(spacing: Space.one, [
      ProseText(
        look == null
            ? isolated(words.nameOfAsset(one))
            : words.nameOf('look_states', one['look_state']) ??
                  strings('strategy.know.assets.neverLooked'),
        style: context.type.headlineMedium,
      ),
      if (day != null) Text(day, style: context.type.bodyMedium),
      if (look == null && kind != null) Text(kind, style: context.type.bodyMedium),
    ]);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => MediaQuery.withClampedTextScaling(
          maxScaleFactor: 1.5,
          child: PartsBelow(spacing: Space.four, [
            if (look == null)
              says(context)
            else
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: Space.four,
                children: [
                  Door(look, width: 92, height: 132),
                  Expanded(
                    child: MediaQuery.withClampedTextScaling(
                      maxScaleFactor: 1.15,
                      child: Builder(builder: says),
                    ),
                  ),
                ],
              ),
            if (look != null)
              PartsBelow(spacing: 0, [
                Semantics(
                  header: true,
                  // Whole, and to be taken along.
                  child: SelectionArea(
                    child: Text(
                      isolated('${one['address'] ?? words.nameOfAsset(one)}'),
                      style: context.type.titleMedium,
                      textAlign: readersEdge(context),
                    ),
                  ),
                ),
                ProseText(
                  words.together([kind, if (one['address'] != null) words.named(one)]),
                  style: context.type.bodySmall,
                ),
              ]),
            if (one['state'] != 'confirmed') ?stateMark(words, one),
            if (one['state'] != 'proposed')
              registerActs(
                desk,
                'assets',
                one,
                more: [
                  if (one['state'] == 'confirmed' && look != null && !isAsked) readItNow(desk, one),
                ],
              ),
            if (grip != null) AboveGrip(grip),
          ]),
        ),
      ),
    );
  }
}

/// Whose a place is and by whose word: said large, with everything it was seen on.
class WhoseItIs extends StatelessWidget {
  const WhoseItIs(this.one, {super.key, required this.words, this.grip});

  final Json one;
  final KnowWords words;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = words.strings;
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.assets.$key', args);

    return Tile(
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(t('whose'), style: context.type.titleSmall)),
          ProseText(
            t(
              one['role'] == 'reseller'
                  ? 'whoseReseller'
                  : one['is_supported'] == true
                  ? 'whoseSupported'
                  : 'whoseWord',
            ),
            style: context.type.titleMedium,
          ),
          for (final by in rowsOf(one['supported_by']))
            if (sentenceOf(strings, by) case final said?)
              ProseText(
                by['on'] is String
                    ? t('seenOn', {'said': said, 'day': formatsOf(context).date('${by['on']}')})
                    : said,
                style: context.type.bodySmall,
              ),
        ]),
      ),
    );
  }
}

/// A place nobody can open, on its own record: the visit that is asked for now.
class LookAgain extends StatelessWidget {
  const LookAgain(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final KnowDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => PartsBelow(spacing: Space.two, [
        BesideGrip(
          grip,
          child: Text(desk.strings('strategy.know.assets.lost'), style: context.type.titleSmall),
        ),
        ProseText(desk.strings('strategy.know.assets.noPassword'), style: context.type.bodySmall),
        ActBar(first: readItNow(desk, one)),
      ]),
    ),
  );
}
