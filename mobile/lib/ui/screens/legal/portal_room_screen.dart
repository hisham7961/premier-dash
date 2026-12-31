/// A room of papers that was assigned to an adviser: how long it stays open, what a stamp can and cannot do, and the
/// papers themselves, standing in it like sheets in a folder.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_pieces.dart';
import 'area_pieces.dart' show SmallWords;
import 'compliance_pieces.dart';
import 'paper_pieces.dart';
import 'portal_pieces.dart';

/// What can and cannot be prevented is said on the folder, before a paper is taken out of it. A paper that may only be
/// read is read in a browser, because this app hands a file over and shows none itself.
class PortalRoomScreen extends StatelessWidget {
  const PortalRoomScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('legal.portal.tabs.room'))),
    body: SectionedPage(
      padding: pageRoom(context, hasSides: true),
      child: AsyncSection<Json>(
        load: () => portalOf(desk).room(id),
        rows: 5,
        panel: true,
        builder: (context, room) => _Room(desk: desk, id: id, room: room),
      ),
    ),
  );
}

class _Room extends StatelessWidget {
  const _Room({required this.desk, required this.id, required this.room});

  final Desk desk;
  final int id;
  final Json room;

  /// So many sheets stand in sight; the rest opens with one press.
  static const int _inSight = 12;

  int _left(Json paper) => (paper['downloads_left'] as num?)?.toInt() ?? 0;
  bool _isTaken(Json paper) =>
      paper['opens'] == true && room['may_take_copies'] == true && _left(paper) > 0;
  bool _isRead(Json paper) => paper['opens'] == true && !_isTaken(paper);

  @override
  Widget build(BuildContext context) =>
      HeldTogether(above: (grip) => _lead(context, grip), below: (grip) => _folder(context, grip));

  /// How long it stays open, and whose room it is and what for.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.portal.room.$key');

    return Tile(
      title: t('closes'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final left = leftUntil(strings, room['closes_at']);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  if (left != null) LeadWord(left.text, late: left.isLate),
                  Text(
                    isolated(formatsOf(context).dateTime('${room['closes_at'] ?? ''}')),
                    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                  ),
                ],
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  NameText('${room['name'] ?? ''}', style: context.type.titleLarge),
                  if (room['purpose'] case final String purpose)
                    NameText(purpose, style: context.type.bodyMedium),
                ],
              ),
              AboveGrip(
                grip,
                child: SmallWords([
                  '${t('sharedBy')}: ${isolated(nameOf(strings, room['shared_by']) ?? '')}',
                ]),
              ),
            ],
          );
        },
      ),
    );
  }

  /// The folder with what is said before a paper is taken out of it, and the papers standing in it.
  Widget _folder(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.portal.room.$key');
    final meta = mapOf(room['meta']);
    final papers = rowsOf(room['documents']);
    // Where it holds for all of them it is said once, on the folder.
    final isWeb = papers.length > 1 && papers.every(_isRead);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Tile(
          grip: grip,
          block: (hues) => hues.amber,
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                BesideGrip(grip, child: Headline(t('before'))),
                for (final line in [meta['limits'], meta['recorded']])
                  if (saidIn(strings, line) case final said?)
                    ProseText(said, style: context.type.bodyMedium),
                if (isWeb) ProseText(t('inABrowser'), style: context.type.titleSmall),
                if (papers.isEmpty) ProseText(t('empty'), style: context.type.titleSmall),
                if (papers.isNotEmpty) const SizedBox(height: _InFolder.lap),
              ],
            ),
          ),
        ),
        if (papers.isNotEmpty)
          Semantics(
            container: true,
            label: strings('legal.portal.tabs.papers'),
            explicitChildNodes: true,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.two),
              child: ShortList([
                for (final (at, paper) in papers.indexed)
                  _InFolder(
                    isLast: at == papers.length - 1,
                    child: Builder(builder: (context) => _paper(context, paper, saysWeb: !isWeb)),
                  ),
              ], first: _inSight),
            ),
          ),
      ],
    );
  }

  Widget _paper(BuildContext context, Json paper, {required bool saysWeb}) {
    final strings = Strings.of(context);
    String t(String key, [Json? args]) => strings('legal.portal.room.$key', args);
    final left = _left(paper);
    final isCounted = paper['downloads_left'] != null;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        // Clear of the corner that is turned down.
        Padding(
          padding: const EdgeInsetsDirectional.only(end: Space.six),
          child: NameText(
            titleOf(strings, paper) ?? strings('legal.document.nameWithheld'),
            style: context.type.titleMedium,
          ),
        ),
        Text(
          together(strings, [
            t('version', {'n': isolated('${paper['version']}')}),
            if (paper['issued_on'] case final day?)
              amidLine(t('dated', {'date': isolated(formatsOf(context).date('$day'))})),
            if (nameOf(strings, paper['allows_label']) case final may?) amidLine(may),
          ]),
          style: quiet,
        ),
        if (isCounted)
          Row(
            spacing: Space.two,
            children: [
              if (left > 0) _Copies(left, of: (paper['download_limit'] as num?)?.toInt() ?? left),
              Expanded(
                child: Text(
                  left > 0 ? strings.plural('legal.portal.room.left', left) : t('noneLeft'),
                  style: context.type.titleSmall,
                ),
              ),
            ],
          ),
        if (paper['opens'] != true)
          NewsMark(t('shut'), news: News.watch)
        else if (_isTaken(paper))
          Builder(
            builder: (inside) => ActRow(
              [
                RecordAct(
                  strings('legal.portal.papers.take'),
                  () => shareFile(inside, desk, portalOf(desk).roomCopy(id, idOf(paper['id']))),
                  quiet: true,
                ),
              ],
              // One copy fewer is left.
              done: (_) async => SectionedPage.refresh(context),
            ),
          )
        else if (saysWeb)
          ProseText(t('inABrowser'), style: quiet),
      ],
    );
  }
}

/// The copies of a paper that may still be taken, whole, and those that were, as rings. A dozen can be told apart.
class _Copies extends StatelessWidget {
  const _Copies(this.left, {required this.of});

  final int left;
  final int of;

  @override
  Widget build(BuildContext context) => of > 12 || of < left
      ? const SizedBox.shrink()
      : ExcludeSemantics(
          child: Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.one,
            children: [
              for (var one = 0; one < of; one++)
                Container(
                  width: Space.three,
                  height: Space.three,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: one < left ? context.hues.sky.hue : null,
                    border: Border.all(color: context.hues.sky.deep),
                  ),
                ),
            ],
          ),
        );
}

/// One sheet of those that stand in a folder: its head lies over the foot of what stands behind it, and its corner is
/// turned down at the end of its first line. It is paper by day and by night.
class _InFolder extends StatelessWidget {
  const _InFolder({required this.child, required this.isLast});

  /// How far it lies over what is behind it.
  static const double lap = Space.five;

  final Widget child;
  final bool isLast;

  @override
  Widget build(BuildContext context) => Theme(
    data: AppTheme.light(),
    child: CustomPaint(
      painter: _Paper(isRight: Directionality.of(context) == TextDirection.ltr),
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: Space.four)
            .copyWith(bottom: isLast ? Space.four : lap + Space.four),
        child: child,
      ),
    ),
  );
}

class _Paper extends CustomPainter {
  const _Paper({required this.isRight});

  /// Which upper corner is turned down.
  final bool isRight;

  @override
  bool shouldRepaint(_Paper old) => old.isRight != isRight;

  @override
  void paint(Canvas canvas, Size size) {
    const round = Radius.circular(Corner.inner);
    const fold = Space.six;
    const top = -_InFolder.lap;
    if (!isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }

    final sheet = Path()
      ..moveTo(0, top + round.y)
      ..arcToPoint(Offset(round.x, top), radius: round)
      ..lineTo(size.width - fold, top)
      ..lineTo(size.width, top + fold)
      ..lineTo(size.width, size.height - round.y)
      ..arcToPoint(Offset(size.width - round.x, size.height), radius: round)
      ..lineTo(round.x, size.height)
      ..arcToPoint(Offset(0, size.height - round.y), radius: round)
      ..close();
    canvas
      ..drawShadow(sheet, Shades.light.text, 3, false)
      ..drawPath(sheet, Paint()..color = Shades.light.tile)
      ..drawPath(
        sheet,
        Paint()
          ..color = Shades.light.edge.withValues(alpha: 0.4)
          ..style = PaintingStyle.stroke,
      )
      ..drawPath(
        Path()
          ..moveTo(size.width - fold, top)
          ..lineTo(size.width - fold, top + fold)
          ..lineTo(size.width, top + fold)
          ..close(),
        Paint()..color = Shades.light.edge.withValues(alpha: 0.45),
      );
  }
}
