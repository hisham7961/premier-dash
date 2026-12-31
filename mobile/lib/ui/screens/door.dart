/// What stands at the door of the house: the letter written by its current, a word for whoever comes here every day, and the
/// one thing that is asked. On a phone what is asked rises from the foot, where the thumb is; in a wide window it stands beside
/// the letter. The same door as on the web (`components/frame/EntranceFrame.vue`).
library;

import 'package:flutter/services.dart' show SystemUiOverlayStyle;
import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';

/// Every page somebody meets before they are in, while one thing is asked of them.
class Door extends StatelessWidget {
  const Door({super.key, required this.asks, this.says, required this.child, this.foot = const []});

  /// What is asked, in two or three words.
  final String asks;

  /// What has to be known before it is answered.
  final String? says;

  /// The fields and the act.
  final Widget child;

  /// Quiet, at the foot of it: whose house this is, the languages.
  final List<Widget> foot;

  /// From here on what is asked stands beside the letter.
  static const double _wide = 780;

  @override
  Widget build(BuildContext context) {
    final isWide = MediaQuery.sizeOf(context).width >= _wide;

    return DoorGround(
      child: LayoutBuilder(
        builder: (context, room) => isWide ? _beside(context, room) : _beneath(context, room),
      ),
    );
  }

  /// The letter over what is asked. What is asked is never cut: the letter gives way to it, and to the keyboard.
  Widget _beneath(BuildContext context, BoxConstraints room) => SingleChildScrollView(
    reverse: true,
    physics: const ClampingScrollPhysics(),
    child: ConstrainedBox(
      constraints: BoxConstraints(minHeight: room.maxHeight),
      child: IntrinsicHeight(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(
              child: Stack(
                clipBehavior: Clip.none,
                children: [
                  // It runs on under what is asked.
                  Positioned.fill(
                    bottom: -_under,
                    child: HouseCurrent(
                      beneath: EdgeInsetsDirectional.only(
                        // Larger words take more of the room over it.
                        top:
                            MediaQuery.viewPaddingOf(context).top * 0.6 +
                            (MediaQuery.textScalerOf(context).scale(1).clamp(1, 1.25) - 1) * 180,
                        bottom: _under,
                      ),
                    ),
                  ),
                  ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: 132),
                    child: const SafeArea(
                      bottom: false,
                      child: Padding(padding: EdgeInsets.all(Space.five), child: HouseWords()),
                    ),
                  ),
                ],
              ),
            ),
            _Asked(this, isRisen: true),
          ],
        ),
      ),
    ),
  );

  static const double _under = 96;

  Widget _beside(BuildContext context, BoxConstraints room) => Stack(
    children: [
      const Positioned.fill(
        child: HouseCurrent(aside: 0, beneath: EdgeInsetsDirectional.only(top: 72, end: 460)),
      ),
      const SafeArea(
        child: Padding(padding: EdgeInsets.all(Space.seven), child: HouseWords()),
      ),
      PositionedDirectional(
        end: 0,
        top: 0,
        bottom: 0,
        width: 460,
        child: SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(Space.five),
            child: LayoutBuilder(
              builder: (context, own) => SingleChildScrollView(
                child: ConstrainedBox(
                  constraints: BoxConstraints(minHeight: own.maxHeight),
                  child: IntrinsicHeight(child: _Asked(this, isRisen: false)),
                ),
              ),
            ),
          ),
        ),
      ),
    ],
  );
}

/// The ground of the door, over the whole window and under the clock of the phone.
class DoorGround extends StatelessWidget {
  const DoorGround({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => AnnotatedRegion<SystemUiOverlayStyle>(
    value: Theme.of(context).brightness == Brightness.dark
        ? SystemUiOverlayStyle.light
        : SystemUiOverlayStyle.dark,
    child: Scaffold(
      body: CenterLight(HouseCenter.overview, child: SizedBox.expand(child: child)),
    ),
  );
}

/// Whose house it is, a word for the hour, and the day.
class HouseWords extends StatelessWidget {
  const HouseWords({super.key});

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // The hour of whoever holds the phone, by its own clock.
    final now = DateTime.now();
    final isEarly = now.hour >= 4 && now.hour < 12;

    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.25,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(strings('app.name'), style: context.type.titleSmall),
          Text(
            strings(isEarly ? 'auth.morning' : 'auth.evening'),
            style: context.type.headlineSmall?.copyWith(height: 1.35),
          ),
          Text(
            Formats(strings.locale.languageCode).date(Formats.apiDate(now)),
            style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
          ),
        ],
      ),
    );
  }
}

/// The piece on which it is asked.
class _Asked extends StatelessWidget {
  const _Asked(this.door, {required this.isRisen});

  final Door door;

  /// It rises from the foot of the window, and has no lower corners.
  final bool isRisen;

  @override
  Widget build(BuildContext context) {
    const corner = Radius.circular(Corner.tile);

    return DecoratedBox(
      decoration: Skin.of(
        context,
        shape: RoundedRectangleBorder(
          borderRadius: isRisen
              ? const BorderRadius.vertical(top: corner)
              : const BorderRadius.all(corner),
        ),
      ),
      child: Padding(
        padding: EdgeInsets.fromLTRB(
          Space.five,
          Space.five,
          Space.five,
          Space.five + (isRisen ? MediaQuery.viewPaddingOf(context).bottom : 0),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          mainAxisAlignment: isRisen ? MainAxisAlignment.start : MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (!isRisen) const Spacer(),
            Semantics(header: true, child: Text(door.asks, style: context.type.headlineSmall)),
            if (door.says case final words?)
              Padding(
                padding: const EdgeInsets.only(top: Space.one),
                child: Text(
                  words,
                  style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                ),
              ),
            const SizedBox(height: Space.four),
            door.child,
            if (!isRisen) const Spacer(),
            if (door.foot.isNotEmpty) ...[
              const SizedBox(height: Space.five),
              DefaultTextStyle.merge(
                textAlign: TextAlign.center,
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                child: Column(spacing: Space.three, children: door.foot),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// What went wrong with all of what was sent, or what has to be known of it, over the fields. What is wrong with one of
/// them is said at that one.
class DoorSays extends StatelessWidget {
  const DoorSays(this.words, {super.key, this.isWrong = true});

  final String words;
  final bool isWrong;

  @override
  Widget build(BuildContext context) {
    final ink = isWrong ? context.shades.critical : context.shades.watch;

    return Semantics(
      container: true,
      liveRegion: true,
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: Color.alphaBlend(ink.withValues(alpha: 0.12), context.shades.tile),
          borderRadius: BorderRadius.circular(Corner.inner),
        ),
        child: Padding(
          padding: const EdgeInsets.all(Space.three),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.three,
            children: [
              Icon(isWrong ? Signs.alert : Signs.clock, size: 20, color: ink),
              Expanded(child: Text(words, style: context.type.bodyMedium)),
            ],
          ),
        ),
      ),
    );
  }
}

/// The languages of the house, each in its own words: whoever cannot read this page is here to say so.
class DoorLanguages extends StatelessWidget {
  const DoorLanguages({super.key, required this.auth, required this.settings});

  final AuthController auth;
  final SettingsController settings;

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    label: Strings.of(context)('settings.language'),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      spacing: Space.one,
      children: [
        for (final (language, name) in const [('ar', 'العربية'), ('en', 'English')])
          _language(
            context,
            language,
            name,
            isChosen: language == Strings.of(context).locale.languageCode,
          ),
      ],
    ),
  );

  Widget _language(BuildContext context, String language, String name, {required bool isChosen}) =>
      Semantics(
        inMutuallyExclusiveGroup: true,
        selected: isChosen,
        child: Act(
          name,
          kind: isChosen ? ActKind.usual : ActKind.plain,
          onPressed: () {
            // What the server says at the door is said in it as well.
            auth.setApiLocale(language);
            settings.setLocale(Locale(language));
          },
        ),
      );
}
