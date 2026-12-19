/// Where each bar of a bridge stands — V3 §45.
///
/// A waterfall says one thing a column of figures cannot: that the parts account for the
/// whole. Getting that wrong is worse than drawing nothing, so the walk is kept here, apart
/// from any widget, and tested on its own.
///
/// Three rules, and each exists because the obvious implementation breaks a real bridge:
///
///  - A total (`sign` 0) stands on nought and RESETS the running figure. Without the reset a
///    closing total drawn after an opening total would float at twice the book's worth.
///  - A rise stands on the figure before it; a fall stands on the figure after it. Both
///    therefore span the move itself, and a fall hangs down from where the line was.
///  - A step whose amount is missing gets no geometry at all and the running figure carries
///    on unchanged. A missing move drawn as nought is an assertion that nothing moved, which
///    is exactly the lie this platform refuses elsewhere.
///
/// The figures here are doubles, and only because a bar has a length. Every label beside a
/// bar is still painted from the decimal string the server sent — see `core/money.dart` for
/// why that distinction is not pedantry.
library;

/// One row of a bridge before it is walked: what it is, how much, and which way it moves.
typedef BridgeStep = ({String key, double? amount, int sign});

/// The same row with its bar placed: `base` is where the bar starts, `span` how long it is,
/// and `from`/`to` the two ends, in the figures' own units.
typedef WalkedStep = ({
  String key,
  double? amount,
  int sign,
  double? base,
  double? span,
  double? from,
  double? to,
});

/// Places every bar of a bridge, left to right.
List<WalkedStep> walk(List<BridgeStep> steps) {
  final walked = <WalkedStep>[];
  var running = 0.0;

  for (final step in steps) {
    final amount = step.amount;

    if (amount == null) {
      walked.add((
        key: step.key,
        amount: null,
        sign: step.sign,
        base: null,
        span: null,
        from: null,
        to: null,
      ));
      continue;
    }

    // Magnitude only. A server that signs its own falls would otherwise flip the bar, and a
    // bridge drawn upside down still looks like a bridge.
    final size = amount.abs();

    if (step.sign == 0) {
      walked.add((key: step.key, amount: amount, sign: 0, base: 0, span: size, from: 0, to: size));
      running = size;
      continue;
    }

    final before = running;
    final after = step.sign > 0 ? running + size : running - size;
    final base = step.sign > 0 ? before : after;

    walked.add((
      key: step.key,
      amount: amount,
      sign: step.sign,
      base: base,
      span: size,
      from: before,
      to: after,
    ));

    running = after;
  }

  return walked;
}

/// Whether the walked parts land on the published total.
///
/// The server already checks the identity and publishes `reconciles`; this is the drawing's
/// own check, so a bridge whose bars do not meet its closing bar can say so instead of
/// quietly misleading. The tolerance is a tenth of a fils: smaller than any currency this
/// platform carries, large enough to absorb the one double conversion above.
bool reconciles(List<WalkedStep> walked, {double tolerance = 0.0001}) {
  if (walked.isEmpty) return true;

  final closing = walked.last;
  if (closing.sign != 0 || closing.to == null) return true;

  // Everything before the closing total, run again from the opening one.
  var running = 0.0;
  for (final step in walked.take(walked.length - 1)) {
    if (step.amount == null) return false;
    final size = step.amount!.abs();
    running = step.sign == 0 ? size : (step.sign > 0 ? running + size : running - size);
  }

  return (running - closing.to!).abs() <= tolerance;
}
