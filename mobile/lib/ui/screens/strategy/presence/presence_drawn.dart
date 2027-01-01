/// What the pages of our presence draw: each visit of ours to a site as a light, what is to be mended there first, and
/// whether a channel can be seen from outside at all.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart' show AsyncSection;
import '../parts/charts.dart' show Bead, Beads;
import '../parts/lights.dart';
import '../parts/said.dart';
import 'presence_words.dart';

/// A light for every visit, side by side over the whole line: teal where the site answered, coral where it did not, hatched
/// where nothing can be said of it. It says how often and not when, for no day is known here.
class VisitLights extends StatelessWidget {
  const VisitLights(this.answered, {super.key, this.high = Space.five});

  /// `{percent, visits, known}`
  final Json answered;
  final double high;

  /// More visits than this stand for their share, one light for several.
  static const int _most = 24;

  @override
  Widget build(BuildContext context) {
    final visits = (shareOf(answered['visits']) ?? 0).toInt();
    final known = (shareOf(answered['known']) ?? 0).toInt();
    final share = shareOf(answered['percent']);
    final all = math.max(visits, known);
    final came = share == null ? 0 : (share * known / 100).round();
    final lights = [
      for (var n = 0; n < math.min(all, _most); n++)
        if (all <= _most ? n : n * all ~/ _most case final at)
          at < came
              ? Bead.done
              : share != null && at < known
              ? Bead.amiss
              : Bead.ahead,
    ];

    return ExcludeSemantics(
      child: SizedBox(
        height: high,
        child: Row(
          spacing: lights.length > 12 ? 2 : Space.one,
          children: [
            for (final light in lights.isEmpty ? const [Bead.ahead] : lights)
              Expanded(
                child: SizedBox.expand(
                  child: light == Bead.ahead
                      ? Hatched(radius: BorderRadius.circular(Corner.mark), step: 5)
                      : DecoratedBox(
                          decoration: BoxDecoration(
                            gradient: (light == Bead.done ? context.hues.teal : context.hues.coral)
                                .run(),
                            borderRadius: BorderRadius.circular(Corner.mark),
                          ),
                        ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// How a stranger finds our sites: each with its visits as lights, how many of them were answered, and what is open on it.
class SitesFound extends StatelessWidget {
  const SitesFound(this.sites, {super.key, this.grip, required this.open});

  /// So many stand in the first piece. The others follow in the piece of all our sites.
  static const int most = 4;

  final List<Json> sites;

  final Cuts? grip;
  final VoidCallback? Function(Json site) open;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: presenceSays(context, 'home.found'),
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          for (final (at, site) in sites.take(most).indexed)
            _site(context, site, isLast: at == math.min(sites.length, most) - 1),
        ],
      ),
    ),
  );

  Widget _site(BuildContext context, Json one, {required bool isLast}) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall;
    final answered = mapOf(one['answered']);
    final share = shareText(answered['percent']);
    final visits = (shareOf(answered['visits']) ?? 0).toInt();
    final known = (shareOf(answered['known']) ?? 0).toInt();
    final press = open(one);
    final figure = FigureSize.head.style(context).copyWith(height: 1);

    return InkWell(
      onTap: press,
      borderRadius: BorderRadius.circular(Corner.inner),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            spacing: Space.three,
            children: [
              Expanded(child: Text(nameOfPlace(strings, one), style: context.type.titleMedium)),
              if (share == null)
                Text(
                  presenceSays(context, 'looks.${lookOf(one['state']).$1}'),
                  style: context.type.titleSmall,
                )
              else
                Text(
                  share,
                  style: figure,
                  strutStyle: StrutStyle.fromTextStyle(figure, forceStrutHeight: true),
                ),
            ],
          ),
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            spacing: Space.three,
            children: [
              Text(isolated('${one['host']}'), style: quiet),
              if (share != null)
                Text(presenceCounts(context, 'home.answersOf', answered['known']), style: quiet),
            ],
          ),
          VisitLights(answered),
          // The hatched lights have their word, for the share beside them leaves those visits out.
          if (share != null && visits > known)
            Text(
              '${presenceSays(context, 'site.unknown')}: ${countOf(context, visits - known)}',
              style: quiet,
            ),
          isLast ? AboveGrip(grip, child: _findings(context, one)) : _findings(context, one),
        ],
      ),
    );
  }

  /// A mark for each finding, the first in the hue of the worst.
  Widget _findings(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final n = (shareOf(one['open_findings']) ?? 0).toInt();
    final worst = one['worst'];

    return Row(
      spacing: Space.two,
      children: [
        if (n > 0)
          Beads(size: Space.two + 2, [
            for (var at = 0; at < math.min(n, 9); at++)
              at == 0 ? (hueOfGravity(worst, context.hues), Bead.done) : (null, Bead.ahead),
          ]),
        Expanded(
          child: Text(
            beside(strings, [
              presenceCounts(context, 'home.openCount', n),
              if (worst != null) amidLine(strings('strategy.parts.severity.$worst')),
            ]),
            style: context.type.bodySmall,
          ),
        ),
      ],
    );
  }
}

/// The gravest that is open, on the signal where this reader may decide on it. It leads to the finding and decides nothing.
/// `answer` came with the page; where it did not, this place asks again and says so.
class MendFirst extends StatelessWidget {
  const MendFirst(this.reader, {super.key, this.answer, this.site, this.grip});

  final PresenceReader reader;
  final Json? answer;

  /// The number of one site, or null for all of them.
  final int? site;
  final Cuts? grip;

  static Future<Json> ask(PresenceReader reader, {int? site}) =>
      reader.repository.findings({'state': 'open'}, 1, site: site);

  @override
  Widget build(BuildContext context) {
    final title = presenceSays(context, 'home.mendFirst');

    return switch (answer) {
      final answer? => _piece(context, rowsOf(answer['data']).firstOrNull),
      null => Tile(
        title: title,
        grip: grip,
        child: AsyncSection<Json>(
          rows: 2,
          called: title,
          load: () => ask(reader, site: site),
          builder: (context, answer) => _words(context, rowsOf(answer['data']).firstOrNull),
        ),
      ),
    };
  }

  Widget _piece(BuildContext context, Json? one) => Tile(
    rank: one != null && reader.mayJudge ? Rank.signal : Rank.usual,
    grip: grip,
    child: Builder(
      builder: (context) => PartsBelow(spacing: Space.two, [
        BesideGrip(
          grip,
          child: Text(presenceSays(context, 'home.mendFirst'), style: context.type.titleSmall),
        ),
        _words(context, one),
      ]),
    ),
  );

  Widget _words(BuildContext context, Json? one) {
    if (one == null) return ProseText(presenceSays(context, 'findings.none'));
    final strings = Strings.of(context);
    final open = reader.tap(context, one['link'] as String?);

    return PartsBelow(spacing: Space.two, [
      LargeSentence(sentenceOf(strings, one['said']) ?? '', style: context.type.titleLarge),
      Text(
        beside(strings, [
          strings('strategy.parts.severity.${one['severity']}'),
          amidLine(codedOf(strings, one['nature'])),
          if (site == null) isolated('${mapOf(one['place'])['host'] ?? ''}'),
          amidLine(presenceSays(context, 'since', {'day': dayOf(context, one['first_seen_on'])})),
          if (one['asks_the_law'] == true) amidLine(presenceSays(context, 'asksLaw')),
        ]),
        style: context.type.bodySmall,
      ),
      if (open != null)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Act(
            presenceSays(context, 'phone.openFinding'),
            // The signal is for a step this reader can take.
            kind: reader.mayJudge ? ActKind.main : ActKind.usual,
            after: Signs.onward,
            onPressed: open,
          ),
        ),
    ]);
  }
}

/// Whether somebody without an account can see it: full where it was read, coral where nothing answered, hatched where the
/// network keeps it to those who sign in, a ring before the first look.
class SeenMark extends StatelessWidget {
  const SeenMark(this.state, {super.key});

  final Object? state;

  @override
  Widget build(BuildContext context) {
    final hues = context.hues;

    return Beads(size: Space.four, [
      switch (lookOf(state).$2) {
        Signal.positive => (hues.teal, Bead.done),
        Signal.danger => (hues.coral, Bead.done),
        Signal.warning => (hues.amber, Bead.amiss),
        _ => (null, Bead.ahead),
      },
    ]);
  }
}
