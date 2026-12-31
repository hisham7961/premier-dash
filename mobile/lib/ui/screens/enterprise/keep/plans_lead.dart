/// What leads the plans of a company: how soon work goes on by each of them, and the one that wants somebody next.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../links/match_parts.dart' show saidBy;
import 'back_in_time.dart';
import 'keep_parts.dart';

bool isDuePlan(Json one) => one['is_due'] == true || one['state'] == 'due';

/// The plan that wants somebody next: one that is due, one that waits, a draft, and then one that nobody tried.
Json? nextOf(List<Json> plans) {
  for (final wants in <bool Function(Json)>[
    isDuePlan,
    (one) => one['waits'] == true,
    (one) => one['has_draft'] == true,
    (one) => one['is_tried'] != true,
  ]) {
    if (plans.where(wants).firstOrNull case final found?) return found;
  }

  return null;
}

class HowSoon extends StatefulWidget {
  const HowSoon(this.plans, {super.key, this.grip});

  final List<Promise> plans;
  final Cuts? grip;

  @override
  State<HowSoon> createState() => _HowSoonState();
}

class _HowSoonState extends State<HowSoon> {
  /// So many stand on the drawing at first: those that are latest against what can be borne.
  static const _few = 4;
  bool _isWhole = false;

  static double _late(Promise one) => (one.bears ?? 0) > 0 ? one.back / one.bears! : 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final timed = [...widget.plans]..sort((a, b) => _late(b).compareTo(_late(a)));
    final shown = _isWhole ? timed : [...timed.take(_few)];

    return Tile(
      title: keepSay(strings, 'howSoon'),
      rank: Rank.lead,
      grip: widget.grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (timed.isEmpty)
              ProseText(keepSay(strings, 'noBackYet'), style: FigureSize.head.words(context))
            else ...[
              Text(span(strings, timed.first.back), style: FigureSize.lead.words(context)),
              BackInTime(shown),
            ],
            AboveGrip(
              widget.grip,
              child: timed.isEmpty
                  ? null
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: Space.two,
                      children: [
                        BackInTimeKey(shown),
                        if (timed.length > _few)
                          WordLink.folds(
                            strings('legal.inbox.showAll'),
                            isOpen: _isWhole,
                            onPressed: () => setState(() => _isWhole = !_isWhole),
                          ),
                      ],
                    ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The plan that wants somebody, what it wants, and the way there.
class WantedPlan extends StatelessWidget {
  const WantedPlan(
    this.one, {
    super.key,
    required this.mayKeep,
    required this.open,
    required this.approvals,
    this.grip,
  });

  final Json one;
  final bool mayKeep;
  final VoidCallback? open;
  final VoidCallback? approvals;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => keepSay(strings, key);
    final isDue = isDuePlan(one);
    final isAsked = one['waits'] == true && !isDue;
    final isOurs = isAsked ? approvals != null : mayKeep && open != null;

    return Tile(
      rank: isOurs ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(saidBy(strings, one['state_title']) ?? '')),
            ProseText(isolated('${one['name']}'), style: FigureSize.head.words(context)),
            ProseText(
              t(
                isDue
                    ? 'dueMeans'
                    : isAsked
                    ? 'waits'
                    : one['has_draft'] == true
                    ? 'hasDraft'
                    : 'neverTriedMeans',
              ),
            ),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                if (isAsked && approvals != null)
                  Act(
                    strings('legal.shared.openApprovals'),
                    kind: ActKind.main,
                    onPressed: approvals,
                  ),
                if (open != null)
                  Act(
                    t('openPlan'),
                    kind: isOurs && !isAsked ? ActKind.main : ActKind.usual,
                    onPressed: open,
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
