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

import '../../../../core/api_client.dart' show refusalIn;
import '../../../../l10n/strings.dart';
import '../../../../theme/app_theme.dart';
import '../../legal/act_sheet.dart' show RefusalNote, refusalsOf;
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;

class FootActs extends ValueNotifier<List<PageAct>> {
  FootActs() : super(const []);

  /// What the record waits for stands on the page itself, so none of these speaks for it.
  bool _isQuiet = false;

  /// What the first of them brings about, in one line over it.
  String? _says;

  /// The page is there for the first of them alone.
  bool _isMain = false;

  bool _isGone = false;

  void _say(List<PageAct> acts, {bool isQuiet = false, String? says, bool isMain = false}) {
    _isQuiet = isQuiet;
    _says = says;
    _isMain = isMain;
    if (!_isGone && !(acts.isEmpty && value.isEmpty)) value = acts;
  }

  @override
  void dispose() {
    _isGone = true;
    super.dispose();
  }
}

class SaysItsActs extends StatefulWidget {
  const SaysItsActs(
    this.foot, {
    super.key,
    required this.acts,
    required this.child,
    this.isQuiet = false,
    this.says,
    this.isMain = false,
  });

  final FootActs foot;

  /// What the first act brings about: whose the work becomes, and by when.
  final String? says;

  /// The page is there for the first of them alone, as a form is for being sent: it takes the whole line.
  final bool isMain;

  /// The one the record waits for comes first.
  final List<PageAct> acts;

  /// The record is answered in its own place on the page: then all of these stand behind the one word.
  final bool isQuiet;
  final Widget child;

  @override
  State<SaysItsActs> createState() => _SaysItsActsState();
}

class _SaysItsActsState extends State<SaysItsActs> {
  /// Why the last act was not done. The bar says it, unless the record as it stands now offers no act.
  List<String> _refused = const [];

  Future<T> _told<T>(Future<T> Function() act) async {
    if (mounted && _refused.isNotEmpty) setState(() => _refused = const []);
    try {
      return await act();
    } catch (thrown) {
      final cause = refusalIn(thrown);
      if (cause != null && mounted) {
        setState(() => _refused = refusalsOf(Strings.of(context), cause));
      }
      rethrow;
    }
  }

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
    if (mounted) {
      widget.foot._say(
        [for (final act in widget.acts) _fromHere(act)],
        isQuiet: widget.isQuiet,
        says: widget.says,
        isMain: widget.isMain,
      );
    }
  });

  /// An act reads the page again when it is done, and the page is around the record and not around the bar.
  PageAct _fromHere(PageAct act) {
    BuildContext here(BuildContext bar) => mounted ? context : bar;

    return switch (act) {
      PageAct(:final form?) => PageAct.asking(act.label, (bar) => _told(() => form(here(bar)))),
      PageAct(:final press?, changes: true) => PageAct(
        act.label,
        (bar) => _told(() => press(here(bar))),
      ),
      PageAct(:final press) => PageAct.taking(act.label, (bar) => _told(() => press!(here(bar)))),
    };
  }

  @override
  Widget build(BuildContext context) => Column(
    mainAxisSize: MainAxisSize.min,
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [if (_refused.isNotEmpty && widget.acts.isEmpty) RefusalNote(_refused), widget.child],
  );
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
                  spacing: Space.two,
                  children: [
                    if (foot._says case final says?)
                      Text(
                        says,
                        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                      ),
                    foot._isQuiet
                        ? ActBar(others: acts)
                        : ActBar(first: acts.first, others: acts.sublist(1), isEven: foot._isMain),
                  ],
                ),
              ),
            ),
          ),
  );
}
