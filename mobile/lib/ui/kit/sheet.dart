/// What comes up from the bottom of the page, and what says at its foot that something is done.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import 'act.dart';
import 'signs.dart';
import 'tile.dart';
import 'touch.dart';

/// Opens a sheet over the page. It stops half way and high up and follows the finger between the two; a drag
/// below the first stop closes it.
///
/// With [fits] it is as high as what it holds and has no stops: a few choices, a question.
Future<T?> openSheet<T>(
  BuildContext context, {
  required Widget Function(BuildContext context) builder,
  String? title,
  String? about,
  List<Widget> acts = const [],
  bool fits = false,
  double half = 0.56,
}) => showModalBottomSheet<T>(
  context: context,
  isScrollControlled: true,
  useSafeArea: true,
  builder: (sheet) {
    final head = _SheetHead(title: title, about: about);
    final foot = acts.isEmpty ? null : _SheetFoot(acts);
    if (fits) {
      return Ground(
        child: SafeArea(
          top: false,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              head,
              Flexible(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(18, 0, 18, Space.four),
                  child: Builder(builder: builder),
                ),
              ),
              ?foot,
            ],
          ),
        ),
      );
    }

    return Ground(
      child: DraggableScrollableSheet(
        expand: false,
        snap: true,
        initialChildSize: half,
        minChildSize: 0.36,
        maxChildSize: 0.96,
        snapSizes: [half],
        builder: (context, scroll) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(
              child: CustomScrollView(
                controller: scroll,
                slivers: [
                  PinnedHeaderSliver(
                    child: ColoredBox(color: context.shades.floating, child: head),
                  ),
                  SliverPadding(
                    padding: EdgeInsets.fromLTRB(
                      18,
                      0,
                      18,
                      Space.five + (foot == null ? MediaQuery.paddingOf(context).bottom : 0),
                    ),
                    sliver: SliverToBoxAdapter(child: Builder(builder: builder)),
                  ),
                ],
              ),
            ),
            ?foot,
          ],
        ),
      ),
    );
  },
);

class _SheetHead extends StatelessWidget {
  const _SheetHead({this.title, this.about});

  final String? title;
  final String? about;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      SizedBox(
        height: Space.five,
        child: Center(
          child: Container(
            width: 44,
            height: 5,
            decoration: BoxDecoration(
              color: context.shades.edge,
              borderRadius: BorderRadius.circular(Corner.pill),
            ),
          ),
        ),
      ),
      if (title != null)
        Padding(
          padding: const EdgeInsetsDirectional.fromSTEB(18, 2, 10, 10),
          child: Headline(
            title!,
            about: about,
            style: context.type.titleLarge,
            beside: RoundAct(
              Signs.close,
              says: Strings.of(context)('app.close'),
              ground: context.shades.up,
              onPressed: () => Navigator.of(context).maybePop(),
            ),
          ),
        ),
    ],
  );
}

/// The acts at the foot of a sheet or a page: the last one is the one it is for.
class _SheetFoot extends StatelessWidget {
  const _SheetFoot(this.acts);

  final List<Widget> acts;

  @override
  Widget build(BuildContext context) => SafeArea(
    top: false,
    child: Padding(
      padding: const EdgeInsets.fromLTRB(18, Space.three, 18, Space.four),
      child: Row(
        spacing: Space.two,
        children: [for (final act in acts) Expanded(child: act)],
      ),
    ),
  );
}

/// Says that something is done, at the foot of the page, and gives it back where it can be given back.
void toast(
  BuildContext context,
  String words, {
  VoidCallback? onUndo,
  bool isRefused = false,
  ScaffoldMessengerState? on,
}) {
  isRefused ? Feel.refuse() : Feel.confirm();
  (on ?? ScaffoldMessenger.of(context))
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Row(
          children: [
            Icon(isRefused ? Signs.alert : Signs.check, size: 18, color: context.shades.onBone),
            const SizedBox(width: Space.two + 2),
            Expanded(child: Text(words)),
          ],
        ),
        duration: Duration(seconds: onUndo == null ? 4 : 7),
        action: onUndo == null
            ? null
            : SnackBarAction(label: Strings.of(context)('kit.undo'), onPressed: onUndo),
      ),
    );
}
