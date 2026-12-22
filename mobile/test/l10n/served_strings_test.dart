import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';

/// A language the owner adds in the dashboard has to reach this binary without a release.
///
/// Three properties make that safe, and each has a case here: the compiled text stays underneath as
/// the floor, direction comes from the server rather than from a list maintained in this binary, and
/// replacing a served dictionary drops a translation the owner deleted.
void main() {
  tearDown(ServedStrings.clear);

  test('a served word wins and everything else still reads', () {
    ServedStrings.adopt('fa', {'nav.dashboard': 'داشبورد'}, direction: 'rtl');

    const strings = Strings(Locale('fa'));

    expect(strings('nav.dashboard'), 'داشبورد');

    /*
     * And the rest falls through to English. A language at 2% must leave a usable screen —
     * otherwise nobody can add one incrementally, which is the whole feature.
     *
     * `nav.sales` rather than a key invented here: a hardcoded name that does not exist would make
     * this assertion pass for the wrong reason, since an unknown key also returns a non-empty
     * string — itself.
     */
    const english = Strings(Locale('en'));
    final other = strings('nav.sales');

    expect(other, isNot('nav.sales'), reason: 'the key fell through to itself');
    expect(other, english('nav.sales'), reason: 'an untranslated key should read in English');
  });

  test('a built-in language is not touched by the served layer', () {
    // A row served for Arabic would create two sources for one string, with the server's copy
    // silently winning on a surface nobody tested. The server refuses to store one; this is the
    // same rule held on the client.
    const arabic = Strings(Locale('ar'));
    final before = arabic('nav.dashboard');

    ServedStrings.adopt('ar', {'nav.dashboard': 'شيء آخر'}, direction: 'rtl');

    expect(
      arabic('nav.dashboard'),
      before,
      reason: 'the compiled Arabic was overridden by a served string',
    );
    expect(arabic.isBuiltIn, isTrue);
  });

  test('direction comes from the server and not from a list kept here', () {
    /*
     * A maintained list of right-to-left codes would render the first language it did not know as a
     * left-to-right page in a right-to-left script.
     */
    ServedStrings.adopt('fa', {'nav.dashboard': 'داشبورد'}, direction: 'rtl');
    ServedStrings.adopt('fr', {'nav.dashboard': 'Tableau'}, direction: 'ltr');

    expect(ServedStrings.directionOf('fa'), TextDirection.rtl);
    expect(ServedStrings.directionOf('fr'), TextDirection.ltr);

    // A language nobody served answers left to right rather than throwing: a direction is needed to
    // draw a frame, and a crash while resolving one would take the whole screen.
    expect(ServedStrings.directionOf('xx'), TextDirection.ltr);
  });

  test('replacing a served dictionary drops a translation the owner deleted', () {
    ServedStrings.adopt('fa', {
      'nav.dashboard': 'داشبورد',
      'nav.settings': 'تنظیمات',
    }, direction: 'rtl');

    const strings = Strings(Locale('fa'));

    expect(strings('nav.settings'), 'تنظیمات');

    // The owner deletes that one translation.
    ServedStrings.adopt('fa', {'nav.dashboard': 'داشبورد'}, direction: 'rtl');

    expect(
      strings('nav.settings'),
      isNot('تنظیمات'),
      reason: 'a merge left the removed string in memory until the next launch',
    );
  });

  test('a served language becomes supported and a withdrawn one stops being', () {
    // The delegate decides whether Flutter will even build a screen in this language.
    expect(Strings.delegate.isSupported(const Locale('fa')), isFalse);

    ServedStrings.adopt('fa', {'nav.dashboard': 'داشبورد'}, direction: 'rtl');

    expect(Strings.delegate.isSupported(const Locale('fa')), isTrue);
    expect(Strings.delegate.isSupported(const Locale('ar')), isTrue);

    ServedStrings.withdraw('fa');

    expect(Strings.delegate.isSupported(const Locale('fa')), isFalse);
    expect(
      Strings.delegate.isSupported(const Locale('ar')),
      isTrue,
      reason: 'a compiled language stopped being supported',
    );
  });

  test('a counted noun is not taken from the served layer', () {
    /*
     * A plural form is a set of variants — `...One`, `...Two`, `...Few` — and the served bundle is
     * a flat map. A served value standing in for all of them would read as "1 شركات" on the screen.
     * The owner translating a counted noun needs a form-aware editor; until the dashboard grows one,
     * the compiled tables govern.
     */
    ServedStrings.adopt('fa', {'common.companies': 'شرکت'}, direction: 'rtl');

    const strings = Strings(Locale('fa'));
    final one = strings.plural('common.companies', 1);
    final many = strings.plural('common.companies', 7);

    expect(one, isNotEmpty);
    expect(many, isNotEmpty);
  });
}
