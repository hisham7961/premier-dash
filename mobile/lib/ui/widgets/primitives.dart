/// The small pieces every screen is built from.
library;

import 'package:intl/intl.dart' show Bidi;
import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../theme/app_theme.dart';

/// Which way a name coming out of Odoo should be laid out, read from the name itself.
///
/// A Latin company name inside an Arabic screen otherwise has its trailing punctuation
/// moved to the other end: "AlNahda Trading Co." is drawn as ".AlNahda Trading Co", and an
/// Arabic name inside an English screen suffers the mirror of it. Partner names, product
/// names and document references all come from the business's own data, in whichever
/// language it was typed, so none of them can take their direction from the interface.
TextDirection directionOf(String text) =>
    Bidi.detectRtlDirectionality(text) ? TextDirection.rtl : TextDirection.ltr;

/// A name laid out in its own direction, but aligned with the column it sits in.
///
/// `directionOf` on a `Text` fixes the glyph order and keeps "AlNahda Trading Co." from
/// losing its full stop to the other end — but it also hands the paragraph its own
/// alignment, so one Arabic name in a list of Latin ones jumps to the far side and the
/// column turns ragged. Wrapping the string in a first-strong isolate gets the first
/// without the second: the run is shaped by its own direction, and the line is still laid
/// out, and aligned, by the direction of the screen.
String isolated(String text) => '\u2068$text\u2069';

/// A figure, written so it cannot be mistaken for something else.
///
/// Always left-to-right and always isolated from the text around it. Without the isolation
/// an Arabic line moves a leading sign to the far end of the run, so "−4.55%" lays out as
/// "4.55%−" and reads as a gain followed by a dash. Tabular digits so a column of figures
/// does not shuffle sideways between refreshes.
class MoneyText extends StatelessWidget {
  const MoneyText(
    this.value, {
    super.key,
    this.currency,
    this.decimals,
    this.style,
    this.signed = false,
    this.compact = false,
  });

  final Object? value;
  final String? currency;
  final int? decimals;
  final TextStyle? style;
  final bool signed;
  final bool compact;

  static const MoneyFormat _format = MoneyFormat();

  @override
  Widget build(BuildContext context) {
    final decimal = Decimal.tryParse(value);
    final text = decimal == null
        ? '—'
        : compact
        ? _format.compact(decimal)
        : _format.format(decimal, decimals: decimals, signed: signed);

    final body = Text(
      currency == null ? text : '$currency $text',
      style: (style ?? Theme.of(context).textTheme.bodyLarge)?.copyWith(
        fontFeatures: const [FontFeature.tabularFigures()],
      ),
      textDirection: TextDirection.ltr,
    );

    return Directionality(textDirection: TextDirection.ltr, child: body);
  }
}

/// The change beside a figure: a percentage, a direction and a colour that agree with each
/// other. The arrow is not decoration — it is the direction the backend reported, so a
/// reader who cannot tell the colours apart still gets the message.
class ChangeBadge extends StatelessWidget {
  const ChangeBadge(this.percent, {super.key, this.compact = false});

  final Metric percent;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    if (!percent.isAvailable) {
      return Text(
        strings('metric.unavailable'),
        style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
      );
    }

    final decimal = percent.decimal!;
    final direction = percent.direction ?? (decimal.negative ? 'down' : 'up');
    final tone = switch (direction) {
      'up' => Tone.positive,
      'down' => Tone.negative,
      _ => colors.muted,
    };
    final glyph = switch (direction) {
      'up' => '▲',
      'down' => '▼',
      _ => '•',
    };

    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        MoneyText(
          decimal,
          decimals: 2,
          signed: true,
          style: Theme.of(context).textTheme.bodySmall
              ?.copyWith(color: tone, fontWeight: FontWeight.w700, fontSize: compact ? 11.5 : 12.5),
        ),
        Text(
          '%',
          style: Theme.of(context).textTheme.bodySmall
              ?.copyWith(color: tone, fontWeight: FontWeight.w700),
        ),
        const SizedBox(width: 3),
        Text(
          glyph,
          style: TextStyle(color: tone, fontSize: compact ? 9 : 10),
        ),
      ],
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
        color: color.withValues(alpha: 0.12),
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
class SectionCard extends StatelessWidget {
  const SectionCard({
    super.key,
    required this.child,
    this.title,
    this.subtitle,
    this.trailing,
    this.padding = const EdgeInsets.all(16),
  });

  final Widget child;
  final String? title;
  final String? subtitle;
  final Widget? trailing;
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
  const ProgressBar({super.key, required this.percent, this.tone, this.height = 8});

  final double percent;
  final Color? tone;
  final double height;

  @override
  Widget build(BuildContext context) {
    final color = tone ?? Tone.brand;
    return ClipRRect(
      borderRadius: BorderRadius.circular(999),
      child: Stack(
        children: [
          Container(height: height, color: color.withValues(alpha: 0.16)),
          FractionallySizedBox(
            widthFactor: (percent / 100).clamp(0.0, 1.0),
            child: Container(height: height, color: color),
          ),
        ],
      ),
    );
  }
}
