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
import '../../theme/app_theme.dart';

class UpdateScreen extends StatelessWidget {
  const UpdateScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final error = auth.contractError;
    final appIsTooOld = error?.appIsTooOld ?? true;
    final text = Theme.of(context).textTheme;

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  appIsTooOld ? Icons.system_update_rounded : Icons.cloud_off_rounded,
                  size: 52,
                  color: Tone.warning,
                ),
                const SizedBox(height: 18),
                Text(
                  strings(appIsTooOld ? 'update.appTitle' : 'update.serverTitle'),
                  style: text.titleLarge,
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 8),
                Text(
                  strings(appIsTooOld ? 'update.appBody' : 'update.serverBody'),
                  style: text.bodyMedium,
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 20),
                // Both numbers, so whoever is asked for help does not have to guess which
                // side moved. Latin digits either way: these are identifiers, not quantities.
                Text(
                  strings('update.versions', {
                    'app': Env.contract,
                    'server': _serverContract(error) ?? '—',
                  }),
                  style: text.bodySmall,
                  textDirection: TextDirection.ltr,
                ),
                const SizedBox(height: 24),
                // The only thing that can help: ask again, in case the server was the one
                // mid-deploy. Nothing here signs anyone out.
                FilledButton(
                  onPressed: auth.retryAfterUpdate,
                  child: Text(strings('app.retry')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  /// The server's own number, as it reported it in the refusal.
  Object? _serverContract(ApiException? error) => error?.serverContract;
}
