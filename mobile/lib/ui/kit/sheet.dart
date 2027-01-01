/// What comes up from the bottom of the page, and what says at its foot that something is done.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import '../widgets/office_time.dart' show OfficeTime;
import '../widgets/primitives.dart' show ProseText;
import 'act.dart';
import 'mark.dart' show bead;
import 'panes.dart' show Panes;
import 'rows.dart';
import 'signs.dart';
import 'tile.dart';
import 'touch.dart';

/// Opens a sheet over the page. It stops half way and high up and follows the finger between the two; a drag
/// below the first stop closes it.
///
/// With [fits] it is as high as what it holds and has no stops: a few choices, a question. [below] stands at its foot under
/// the thumb and over the keys, where a page has its acts: the field that looks through a long one.
Future<T?> openSheet<T>(
  BuildContext context, {
  required Widget Function(BuildContext context) builder,
  String? title,
  String? about,
  List<Widget> acts = const [],
  Widget? below,
  bool fits = false,
  double half = 0.56,
}) => showModalBottomSheet<T>(
  context: _pageOf(context),
  useRootNavigator: true,
  isScrollControlled: true,
  useSafeArea: true,
  builder: _onItsClock(context, (sheet) {
    if (fits) {
      return Ground(
        isSheet: true,
        child: SheetFrame(
          title: title,
          about: about,
          acts: acts,
          child: Builder(builder: builder),
        ),
      );
    }
    final head = _SheetHead(title: title, about: about);
    final foot = below == null && acts.isEmpty ? null : _SheetFoot([?below, ...acts]);

    return Ground(
      isSheet: true,
      child: AboveKeys(
        isSafe: false,
        child: DraggableScrollableSheet(
          expand: false,
          snap: true,
          initialChildSize: half,
          minChildSize: 0.36,
          maxChildSize: 0.96,
          snapSizes: [if (half < 0.96) half],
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
      ),
    );
  }),
);

/// A sheet as high as what it holds: its head, what it asks, and its acts at the foot, over the keys while they are up.
/// [openSheet] makes it; a sheet whose foot changes while it stands is built of it.
class SheetFrame extends StatelessWidget {
  const SheetFrame({
    super.key,
    this.title,
    this.about,
    this.acts = const [],
    this.isHeld = false,
    required this.child,
  });

  final String? title;
  final String? about;
  final List<Widget> acts;

  /// It is not drawn away with the finger, so it has no handle that says so.
  final bool isHeld;
  final Widget child;

  @override
  Widget build(BuildContext context) => AboveKeys(
    child: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _SheetHead(title: title, about: about, isHeld: isHeld),
        Flexible(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(18, 0, 18, Space.four),
            child: child,
          ),
        ),
        if (acts.isNotEmpty) _SheetFoot(acts),
      ],
    ),
  );
}

/// Keeps the foot of a sheet over the keyboard, and over the line of the system where there is none.
class AboveKeys extends StatelessWidget {
  const AboveKeys({super.key, required this.child, this.isSafe = true});

  final Widget child;

  /// Off where what is scrolled may run under the line of the system.
  final bool isSafe;

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
    child: isSafe ? SafeArea(top: false, child: child) : child,
  );
}

/// One of the choices of a sheet: its name, what tells it from another of that name, and bone where it is the
/// one that holds.
class ChoiceRow extends StatelessWidget {
  const ChoiceRow(
    this.name, {
    super.key,
    this.about,
    this.lead,
    this.isOfSeveral = false,
    required this.isChosen,
    required this.onTap,
    this.isRinged = false,
  });

  /// It carries an empty ring while it is not the one: on a page or in a form nothing else says that it can be chosen,
  /// where a sheet of choices says it by itself.
  final bool isRinged;

  final String name;
  final String? about;
  final Widget? lead;

  /// Several of them can hold: each has a ring that fills, so that it is seen before the first press. The ring alone
  /// says it, for ten that are chosen would be ten black pieces over the act they are chosen for.
  final bool isOfSeveral;
  final bool isChosen;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final isLit = isChosen && !isOfSeveral;

    return Semantics(
      container: true,
      button: true,
      selected: isOfSeveral ? null : isChosen,
      checked: isOfSeveral ? isChosen : null,
      child: Material(
        color: isLit ? shades.bone : const Color(0x00000000),
        borderRadius: BorderRadius.circular(Corner.inner + 2),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 48),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: 9),
              child: Row(
                spacing: Space.three,
                children: [
                  ?lead,
                  if (isOfSeveral)
                    Container(
                      width: 22,
                      height: 22,
                      decoration: bead(context, isChosen ? shades.bone : null, width: 1.5),
                      child: isChosen ? Icon(Signs.check, size: 14, color: shades.onBone) : null,
                    ),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        NameText(
                          name,
                          style: context.type.bodyLarge?.copyWith(
                            color: isLit
                                ? shades.onBone
                                : onTap == null
                                ? shades.text3
                                : null,
                          ),
                        ),
                        if (about case final words?)
                          ProseText(
                            words,
                            style: context.type.bodySmall?.copyWith(
                              color: isLit ? shades.onBone.withValues(alpha: 0.72) : null,
                            ),
                          ),
                      ],
                    ),
                  ),
                  if (isLit)
                    Icon(Signs.check, size: 20, color: shades.onBone)
                  else if (isRinged && !isChosen)
                    Container(
                      width: 20,
                      height: 20,
                      decoration: bead(
                        context,
                        null,
                        edge: onTap == null ? shades.edge : null,
                        width: 1.5,
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// One of several on the page itself, each with a line that tells it from the others.
class Choices<T> extends StatelessWidget {
  const Choices({super.key, required this.choices, required this.chosen, required this.onChoose});

  /// What can be chosen, its name, and a line about it.
  final List<(T, String, String?)> choices;
  final T? chosen;

  /// Null while nothing can be chosen.
  final ValueChanged<T>? onChoose;

  @override
  Widget build(BuildContext context) {
    final rows = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 2,
      children: [
        for (final (value, name, about) in choices)
          ChoiceRow(
            name,
            about: about,
            isChosen: value == chosen,
            isRinged: true,
            onTap: onChoose == null
                ? null
                : () {
                    Feel.choose();
                    onChoose!(value);
                  },
          ),
      ],
    );

    return Ground.isUnder(context)
        ? rows
        : Tile(padding: const EdgeInsets.all(Space.two), child: rows);
  }
}

class _SheetHead extends StatelessWidget {
  const _SheetHead({this.title, this.about, this.isHeld = false});

  final bool isHeld;

  final String? title;
  final String? about;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      SizedBox(
        height: Space.five,
        child: isHeld
            ? null
            : Center(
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
            // A sentence of the server in the title would push what the sheet is for out of its first window.
            style: title!.length > 60 ? context.type.titleMedium : context.type.titleLarge,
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

/// Asks for one day, in the clothes of the app. [title] is what the day is for and [act] what the button does with it: a
/// bare "OK" under a month says neither.
Future<DateTime?> pickDay(
  BuildContext context, {
  required DateTime opensOn,
  required DateTime first,
  required DateTime last,
  String? title,
  String? act,
}) {
  final strings = Strings.of(context);

  return showDatePicker(
    context: context,
    initialDate: opensOn,
    firstDate: first,
    lastDate: last,
    helpText: title ?? strings('kit.day.title'),
    confirmText: act ?? strings('kit.day.take'),
    cancelText: strings('app.cancel'),
    // The years of the system's calendar lie between two rules; room holds them apart here, as it does everywhere.
    builder: (context, calendar) => DividerTheme(
      data: const DividerThemeData(color: Color(0x00000000)),
      child: calendar!,
    ),
  );
}

/// Asks for the days from one to another, in the words of the app.
Future<DateTimeRange?> pickDays(
  BuildContext context, {
  required DateTime first,
  required DateTime last,
  DateTimeRange? held,
}) {
  final strings = Strings.of(context);

  return showDateRangePicker(
    context: context,
    firstDate: first,
    lastDate: last,
    initialDateRange: held,
    helpText: strings('kit.days.title'),
    saveText: strings('kit.days.take'),
    confirmText: strings('kit.days.take'),
    cancelText: strings('app.cancel'),
    fieldStartLabelText: strings('kit.days.from'),
    fieldEndLabelText: strings('kit.days.to'),
    errorFormatText: strings('kit.days.unread'),
    errorInvalidText: strings('kit.days.outside'),
    errorInvalidRangeText: strings('kit.days.turned'),
    builder: (context, calendar) => DividerTheme(
      data: const DividerThemeData(color: Color(0x00000000)),
      child: calendar!,
    ),
  );
}

/// Asks for an hour, in the words of the app. [title] is what it is the hour of. It is written with 24 hours everywhere, and so
/// it is asked for.
Future<TimeOfDay?> pickHour(BuildContext context, {required TimeOfDay opensOn, String? title}) {
  final strings = Strings.of(context);

  return showTimePicker(
    context: context,
    initialTime: opensOn,
    helpText: title ?? strings('kit.hour.title'),
    confirmText: strings('kit.hour.take'),
    cancelText: strings('app.cancel'),
    hourLabelText: strings('kit.hour.hour'),
    minuteLabelText: strings('kit.hour.minute'),
    errorInvalidText: strings('kit.hour.unread'),
    builder: (context, clock) => MediaQuery(
      data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true),
      child: clock!,
    ),
  );
}

/// Asks before something that nothing brings back: what it is, what goes with it, and the act by its own name. True
/// only where the act was pressed. It rises from where the thumb is, and closing it is no answer. Where the way back is
/// what most people want, it has a name of its own in [stay] and stands first.
Future<bool> askSure(
  BuildContext context, {
  required String title,
  required String act,
  String? body,
  String? stay,
  IconData? sign,
  bool harms = true,
}) async =>
    await openSheet<bool>(
      context,
      title: title,
      fits: true,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          if (body != null)
            ProseText(body, style: sheet.type.bodyMedium?.copyWith(color: sheet.shades.text2)),
          if (stay != null)
            Act(
              stay,
              kind: ActKind.main,
              isWide: true,
              onPressed: () => Navigator.of(sheet).pop(false),
            ),
          Act(
            act,
            kind: harms ? ActKind.usual : ActKind.main,
            harms: harms,
            sign: sign,
            isWide: true,
            onPressed: () => Navigator.of(sheet).pop(true),
          ),
          if (stay == null)
            Act(
              Strings.of(sheet)('app.cancel'),
              kind: ActKind.plain,
              isWide: true,
              onPressed: () => Navigator.of(sheet).pop(false),
            ),
        ],
      ),
    ) ??
    false;

/// Asks before something written is lost, in the words of the web: going on is the main way.
Future<bool> askToLeave(BuildContext context) {
  final strings = Strings.of(context);

  return askSure(
    context,
    title: strings('app.leaving.title'),
    body: strings('app.leaving.lost'),
    stay: strings('app.leaving.stay'),
    act: strings('app.leaving.go'),
  );
}

/// A sheet with a head of its own, from before [openSheet]. What stands on it knows its ground.
Future<T?> openBareSheet<T>({
  required BuildContext context,
  required WidgetBuilder builder,
  bool isScrollControlled = false,
  bool showDragHandle = false,
  bool useSafeArea = false,
  bool isDismissible = true,
  bool enableDrag = true,
}) => showModalBottomSheet<T>(
  context: _pageOf(context),
  useRootNavigator: true,
  isScrollControlled: isScrollControlled,
  showDragHandle: showDragHandle,
  useSafeArea: useSafeArea,
  isDismissible: isDismissible,
  enableDrag: enableDrag,
  builder: _onItsClock(
    context,
    (context) => Ground(isSheet: true, child: Builder(builder: builder)),
  ),
);

/// The ground of the app and not of the tile a sheet was opened from: over the black piece it is white in the
/// light theme like any other. A sheet lies over the whole window, the rail and the page beside it as well: what waits
/// for an answer leaves nothing next to it that could still be pressed.
BuildContext _pageOf(BuildContext context) => Navigator.of(context, rootNavigator: true).context;

/// The clock of an office goes along, whichever ground the sheet takes, and so do the pages beside each other: what a
/// sheet opens stands where the page it came from would have opened it.
WidgetBuilder _onItsClock(BuildContext context, WidgetBuilder builder) {
  final own = context.getInheritedWidgetOfExactType<OfficeTime>();
  final built = Panes.along(context, builder);

  return (sheet) => own == null ? built(sheet) : own.wrap(sheet, Builder(builder: built));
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
