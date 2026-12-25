/// The acts of a record in reach of the thumb: the one it waits for, and the rest behind one word, under
/// the page while it is read.
///
/// What may be done stands in the answer about the record, which a region of the page reads. The region
/// says it by [SaysItsActs], and the page draws it by [FootBar]:
///
/// ```dart
/// late final _foot = FootActs();                       // disposed with the page
/// WorkforcePage(…, foot: FootBar(_foot), regions: (context, office) => [
///   RecordSection(load: …, builder: (context, one) =>
///       SaysItsActs(_foot, acts: _acts(one), child: …)),
/// ]);
/// ```
library;

import 'package:material_ui/material_ui.dart';

import '../../legal/compliance_pieces.dart' show ActBar, PageAct;

class FootActs extends ValueNotifier<List<PageAct>> {
  FootActs() : super(const []);

  bool _isGone = false;

  void _say(List<PageAct> acts) {
    if (!_isGone && !(acts.isEmpty && value.isEmpty)) value = acts;
  }

  @override
  void dispose() {
    _isGone = true;
    super.dispose();
  }
}

class SaysItsActs extends StatefulWidget {
  const SaysItsActs(this.foot, {super.key, required this.acts, required this.child});

  final FootActs foot;

  /// The one the record waits for comes first.
  final List<PageAct> acts;
  final Widget child;

  @override
  State<SaysItsActs> createState() => _SaysItsActsState();
}

class _SaysItsActsState extends State<SaysItsActs> {
  @override
  void initState() {
    super.initState();
    _say();
  }

  @override
  void didUpdateWidget(SaysItsActs old) {
    super.didUpdateWidget(old);
    _say();
  }

  /// Nothing of a record is offered once it is no longer on the page.
  @override
  void dispose() {
    final foot = widget.foot;
    WidgetsBinding.instance.addPostFrameCallback((_) => foot._say(const []));
    super.dispose();
  }

  void _say() => WidgetsBinding.instance.addPostFrameCallback((_) {
    if (mounted) widget.foot._say([for (final act in widget.acts) _fromHere(act)]);
  });

  /// An act reads the page again when it is done, and the page is around the record and not around the bar.
  PageAct _fromHere(PageAct act) {
    BuildContext here(BuildContext bar) => mounted ? context : bar;

    return switch (act) {
      PageAct(:final form?) => PageAct.asking(act.label, (bar) => form(here(bar))),
      PageAct(:final press?, changes: true) => PageAct(act.label, (bar) => press(here(bar))),
      PageAct(:final press) => PageAct.taking(act.label, (bar) => press!(here(bar))),
    };
  }

  @override
  Widget build(BuildContext context) => widget.child;
}

class FootBar extends StatelessWidget {
  const FootBar(this.foot, {super.key});

  final FootActs foot;

  @override
  Widget build(BuildContext context) => ValueListenableBuilder(
    valueListenable: foot,
    builder: (context, acts, _) => acts.isEmpty
        ? const SizedBox.shrink()
        : Material(
            color: Theme.of(context).colorScheme.surface,
            child: DecoratedBox(
              decoration: BoxDecoration(
                border: Border(top: BorderSide(color: Theme.of(context).dividerColor)),
              ),
              child: SafeArea(
                top: false,
                minimum: const EdgeInsets.fromLTRB(16, 8, 16, 8),
                // As high as its buttons, and no higher: a bar takes all the room it is given.
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [ActBar(first: acts.first, others: acts.sublist(1))],
                ),
              ),
            ),
          ),
  );
}
