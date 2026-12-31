/// Shown when this build and the server no longer agree on the shape of an answer.
///
/// It is a dead end on purpose. There is nothing useful to show behind it: every figure would
/// be read out of a response this build does not understand, and a wrong figure presented
/// calmly is worse than no figure at all. The token is left in the Keychain, so an updated
/// build opens straight into the session that was already signed in.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/env.dart';
import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import 'door.dart';

class UpdateScreen extends StatelessWidget {
  const UpdateScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final error = auth.contractError;
    final appIsTooOld = error?.appIsTooOld ?? true;

    return Door(
      isCut: true,
      asks: strings(appIsTooOld ? 'update.appTitle' : 'update.serverTitle'),
      says: strings(appIsTooOld ? 'update.appBody' : 'update.serverBody'),
      foot: [Text('${strings('settings.server')}: \u2066${auth.serverBase ?? '—'}\u2069')],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          // Both numbers, so whoever is asked for help does not have to guess which side moved. Latin digits
          // either way: these are identifiers, not quantities.
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Expanded(child: _Side(strings('update.app'), Env.contract, isBehind: appIsTooOld)),
                Expanded(
                  child: _Side(
                    strings('update.server'),
                    _serverContract(error) ?? strings('update.notSaid'),
                    isBehind: !appIsTooOld,
                  ),
                ),
              ],
            ),
          ),
          // The only thing that can help: ask again, in case the server was the one mid-deploy. Nothing here
          // signs anyone out.
          Act(
            strings('app.retry'),
            sign: Signs.sync,
            kind: ActKind.main,
            isWide: true,
            onPressed: auth.retryAfterUpdate,
          ),
        ],
      ),
    );
  }

  /// The server's own number, as it reported it in the refusal.
  Object? _serverContract(ApiException? error) => error?.serverContract;
}

/// One of the two that no longer fit each other, with its number. The one that is behind is marked.
class _Side extends StatelessWidget {
  const _Side(this.name, this.number, {required this.isBehind});

  final String name;
  final Object number;
  final bool isBehind;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: DecoratedBox(
      decoration: BoxDecoration(
        color: context.shades.up,
        borderRadius: BorderRadius.circular(Corner.inner),
      ),
      child: Padding(
        padding: const EdgeInsets.all(Space.four),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(name, style: context.type.labelLarge?.copyWith(color: context.shades.text2)),
            Text(
              '$number',
              style: number is String && int.tryParse('$number') == null
                  ? context.type.titleMedium
                  : context.type.headlineMedium,
            ),
            const SizedBox(height: Space.one),
            NewsMark(
              Strings.of(context)(isBehind ? 'update.behind' : 'update.current'),
              news: isBehind ? News.watch : News.good,
            ),
          ],
        ),
      ),
    ),
  );
}
