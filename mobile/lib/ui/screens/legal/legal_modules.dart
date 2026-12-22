/// The Legal & Compliance Center's internal modules, on a handset — V4 §3.
///
/// §3 is binding and this file is the whole of how it is kept: **one** main-menu entry, one
/// unified workspace, and the modules inside it reached from within. `navigation_test` holds the
/// menu to that — the centre appears once in More and nowhere else — so a second module does not
/// become a second menu item; it becomes a second destination on this strip.
///
/// Drawn only when more than one module is reachable. A strip of one tab makes the centre look
/// fuller than it is, which was the reason M3b shipped the Control Tower without one.
///
/// Each entry carries the **full** permission the screen behind it needs, not a plausible subset,
/// for the same reason the web's `legalModules.js` records: a strip that offers a reader a tab
/// they cannot open teaches them the product is broken.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import 'approvals_screen.dart';
import 'control_tower_screen.dart';
import 'entities_screen.dart';
import 'governance_screen.dart';
import 'other_taxes_screen.dart';
import 'tax_position_screen.dart';
import 'thresholds_screen.dart';

/// Which module a screen is, so the strip can mark the one the reader is standing on.
enum LegalModule { overview, entities, approvals, taxPosition, otherTaxes, thresholds, governance }

class LegalModuleStrip extends StatelessWidget {
  const LegalModuleStrip({
    super.key,
    required this.current,
    required this.auth,
    required this.filters,
  });

  final LegalModule current;
  final AuthController auth;
  final FiltersController filters;

  /// The modules this reader may open, in the order the web draws them.
  ///
  /// Read from the signed-in reader's own grants rather than assumed: a strip is a promise that
  /// every tab on it opens, and the only way to keep that promise is to ask.
  List<(LegalModule, String)> _reachable() {
    final user = auth.user;

    if (user == null || !user.can('legal.view')) return const [];

    return const [
      (LegalModule.overview, 'nav.legal'),
      (LegalModule.entities, 'nav.entities'),
      (LegalModule.approvals, 'nav.approvals'),
      (LegalModule.taxPosition, 'nav.taxPosition'),
      (LegalModule.otherTaxes, 'nav.otherTaxes'),
      (LegalModule.thresholds, 'nav.thresholds'),
      (LegalModule.governance, 'nav.governance'),
    ];
  }

  void _open(BuildContext context, LegalModule module) {
    if (module == current) return;

    // `pushReplacement`, not `push`. The modules are siblings inside one workspace, and a back
    // stack that grows a frame every time a reader switches between two tabs is a reader who has
    // to press back four times to leave the centre.
    Navigator.of(context).pushReplacement(
      MaterialPageRoute<void>(
        builder: (_) => switch (module) {
          LegalModule.overview => ControlTowerScreen(auth: auth, filters: filters),
          LegalModule.taxPosition => TaxPositionScreen(
            auth: auth,
            now: DateTime.now(),
            filters: filters,
          ),
          LegalModule.otherTaxes => OtherTaxesScreen(
            auth: auth,
            now: DateTime.now(),
            filters: filters,
          ),
          LegalModule.entities => EntitiesScreen(auth: auth, filters: filters),
          LegalModule.approvals => ApprovalsScreen(auth: auth, filters: filters),
          LegalModule.thresholds => ThresholdsScreen(auth: auth, filters: filters),
          LegalModule.governance => GovernanceScreen(auth: auth, filters: filters),
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final modules = _reachable();

    if (modules.length < 2) return const SizedBox.shrink();

    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(
        children: [
          for (final (module, label) in modules)
            Padding(
              padding: const EdgeInsetsDirectional.only(end: 8),
              child: InkWell(
                onTap: () => _open(context, module),
                borderRadius: BorderRadius.circular(999),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                  decoration: BoxDecoration(
                    // A hairline and a change of surface, not a shadow: nothing here floats.
                    color: module == current
                        ? colors.brand.withValues(alpha: 0.10)
                        : Colors.transparent,
                    border: Border.all(
                      color: module == current
                          ? colors.brand.withValues(alpha: 0.45)
                          : colors.muted.withValues(alpha: 0.28),
                    ),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(
                    strings(label),
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: module == current ? colors.text : colors.muted,
                      fontWeight: module == current ? FontWeight.w700 : FontWeight.w500,
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}
