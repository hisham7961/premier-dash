/// What one thing is made of, how each part was found to belong to it, and every decision about it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/things_repository.dart';
import '../../../../l10n/strings.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../../../core/money.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart';
import '../enterprise_page.dart';
import '../record_of.dart';
import 'match_parts.dart';
import 'match_screen.dart' show PartTile;

class ThingScreen extends StatelessWidget {
  const ThingScreen(this.thing, {super.key, required this.auth, required this.filters});

  final int thing;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.thing',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final things = ThingsRepository(subject.desk);

      return [
        RecordSection<Json>(
          subject,
          record: thing,
          load: () => things.thing(thing),
          builder: (context, told) => _Thing(
            told,
            acts: ThingActs(Strings.of(context), things),
            opens: (link) => legalLink(context, link, auth: auth, filters: filters),
            entity: subject.companies.single['id'],
          ),
        ),
      ];
    },
  );
}

class _Thing extends StatefulWidget {
  const _Thing(this.thing, {required this.acts, required this.opens, required this.entity});

  final Json thing;
  final ThingActs acts;
  final VoidCallback? Function(String link) opens;
  final Object? entity;

  @override
  State<_Thing> createState() => _ThingState();
}

class _ThingState extends State<_Thing> {
  final _ticked = <int>{};

  @override
  void didUpdateWidget(_Thing before) {
    super.didUpdateWidget(before);
    if (before.thing != widget.thing) _ticked.clear();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => linkSay(strings, key, args);
    final thing = widget.thing;
    final parts = rowsOf(thing['parts']);
    final questions = rowsOf(thing['questions']);
    final changes = rowsOf(thing['changes']);
    // One that went into another holds no records any more: the other one has them, and the way there is what is left.
    final hasGone = thing['joined_into'] != null;
    final mayDecide = !hasGone && parts.every((one) => one['hidden'] != true);
    final maySplit = mayDecide && parts.length > 1;
    final into = !hasGone
        ? null
        : widget.opens('/enterprise/things/${thing['joined_into']}?entity=${widget.entity}');

    final isAlike = {for (final one in parts) mapOf(one['sureness'])['key']}.length == 1;
    final isTicked = _ticked.isNotEmpty;
    final asked = questions.firstOrNull;

    Widget lead(Cuts? grip) => Tile(
      rank: Rank.lead,
      title: hasGone ? null : t('parts'),
      beside: hasGone
          ? null
          : Builder(
              builder: (context) =>
                  Digits(Decimal.tryParse(parts.length), style: FigureSize.high.style(context)),
            ),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                NameText(
                  saidBy(strings, thing['name']) ?? '',
                  style: '${saidBy(strings, thing['name'])}'.length > 20
                      ? FigureSize.head.words(context)
                      : FigureSize.high.words(context),
                ),
                ProseText(
                  together(strings, [
                    t('number', {'number': thing['id']}),
                    // How sure all of them are is said once.
                    if (isAlike) amidLine(saidBy(strings, mapOf(parts.first['sureness'])['title'])),
                  ]),
                  style: context.type.bodySmall,
                ),
              ],
            ),
            if (!hasGone && !mayDecide) ProseText(t('mayNotDecide')),
            for (final (at, part) in parts.indexed)
              Strand(
                isLast: at == parts.length - 1,
                isSure: mapOf(part['sureness'])['key'] == 'certain',
                child: PartTile(
                  part,
                  whole: saidBy(strings, thing['name']),
                  opens: widget.opens,
                  lead: maySplit
                      ? Semantics(
                          label: t('choose', {'what': partName(strings, part)}),
                          child: Checkbox(
                            value: _ticked.contains(idOf(part['id'])),
                            onChanged: (on) => setState(
                              () => on == true
                                  ? _ticked.add(idOf(part['id']))
                                  : _ticked.remove(idOf(part['id'])),
                            ),
                          ),
                        )
                      : null,
                  // What is certain is the usual and has no word in sight.
                  state: isAlike || mapOf(part['sureness'])['key'] == 'certain'
                      ? null
                      : sureMark(strings, part['sureness']),
                  lines: [
                    together(
                      strings,
                      amidLines([
                        saidBy(strings, mapOf(part['rule'])['title']) ?? '',
                        saidBy(strings, mapOf(part['sureness'])['title']) ?? '',
                      ]),
                    ),
                    t('since', {'at': isolated(formats.dateTime('${part['since']}'))}),
                  ],
                ),
              ),
            if (isTicked && _ticked.length == parts.length) ProseText(t('leaveOne')),
            if (isTicked && _ticked.length < parts.length)
              ActBar(first: widget.acts.split(thing, [..._ticked])),
            AboveGrip(
              grip,
              child: maySplit && !isTicked
                  ? ProseText(t('partsHow'), style: context.type.bodySmall)
                  : null,
            ),
          ],
        ),
      ),
    );
    VoidCallback? open(Json one) =>
        widget.opens('/enterprise/matches/${one['id']}?entity=${widget.entity}');
    Widget decisions(Cuts? grip) => _Decisions(
      changes,
      acts: widget.acts,
      mayDecide: mayDecide,
      join: mayDecide ? widget.acts.join(thing) : null,
      grip: grip,
    );
    // What is still asked of it comes first, and is answered here.
    Widget next(Cuts? grip) => hasGone
        ? Tile(
            rank: into == null ? Rank.usual : Rank.signal,
            grip: grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                BesideGrip(grip, child: Headline(t('joinedInto'))),
                if (into != null) Act(t('openThat'), onPressed: into, kind: ActKind.main),
              ],
            ),
          )
        : asked == null
        ? decisions(grip)
        : QuestionInHand(
            asked,
            acts: widget.acts,
            grip: grip,
            open: open(asked),
            said: saidBy(strings, thing['name']),
          );

    final rest = [
      if (questions.length > 1)
        RowPanel(
          title: t('stillAsked'),
          children: [
            for (final one in questions.skip(1))
              EntryRow(
                name: isolated(partName(strings, rowsOf(one['theirs']).firstOrNull ?? const {})),
                about: together(
                  strings,
                  amidLines([
                    saidBy(strings, mapOf(one['sureness'])['title']) ?? '',
                    saidBy(strings, mapOf(one['rule'])['title']) ?? '',
                  ]),
                ),
                figure: one['worth'] == null ? null : Figure(Metric.from(one['worth'])),
                goesOn: true,
                onTap: open(one),
              ),
          ],
        ),
      if (hasGone ? changes.isNotEmpty : asked != null) decisions(null),
    ];

    return Gripping.isFor(context)
        ? Gripping(above: lead, below: next, beneath: rest)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(null), next(null), ...rest],
          );
  }
}

/// Every decision about it, the latest first as the server has them, each with its way back where it still has one.
class _Decisions extends StatelessWidget {
  const _Decisions(
    this.changes, {
    required this.acts,
    required this.mayDecide,
    this.join,
    this.grip,
  });

  final List<Json> changes;
  final ThingActs acts;
  final bool mayDecide;
  final PageAct? join;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(linkSay(strings, 'decisions'))),
            if (changes.isEmpty)
              ProseText(linkSay(strings, 'noDecisions'), style: context.type.bodyMedium),
            for (final one in changes) ...[
              EntryRow(
                name: saidBy(strings, mapOf(one['act'])['title']) ?? '',
                about: [
                  ?saidBy(strings, one['why']),
                  together(strings, [
                    isolated('${one['by'] ?? linkSay(strings, 'byRule')}'),
                    isolated(formats.dateTime('${one['at']}')),
                  ]),
                ].join('\n'),
              ),
              if (one['may_undo'] == true && mayDecide) ActBar(others: [acts.undo(one)]),
            ],
            if (join case final join?) ActBar(others: [join]),
          ],
        ),
      ),
    );
  }
}

/// A record on its strand: it runs along the edge the reader begins at and into the thing, whole where it is certain,
/// broken where it is not.
class Strand extends StatelessWidget {
  const Strand({super.key, required this.isLast, required this.isSure, required this.child});

  final bool isLast;
  final bool isSure;
  final Widget child;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _StrandPainter(
      context,
      isLast,
      isSure,
      Directionality.of(context) == TextDirection.rtl,
    ),
    child: Padding(
      padding: const EdgeInsetsDirectional.only(start: Space.six),
      child: child,
    ),
  );
}

class _StrandPainter extends Painted {
  _StrandPainter(super.context, this.isLast, this.isSure, this.isTurned);

  final bool isLast;
  final bool isSure;
  final bool isTurned;

  @override
  List<Object?> get drawn => [isLast, isSure, isTurned, hues.teal];

  @override
  void paint(Canvas canvas, Size size) {
    double x(double at) => isTurned ? size.width - at : at;
    const at = 26.0;
    const bend = 14.0;
    final brush = Paint()
      ..color = hues.teal.hue
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = 3;
    // From the piece before it, through the room between them.
    final way = Path()
      ..moveTo(x(4), -Space.three)
      ..lineTo(x(4), at - bend)
      ..quadraticBezierTo(x(4), at, x(4 + bend), at);
    if (!isLast) canvas.drawLine(Offset(x(4), 0), Offset(x(4), size.height), brush);
    if (isSure) {
      canvas.drawPath(way, brush);
    } else {
      for (final part in way.computeMetrics()) {
        for (var gone = 0.0; gone < part.length; gone += 9) {
          canvas.drawPath(part.extractPath(gone, gone + 4), brush);
        }
      }
    }
    canvas.drawCircle(Offset(x(4 + bend), at), 4.5, Paint()..color = hues.teal.hue);
  }
}
