import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/views/once_said.dart';

void main() {
  String en(String said) => onceSaid(said, isArabic: false);
  String told(int day) =>
      'Marsa told an amount far from the usual on $day December 2026. Nobody has looked at it yet.';

  test('a sentence that is true of many days is said once, with all of its days', () {
    expect(
      en(
        [
          for (final day in [4, 8, 15, 16, 17, 30]) told(day),
        ].join(' '),
      ),
      'Marsa told an amount far from the usual on 4, 8, \u206615–17\u2069, 30 December 2026. Nobody has looked at it yet.',
    );
    expect(
      onceSaid(
        'ذكر مرسى يوم 4 ديسمبر 2026 مبلغاً بعيداً، ولم يراجعه أحد بعد. ذكر مرسى يوم 8 ديسمبر 2026 مبلغاً بعيداً، ولم يراجعه أحد بعد.',
        isArabic: true,
      ),
      'ذكر مرسى أيام 4، 8 ديسمبر 2026 مبلغاً بعيداً، ولم يراجعه أحد بعد.',
    );
  });

  test('two months keep their names, and two sources stay two', () {
    expect(
      en('A fell on 30 November 2026. A fell on 2 December 2026. B fell on 2 December 2026.'),
      'A fell on 30 November 2026, 2 December 2026. B fell on 2 December 2026.',
    );
  });

  test('what is said in between stays, and what comes once is left as it came', () {
    final own = 'Not known for all of these days: Nakhla (1 November 2026 – 23 December 2026).';
    expect(
      en('${told(4)} ${told(8)} $own It is not in it.'),
      'Marsa told an amount far from the usual on 4, 8 December 2026. Nobody has looked at it yet. $own It is not in it.',
    );
    for (final said in [
      'Learned from 2 weeks.',
      '${told(4)} $own',
      '',
      'Cedar W.L.L. told none. It waits.',
    ]) {
      expect(en(said), said);
    }
  });
}
