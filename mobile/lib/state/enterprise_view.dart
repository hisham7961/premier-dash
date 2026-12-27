import '../data/workforce/last_answers.dart';
import 'strategy_view.dart';

/// What the connectivity center is looking at, what its pages were told last, and which page of each area was read
/// last. Dropped as a whole when the reader changes.
class EnterpriseView extends StrategyView {
  EnterpriseView(super.entities, super.reading);

  /// For a phone that is out of reach.
  final lastAnswers = LastAnswers();

  /// The key of a page by the key of its area.
  final lastRead = <String, String>{};

  @override
  void reset() {
    lastAnswers.forget();
    lastRead.clear();
    super.reset();
  }
}
