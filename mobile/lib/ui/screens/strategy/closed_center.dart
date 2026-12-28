/// Why no page of the center stands here: it is off, it is off for this company, the reader holds only
/// some of its books, none is theirs, or a page of several companies waits for somebody to name them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/legal_links.dart';
import 'several_companies.dart';

enum _Why { off, offFor, part, notPermitted, none, refused, choose }

/// Where a center is turned on, and what it says otherwise than the strategic one, by the key that is
/// replaced.
class ClosedWords {
  const ClosedWords({this.settings = '/strategy/settings', this.own = const {}});

  final String settings;
  final Map<String, String> own;
}

class ClosedCenter extends StatelessWidget {
  const ClosedCenter.off({
    super.key,
    required AuthController this.auth,
    required FiltersController this.filters,
    this.words = const ClosedWords(),
    this.turns = true,
  }) : _why = _Why.off,
       company = null;

  const ClosedCenter.offFor(
    Map<String, dynamic> this.company, {
    super.key,
    required AuthController this.auth,
    required FiltersController this.filters,
    this.words = const ClosedWords(),
    this.turns = true,
  }) : _why = _Why.offFor;

  const ClosedCenter.part(Map<String, dynamic> this.company, {super.key})
    : _why = _Why.part,
      turns = false,
      words = const ClosedWords(),
      auth = null,
      filters = null;

  /// The right to view it is not theirs for this company. Only a center with words of its own for it asks.
  const ClosedCenter.notPermitted(
    Map<String, dynamic> this.company, {
    super.key,
    required this.words,
  }) : _why = _Why.notPermitted,
       turns = false,
       auth = null,
       filters = null;

  const ClosedCenter.none({super.key})
    : _why = _Why.none,
      turns = false,
      words = const ClosedWords(),
      company = null,
      auth = null,
      filters = null;

  /// The company a link named is not open to this reader, or never was.
  const ClosedCenter.refused({super.key})
    : _why = _Why.refused,
      turns = false,
      words = const ClosedWords(),
      company = null,
      auth = null,
      filters = null;

  const ClosedCenter.choose({
    super.key,
    required AuthController this.auth,
    required FiltersController this.filters,
  }) : _why = _Why.choose,
       turns = false,
       words = const ClosedWords(),
       company = null;

  final _Why _why;
  final ClosedWords words;

  /// Whether this reader may turn it, where the center says so. Otherwise whoever can open the settings may.
  final bool turns;
  final Map<String, dynamic>? company;
  final AuthController? auth;
  final FiltersController? filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings(words.own[key] ?? 'strategy.web.$key', args);
    final called = switch (company) {
      final row? => {'company': isolated(legalEntityName(strings, row))},
      null => null,
    };
    final toSettings = switch ((auth, filters)) {
      (final auth?, final filters?) when turns => legalLink(
        context,
        words.settings,
        auth: auth,
        filters: filters,
      ),
      _ => null,
    };

    final (state, title, body) = switch (_why) {
      _Why.off => (LoadState.off, t('closed.offTitle'), t('closed.offBody')),
      _Why.offFor => (
        LoadState.off,
        t('closed.offForOneTitle', called),
        t(toSettings == null ? 'closed.offForOneAskBody' : 'closed.offForOneBody'),
      ),
      _Why.part => (LoadState.forbidden, t('closed.partTitle', called), t('closed.partBody')),
      _Why.notPermitted => (
        LoadState.forbidden,
        t('closed.notPermittedTitle', called),
        t('closed.notPermittedBody'),
      ),
      _Why.none => (LoadState.empty, t('closed.noneTitle'), t('closed.noneBody')),
      _Why.refused => (
        LoadState.forbidden,
        strings('strategy.phone.refusedTitle'),
        strings('strategy.phone.refusedBody'),
      ),
      _Why.choose => (LoadState.empty, t('several.chooseTitle'), t('several.chooseBody')),
    };

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 28),
      child: Column(
        spacing: 16,
        children: [
          StateBlock(state: state, title: title, body: body),
          if (toSettings case final open?)
            OutlinedButton(onPressed: open, child: Text(t('closed.toSettings'))),
          if (_why == _Why.choose && mayCompare(auth!))
            FilledButton(
              onPressed: () => chooseSeveral(context, filters!.strategy),
              child: Text(t('several.choose')),
            ),
        ],
      ),
    );
  }
}
