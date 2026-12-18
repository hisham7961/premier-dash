/// Where each bar of a bridge stands.
///
/// A waterfall asserts that the parts account for the whole, so these tests are about the
/// three ways that assertion goes wrong: a total that floats because the running figure was
/// not reset, a fall drawn upside down because the server signed it, and a missing move drawn
/// as nought — which is the one that would be read as a fact.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/waterfall.dart';

List<BridgeStep> get _bridge => [
  (key: 'opening', amount: 48250.0, sign: 0),
  (key: 'new', amount: 6400.0, sign: 1),
  (key: 'expansion', amount: 2150.0, sign: 1),
  (key: 'contraction', amount: 1325.0, sign: -1),
  (key: 'churned', amount: 3900.0, sign: -1),
  (key: 'closing', amount: 51575.0, sign: 0),
];

void main() {
  group('walk', () {
    test('a total stands on nothing and resets the running figure', () {
      final walked = walk(_bridge);

      expect(walked.first.base, 0);
      expect(walked.first.span, 48250.0);
      // Without the reset the closing bar would be drawn at twice the book's worth.
      expect(walked.last.base, 0);
      expect(walked.last.to, 51575.0);
    });

    test('a rise stands on the figure before it', () {
      final walked = walk(_bridge);
      final added = walked[1];

      expect(added.from, 48250.0);
      expect(added.to, 54650.0);
      expect(added.base, 48250.0);
      expect(added.span, 6400.0);
    });

    test('a fall hangs down from where the line was', () {
      final walked = walk(_bridge);
      final lost = walked[3];

      expect(lost.from, 56800.0);
      expect(lost.to, 55475.0);
      // The bar starts at the lower end, so it spans the move rather than floating above it.
      expect(lost.base, 55475.0);
      expect(lost.span, 1325.0);
    });

    test('the parts land on the published closing figure', () {
      expect(reconciles(walk(_bridge)), isTrue);
    });

    test('a signed fall is still drawn as a fall', () {
      // A server that signs its own figures must not be able to flip a bar: the magnitude is
      // what is drawn, and the direction comes from the bridge's own definition.
      final signed = walk([
        (key: 'opening', amount: 1000.0, sign: 0),
        (key: 'churned', amount: -250.0, sign: -1),
        (key: 'closing', amount: 750.0, sign: 0),
      ]);

      expect(signed[1].span, 250.0);
      expect(signed[1].to, 750.0);
      expect(reconciles(signed), isTrue);
    });

    test('a missing move gets no bar and the running figure carries on', () {
      final walked = walk([
        (key: 'opening', amount: 1000.0, sign: 0),
        (key: 'new', amount: null, sign: 1),
        (key: 'churned', amount: 100.0, sign: -1),
        (key: 'closing', amount: 900.0, sign: 0),
      ]);

      // Nought here would be an assertion that nothing was added.
      expect(walked[1].base, isNull);
      expect(walked[1].span, isNull);
      expect(walked[1].from, isNull);
      // The step after it is placed from the figure before the gap, not from nowhere.
      expect(walked[2].from, 1000.0);
      expect(walked[2].to, 900.0);
    });

    test('a bridge with a hole in it does not claim to add up', () {
      final walked = walk([
        (key: 'opening', amount: 1000.0, sign: 0),
        (key: 'new', amount: null, sign: 1),
        (key: 'closing', amount: 1200.0, sign: 0),
      ]);

      expect(reconciles(walked), isFalse);
    });

    test('parts that do not meet the total say so', () {
      final walked = walk([
        (key: 'opening', amount: 1000.0, sign: 0),
        (key: 'new', amount: 100.0, sign: 1),
        (key: 'closing', amount: 1500.0, sign: 0),
      ]);

      expect(reconciles(walked), isFalse);
    });

    test('an empty bridge is not a broken one', () {
      expect(walk([]), isEmpty);
      expect(reconciles([]), isTrue);
    });
  });
}
