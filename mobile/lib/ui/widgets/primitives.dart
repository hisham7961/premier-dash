/// The small pieces every screen is built from.
library;

import 'dart:math' as math;

import 'package:intl/intl.dart' show Bidi;
import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../theme/app_theme.dart';
import 'figure_text.dart';
import 'metric_hint.dart';
import 'supposed_figures.dart';

/// Which way a name coming out of Odoo should be laid out, read from the name itself.
///
/// A Latin company name inside an Arabic screen otherwise has its trailing punctuation
/// moved to the other end: "AlNahda Trading Co." is drawn as ".AlNahda Trading Co", and an
/// Arabic name inside an English screen suffers the mirror of it. Partner names, product
/// names and document references all come from the business's own data, in whichever
/// language it was typed, so none of them can take their direction from the interface.
TextDirection directionOf(String text) =>
    Bidi.detectRtlDirectionality(text) ? TextDirection.rtl : TextDirection.ltr;

/// A sentence the server wrote, with its bare figures isolated where the line runs
/// right to left.
///
/// Measured before it was written, because the mechanism is not obvious and the reviewer who
/// filed it had it slightly wrong. Laying out `ارتفع الإيراد 12.5% مقارنة بالفترة السابقة.`
/// at `TextDirection.rtl` and reading the glyph boxes back: the figure as a whole sits in the
/// same place either way — it does not drift down the line — but *inside* it the per-cent
/// sign and its digits swap. Bare, the sign paints at x=336 and the digits at x=350, so the
/// line reads `%12.5`; isolated, the digits are at 336 and the sign at 392, which is
/// `12.5%`. The sign is a European terminator and resolves on its own unless something holds
/// the two together.
///
/// Only where the paragraph is right to left: in English the isolates change nothing a
/// reader sees and add two invisible code points to a string that can be selected and
/// copied.
class ProseText extends StatelessWidget {
  const ProseText(this.text, {super.key, this.style, this.textAlign});

  final String text;
  final TextStyle? style;
  final TextAlign? textAlign;

  @override
  Widget build(BuildContext context) => Text(
    Directionality.of(context) == TextDirection.rtl ? isolateFiguresInProse(text) : text,
    style: style,
    textAlign: textAlign,
  );
}

/// An app-bar title that gives way by shrinking rather than by losing its end.
///
/// The toolbar is a fixed height, and every main tab in this product puts three controls in
/// its app bar — search, the filter button (which carries the period as words) and the
/// assistant. At one and a half times the text size the title was left 92.8 points and
/// "Dashboard" rendered as "Dashbo…": silently, because `TextOverflow.ellipsis` throws
/// nothing and the string is still in the tree, which is why the test written to catch this
/// passed while it happened.
///
/// A title a little smaller still names the screen. A title with its end cut off does not, and nor
/// does one shrunk until nobody can read it: before it comes to that, it goes on two lines.
class ScreenTitle extends StatelessWidget {
  const ScreenTitle(this.text, {super.key});

  final String text;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      double wide(Iterable<String> words) {
        final line = TextPainter(
          text: TextSpan(text: words.join(' '), style: DefaultTextStyle.of(context).style),
          textDirection: Directionality.of(context),
          textScaler: MediaQuery.textScalerOf(context),
        )..layout();
        final width = line.width;
        line.dispose();

        return width;
      }

      final words = text.split(' ');
      final folds = words.length > 1 && room.maxWidth < wide(words) * 0.75;

      return ConstrainedBox(
        constraints: const BoxConstraints(maxHeight: kToolbarHeight - 6),
        child: FittedBox(
          fit: BoxFit.scaleDown,
          alignment: AlignmentDirectional.centerStart,
          child: folds
              ? SizedBox(
                  // Wide enough for the longer of the two lines where they are most alike.
                  width:
                      [
                        for (var at = 1; at < words.length; at++)
                          math.max(wide(words.take(at)), wide(words.skip(at))),
                      ].reduce(math.min).ceilToDouble() +
                      1,
                  child: Text(text, maxLines: 2),
                )
              // Room of its own: laid out without any, a line that runs both ways is measured a hair
              // too narrow, and loses its last figures to an ellipsis.
              : SizedBox(width: wide(words).ceilToDouble() + 1, child: Text(text, maxLines: 1)),
        ),
      );
    },
  );
}

/// A name laid out in its own direction, but aligned with the column it sits in.
///
/// `directionOf` on a `Text` fixes the glyph order and keeps "AlNahda Trading Co." from
/// losing its full stop to the other end — but it also hands the paragraph its own
/// alignment, so one Arabic name in a list of Latin ones jumps to the far side and the
/// column turns ragged. Wrapping the string in a first-strong isolate gets the first
/// without the second: the run is shaped by its own direction, and the line is still laid
/// out, and aligned, by the direction of the screen.
String isolated(String text) =>
    '${Formats.firstStrongIsolate}$text${Formats.popDirectionalIsolate}';

/// A few short facts on one line, each a text of its own.
///
/// Space keeps them apart, and what does not fit goes on beneath. To a screen reader the line stays
/// one thing to stop at.
class FactsLine extends StatelessWidget {
  const FactsLine(this.facts, {super.key, this.style});

  final List<String> facts;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Wrap(
      spacing: 14,
      runSpacing: 2,
      children: [
        for (final fact in facts) Text(fact, textDirection: directionOf(fact), style: style),
      ],
    ),
  );
}

/// A sentence somebody wrote, in the direction of its own language and with every figure in it in
/// order. [isolated] alone gives the first without the second: inside it, "49%" after an Arabic
/// word is still drawn "%49".
String written(String text) => isolated(isolateFiguresInProse(text));

/// Break opportunities inside a long unbroken value, so it wraps where a reader expects.
///
/// An email is one token, and a column two thirds of a phone wide cannot hold
/// `alnahda.supplies@example.invalid`. With nowhere legal to break, the layout breaks between
/// two arbitrary letters and draws `alnahda.supplies@example.inval` over `id` — which is not
/// that address, and reads as a typo in the business's own records. A zero-width space after
/// the `@` and after each dot in what follows gives the line breaker somewhere sensible to go;
/// it is invisible, it occupies no width when the value does fit, and the glyphs either side
/// stay joined.
///
/// Deliberately not applied before a dot in a number: `576,986.383` is one token on purpose.
String breakable(String value) {
  final at = value.indexOf('@');
  if (at < 0) return value;

  return '${value.substring(0, at + 1)}\u200b${value.substring(at + 1).replaceAll('.', '.\u200b')}';
}

/// An icon whose shape carries its meaning, drawn the same way in both languages.
///
/// Flutter marks a few icons `matchTextDirection: true`, so they are mirrored in an Arabic
/// layout. For a chevron that is right: "onward" is leftward here. For a glyph that depicts
/// something, it is not. `Icons.trending_up` mirrored is a line that falls, on a tab that
/// leads to charts still plotting time left to right; `Icons.functions` mirrored is a
/// backwards Σ, which is not a sigma. Pinning the direction keeps the shape it means.
///
/// Use it for an icon that depicts a thing or a direction in the data. Leave navigation
/// chevrons and back arrows alone — those are about the reader, and the reader is mirrored.
class UprightIcon extends StatelessWidget {
  const UprightIcon(this.icon, {super.key, this.size, this.color});

  final IconData icon;
  final double? size;
  final Color? color;

  @override
  Widget build(BuildContext context) =>
      Icon(icon, size: size, color: color, textDirection: TextDirection.ltr);
}

/// A figure, written so it cannot be mistaken for something else.
///
/// Always left-to-right and always isolated from the text around it. Without the isolation
/// an Arabic line moves a leading sign to the far end of the run, so "−4.55%" lays out as
/// "4.55%−" and reads as a gain followed by a dash. Tabular digits so a column of figures
/// does not shuffle sideways between refreshes.
///
/// The amount, its per-cent sign and its currency code are one figure and are built as one
/// run here, never as neighbouring widgets in a `Row`: a row is laid out in the direction of
/// the screen, so three children that read "29.23 %" in English read "% 29.23" in Arabic.
/// The code follows the amount — `463,332.392 KWD` — which is what the server writes in
/// `Figures::money()` and what the web dashboard paints, and it stays there in both
/// languages.
class MoneyText extends StatelessWidget {
  const MoneyText(
    this.value, {
    super.key,
    this.currency,
    this.decimals,
    this.style,
    this.signed = false,
    this.compact = false,
    this.percent = false,
  });

  final Object? value;
  final String? currency;
  final int? decimals;
  final TextStyle? style;
  final bool signed;
  final bool compact;

  /// Appends the per-cent sign to the digits, inside the same run.
  final bool percent;

  static const MoneyFormat _format = MoneyFormat();

  @override
  Widget build(BuildContext context) {
    final decimal = Decimal.tryParse(value);
    final amount = decimal == null
        ? '—'
        : compact
        ? _format.compact(decimal)
        : _format.format(decimal, decimals: decimals, signed: signed);
    // A figure that could not be worked out is a dash, and a dash takes no per-cent sign.
    final text = decimal != null && percent ? '$amount%' : amount;

    final figure = (style ?? Theme.of(context).textTheme.bodyLarge)?.copyWith(
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    final body = currency == null
        ? Text(text, style: figure, textDirection: TextDirection.ltr)
        : Text.rich(
            TextSpan(
              children: [
                TextSpan(text: text),
                // The code says which money this is; the amount is the thing being read.
                // Set at the same weight and colour it competes with the digits, which at
                // headline size turns "KWD" into the last word of the figure.
                TextSpan(text: ' $currency', style: _code(context, figure)),
              ],
            ),
            style: figure,
            textDirection: TextDirection.ltr,
          );

    return Directionality(textDirection: TextDirection.ltr, child: body);
  }

  /// The currency code, quieter than the amount but never too small to read.
  TextStyle? _code(BuildContext context, TextStyle? figure) {
    final size = figure?.fontSize;
    return figure?.copyWith(
      color: PremierColors.of(context).muted,
      fontWeight: FontWeight.w600,
      fontSize: size == null ? null : math.max(11.5, size * 0.6),
    );
  }
}

/// The change beside a figure: a percentage, a direction and a colour that agree with each
/// other. The arrow is not decoration — it is the direction the backend reported, so a
/// reader who cannot tell the colours apart still gets the message.
class ChangeBadge extends StatelessWidget {
  const ChangeBadge(
    this.percent, {
    super.key,
    this.compact = false,
    this.direction,
    this.inverted = false,
    this.points,
    this.favourable,
    this.unjudged = false,
    this.said,
  });

  /// The movement: a percentage, unless [said] writes it in the unit it has.
  final Metric percent;
  final String? said;
  final bool compact;

  /// 'up' | 'down' | 'flat', where the payload carries it beside the percentage rather
  /// than inside the metric's own meta — the comparison engine's shape.
  final String? direction;

  /// For a figure where a rise is bad news, where no definition is to hand to say so.
  final bool inverted;

  /// The same movement in percentage points, for a figure that is itself a percentage.
  ///
  /// The server fills exactly one of [percent] and [points] and this badge prints whichever
  /// arrived. Callers that pass no [points] behave exactly as they did.
  final Metric? points;

  /// Whether the movement is good news, as the server read it off the metric registry.
  ///
  /// Preferred over [inverted] wherever the payload carries it. This badge used to be told by
  /// each caller, and `ranking.dart` named two metric ids where the registry declares seven.
  final bool? favourable;

  /// Nobody said which way is better: the movement is told and not judged.
  final bool unjudged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    // Whichever channel the server filled. A percentage metric's movement is in points, and
    // reading `percent` alone would print "not available" over a real ten-point rise.
    final inPoints = !percent.isAvailable && (points?.isAvailable ?? false);
    final figure = inPoints ? points! : percent;

    if (!figure.isAvailable) {
      return Text(
        strings('metric.unavailable'),
        style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
      );
    }

    final decimal = figure.decimal!;
    final moved = direction ?? figure.direction ?? (decimal.negative ? 'down' : 'up');
    final good = switch (moved) {
      // Lines that may be costs beside sales: the figure can have moved because they were read again.
      _ when unjudged || figure.mayHoldCosts => null,
      // The server's verdict where there is one: it was read off the metric registry, which is
      // the only register that knows, and it ends the drift between the two clients' own lists.
      _ when favourable != null && moved != 'flat' => favourable,
      'up' => !inverted,
      'down' => inverted,
      _ => null,
    };
    final tone = switch (good) {
      true => PremierColors.of(context).positive,
      false => PremierColors.of(context).negative,
      null => colors.muted,
    };
    final glyph = switch (moved) {
      'up' => '▲',
      'down' => '▼',
      _ => '•',
    };

    // One run, laid out left to right, in Arabic as in English. Built as a row of separate
    // children the arrow, the sign, the digits and the per-cent sign are four neighbours
    // the bidirectional algorithm is free to rearrange, and in Arabic it does: "▼ −19.07%"
    // comes out as "▼ %−19.07", which reads as a different number.
    final change = Text.rich(
      TextSpan(
        children: [
          TextSpan(
            text: '$glyph ',
            style: TextStyle(color: tone, fontSize: compact ? 9 : 10),
          ),
          // The unit rides inside the same left-to-right run as the digits, for the reason above:
          // split into neighbours, the bidirectional algorithm reorders them in Arabic and the
          // figure reads as a different number. Points take the same two decimals as the
          // percentage beside them and as the figures they are the difference of, so a reader who
          // subtracts the two margins on screen gets the number on the badge.
          TextSpan(
            text: said != null
                ? isolated(said!)
                : inPoints
                ? '${const MoneyFormat().format(decimal, decimals: 2, signed: true)} ${strings('metric.pointsUnit')}'
                : '${const MoneyFormat().format(decimal, decimals: 2, signed: true)}%',
          ),
        ],
      ),
      style: Theme.of(context).textTheme.bodySmall?.copyWith(
        color: tone,
        fontWeight: FontWeight.w700,
        fontSize: compact ? 11.5 : 12.5,
        fontFeatures: const [FontFeature.tabularFigures()],
      ),
      textDirection: TextDirection.ltr,
    );

    if (!figure.isEstimate || SupposedFigures.areOver(context)) return change;

    // A change worked out from an estimate is one, and says so like any other figure.
    return Wrap(
      spacing: 6,
      runSpacing: 4,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [change, StatusChip(strings('metric.estimate'))],
    );
  }
}

/// A short, coloured label: a state, a bucket, a count.
class StatusChip extends StatelessWidget {
  const StatusChip(this.label, {super.key, this.tone});

  final String label;
  final Color? tone;

  @override
  Widget build(BuildContext context) {
    final color = tone ?? PremierColors.of(context).muted;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        // Faint enough that every tone can be read on it at 4.5:1, and laid over a card, so that it
        // is read so on a tinted row too.
        color: Color.alphaBlend(
          color.withValues(alpha: 0.05),
          Theme.of(context).colorScheme.surfaceContainer,
        ),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: color.withValues(alpha: 0.3)),
      ),
      child: Text(
        label,
        style: TextStyle(color: color, fontSize: 11.5, fontWeight: FontWeight.w700),
      ),
    );
  }
}

/// A titled block. Every section of every screen is one of these, so the rhythm of the page
/// is the same everywhere.
/// Two things at opposite ends of a line — a figure and its label, a figure and a date, a
/// heading and a chip — which become two lines as soon as they stop fitting on one.
///
/// This exists because the obvious shape is wrong. `Row(children: [money, Spacer(), date])`
/// and `Row(children: [Expanded(label), money])` both clip the moment a Kuwaiti dinar meets a
/// turned-up text size, and a clipped figure is not a smaller figure: it is a different one.
/// A `Wrap` gives the second thing its own line instead, which costs a few pixels of height
/// and never costs a digit.
///
/// `test/handset_layout_test.dart` is what keeps this honest: it lays every screen out at
/// 390×844 in both languages, both themes and at 1.5× text, where an overflow is a thrown
/// exception rather than a quietly cut-off number.
class FigureRow extends StatelessWidget {
  const FigureRow({super.key, required this.start, required this.end, this.spacing = 12});

  /// The thing at the start of the line — usually the figure, since that is what is read.
  final Widget start;

  /// The thing at the end: a date, a chip, a second figure.
  final Widget end;

  final double spacing;

  @override
  Widget build(BuildContext context) => Wrap(
    alignment: WrapAlignment.spaceBetween,
    crossAxisAlignment: WrapCrossAlignment.center,
    spacing: spacing,
    runSpacing: 2,
    children: [start, end],
  );
}

class SectionCard extends StatelessWidget {
  const SectionCard({
    super.key,
    required this.child,
    this.title,
    this.subtitle,
    this.trailing,
    this.metrics = const [],
    this.padding = const EdgeInsets.all(16),
  });

  final Widget child;
  final String? title;
  final String? subtitle;
  final Widget? trailing;

  /// The dictionary keys of the figures in this card, in the order they are shown.
  ///
  /// Naming them puts a ⓘ in the heading that opens each one's entry from the server's own
  /// catalogue — the web's `MetricNotes`, which sits under every finance section there. It is
  /// for a card whose figures are rows or a chart rather than tiles; a card of [MetricTile]s
  /// names the key on each tile instead, so the marker sits beside the figure it explains.
  /// Keys the reader may not see carry no entry and are dropped; with none left there is no
  /// marker. See `metric_hint.dart`.
  final List<String> metrics;

  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    return Card(
      child: Padding(
        padding: padding,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (title != null) ...[
              Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(title!, style: Theme.of(context).textTheme.titleMedium),
                        if (subtitle != null)
                          Padding(
                            padding: const EdgeInsets.only(top: 2),
                            child: Text(
                              subtitle!,
                              style: Theme.of(context).textTheme.bodySmall
                                  ?.copyWith(color: colors.subtle),
                            ),
                          ),
                      ],
                    ),
                  ),
                  if (metrics.isNotEmpty) MetricHintGroup(metrics: metrics),
                  ?trailing,
                ],
              ),
              const SizedBox(height: 14),
            ],
            child,
          ],
        ),
      ),
    );
  }
}

/// A bar that fills to a percentage, clamped so 118% does not overflow its track.
class ProgressBar extends StatelessWidget {
  const ProgressBar({
    super.key,
    required this.percent,
    this.tone,
    this.height = 8,
    this.showsTheWhole = false,
  });

  final double percent;
  final Color? tone;
  final double height;

  /// An edge that can be seen around all of it, where how much is still to come is part of what it says.
  final bool showsTheWhole;

  @override
  Widget build(BuildContext context) {
    final color = tone ?? PremierColors.of(context).brand;
    return ClipRRect(
      borderRadius: BorderRadius.circular(999),
      child: Stack(
        children: [
          Container(height: height, color: color.withValues(alpha: 0.16)),
          FractionallySizedBox(
            widthFactor: (percent / 100).clamp(0.0, 1.0),
            child: Container(height: height, color: color),
          ),
          if (showsTheWhole)
            Container(
              height: height,
              decoration: BoxDecoration(
                border: Border.all(color: PremierColors.of(context).subtle),
                borderRadius: BorderRadius.circular(999),
              ),
            ),
        ],
      ),
    );
  }
}
