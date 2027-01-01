/// The briefing of today: the figures of the last finished day, the first thing that is critical now with the press
/// that takes it on, what waits besides, and the rest of the brief. How this reader wants to be told of the ones to
/// come is behind the last line of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText;
import '../../../widgets/states.dart';
import '../parts/asked_acts.dart' show doneOrReadAgain;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'brief_body.dart';
import 'brief_head.dart';
import 'brief_points.dart';
import 'brief_work.dart';
import 'office_parts.dart';
import 'telling_part.dart';
import 'write_brief.dart';

class BriefingScreen extends StatefulWidget {
  const BriefingScreen({super.key, required this.auth, required this.filters, this.show});

  final AuthController auth;
  final FiltersController filters;

  /// What a link opens it on: `settings`, or the day.
  final String? show;

  @override
  State<BriefingScreen> createState() => _BriefingScreenState();
}

class _BriefingScreenState extends State<BriefingScreen> {
  late bool _isToldHere = widget.show == 'settings';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.briefing',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = OfficeDesk(auth: widget.auth, filters: widget.filters, subject: subject);
      final strings = Strings.of(context);

      return [
        if (_isToldHere) ...[
          HowToldPart(key: const ValueKey('settings'), desk: desk),
          RowPanel(
            children: [
              EntryRow(
                name: strings('strategy.phone.brief.toToday'),
                lead: const SignMark(Signs.calendar),
                goesOn: true,
                onTap: () => setState(() => _isToldHere = false),
              ),
            ],
          ),
        ] else ...[
          AsyncSection<Json>(
            key: const ValueKey('today'),
            load: desk.repository.today,
            shape: const LeadShape(),
            builder: (context, today) => _Today(today, desk: desk),
          ),
          RowPanel(
            children: [
              EntryRow(
                name: strings('strategy.phone.brief.told'),
                about: strings('strategy.phone.brief.toldAbout'),
                lead: const SignMark(Signs.bell),
                goesOn: true,
                onTap: () => setState(() => _isToldHere = true),
              ),
            ],
          ),
        ],
      ];
    },
  );
}

class _Today extends StatelessWidget {
  const _Today(this.today, {required this.desk});

  final Json today;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final grave = rowsOf(today['grave']);
    final asking = [
      for (final one in grave)
        if (!isTaken(one)) one,
    ];
    final taken = [
      for (final one in grave)
        if (isTaken(one)) one,
    ];
    final brief = mapOrNull(today['brief']);
    // How the last look ended. That nothing is listed says something only beside that.
    final looked = mapOrNull(today['looked']);
    final waiting = mapOf(today['waiting']);
    final waits = rowsOf(waiting['first']);
    final waitsHere = asking.isEmpty && waits.isNotEmpty;

    Widget lead([Cuts? grip]) => brief == null
        ? _None(desk: desk, grip: grip)
        : BriefHead(brief, desk: desk, isOnItsOwn: false, grip: grip);
    Widget? foremost([Cuts? grip]) => asking.isNotEmpty
        ? _Grave(asking, all: grave, desk: desk, grip: grip)
        : waitsHere
        ? Foremost(waits.first, desk: desk, grip: grip, much: _much(context, waiting))
        : null;
    final hasForemost = asking.isNotEmpty || waitsHere;

    return Sides([
      if (hasForemost && Gripping.isFor(context))
        Gripping(above: lead, below: (grip) => foremost(grip)!, share: 0.4)
      else ...[
        lead(),
        ?foremost(),
      ],
      if (looked != null) _looked(context, looked, isCalm: grave.isEmpty),
      Aside(_waiting(context, waiting, waitsHere ? waits.skip(1).toList() : waits, waitsHere)),
      if (brief != null) ...BriefBody(brief, desk: desk).pieces(context),
      if (taken.isNotEmpty)
        Aside(
          RowPanel(
            title: say(context, 'briefing.grave'),
            children: [for (final one in taken) graveRow(context, one, desk)],
          ),
        ),
    ]);
  }

  static String _much(BuildContext context, Json waiting) =>
      '${countOf(context, howMany(waiting['count']))}${waiting['has_more'] == true ? '+' : ''}';

  /// When somebody last looked for what is critical, and what that look is worth.
  Widget _looked(BuildContext context, Json looked, {required bool isCalm}) {
    final when = looked['at'] == null
        ? null
        : say(context, 'briefing.lookedAt', {'at': at(context, looked['at'])});
    final said = sentencesOf(Strings.of(context), looked['said']).join(' ');
    final isSound = looked['state'] == 'whole';

    return StateLine([
      Caution(
        // Nothing is listed: the line says what it is that nothing was found of.
        title: isCalm
            ? '${say(context, 'briefing.grave')}: ${said.isEmpty ? when ?? '' : said}'
            : said.isEmpty
            ? when ?? ''
            : said,
        body: said.isEmpty ? '' : when ?? '',
        news: isSound ? News.good : News.watch,
      ),
    ]);
  }

  /// What waits over all of the centre, and how much of it is here.
  Widget _waiting(BuildContext context, Json waiting, List<Json> rows, bool isFirstAbove) {
    final count = howMany(waiting['count']);
    final couldNot = howMany(waiting['parts_that_could_not_say']);
    final hasMore = waiting['has_more'] == true;
    if (count == 0 && rows.isEmpty) return WaitingCard(waiting, desk: desk);
    if (rows.isEmpty && couldNot == 0) return const SizedBox.shrink();

    return RowPanel(
      title: isFirstAbove
          ? Strings.of(context)('strategy.phone.tower.after')
          : say(context, 'waiting.title'),
      beside: isFirstAbove
          ? null
          : Text(
              _much(context, waiting),
              textDirection: TextDirection.ltr,
              style: FigureSize.head.style(context),
            ),
      foot: SaidLines([
        if (count > rows.length || hasMore)
          sayMany(context, hasMore ? 'waiting.allAndMore' : 'waiting.all', count, {
            'shown': countOf(context, rowsOf(waiting['first']).length),
          }),
        if (couldNot > 0) sayMany(context, 'waiting.couldNot', couldNot),
      ], isQuiet: true),
      children: [
        ShortList(first: 3, [for (final one in rows) waitingEntry(context, one, desk)]),
      ],
    );
  }
}

/// The day without a brief: that there is none, and having one written.
class _None extends StatelessWidget {
  const _None({required this.desk, required this.grip});

  final OfficeDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Padding(
        padding: EdgeInsets.only(bottom: grip?.bottomEnd?.height ?? 0),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            ProseText(say(context, 'briefing.none'), style: context.type.headlineSmall),
            WriteBrief(desk: desk),
          ],
        ),
      ),
    ),
  );
}

/// What is critical and with nobody, one at a time: the press ends the asking for everybody, and the next steps up.
class _Grave extends StatelessWidget {
  const _Grave(this.asking, {required this.all, required this.desk, required this.grip});

  final List<Json> asking;
  final List<Json> all;
  final OfficeDesk desk;
  final Cuts? grip;

  Future<bool> _take(BuildContext context, Json one) async {
    try {
      await doneOrReadAgain(context, () => desk.repository.takeOn(one['id']));
    } on ApiException catch (cause) {
      if (context.mounted) toast(context, cause.message, isRefused: true);

      return false;
    }
    if (context.mounted) {
      toast(context, say(context, 'acts.acknowledged'));
      SectionedPage.refresh(context).ignore();
    }

    return true;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Matters(
      [
        for (final one in asking)
          Matter(
            key: '${one['id']}',
            what: sentence(context, one['said']) ?? sentence(context, one['title']) ?? '',
            kind: gravitySaid(strings, gravityOf(one)),
            due: say(context, 'brief.written', {'at': at(context, one['made_at'])}),
            yes: Answer(
              say(context, 'acts.acknowledge'),
              Signs.personCheck,
              () => _take(context, one),
            ),
            onOpen: desk.tap(context, one['link'] as String?),
          ),
      ],
      title: say(context, 'briefing.grave'),
      emptySays: say(context, 'acts.acknowledged'),
      grip: grip,
      allSays: strings('statistics.showAll', {'n': '${all.length}'}),
      onAll: () => openSheet<void>(
        context,
        title: say(context, 'briefing.grave'),
        about: say(context, 'briefing.graveNote'),
        builder: (sheet) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [for (final one in all) graveRow(sheet, one, desk)],
        ),
      ),
    );
  }
}

/// Something critical in a list: when it was written and with whom it is. Where nobody took it on,
/// nothing is said of that: it is what the list is of.
Widget graveRow(BuildContext context, Json one, OfficeDesk desk) => EntryRow(
  name: asSaid(
    Strings.of(context),
    sentence(context, one['said']) ?? sentence(context, one['title']) ?? '',
  ),
  about: beside(Strings.of(context), [
    gravitySaid(Strings.of(context), gravityOf(one)),
    at(context, one['made_at']),
    if (isTaken(one)) takenBy(context, mapOf(one['marks'])),
  ]),
  lead: PointLight(hueOfGravity(gravityOf(one), context.hues)),
  goesOn: true,
  onTap: desk.tap(context, one['link'] as String?),
);
