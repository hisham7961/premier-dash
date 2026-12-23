/// The plain letters behind a character: what is left of it when its accents, its marks and the way it is
/// drawn are taken away.
///
/// The server and the web ask Unicode for this. Dart has no such table, so the part of it that a paper in one
/// of the platform's languages can be expected to hold is written here: Latin, Greek, Cyrillic and Arabic
/// letters, letters drawn together, digits and signs in their other forms. It is held to the server's by
/// `backend/tests/Fixtures/passages.json`, and for any other character the server alone knows its plain form.
library;

final _space = RegExp(r'[\p{Z}\t-\r\u0085]', unicode: true);
final _lineEnd = RegExp(r'[\n\v\r\u0085\u2028\u2029]');

/// Marks over and under a letter, those nobody sees, and the stretching character.
final _dropped = RegExp(r'[\p{M}\p{Cf}\p{Cc}\u0640]', unicode: true);

/// At the end of a name they are no part of it: the number of a note, the sign of a trade mark.
final _raised = RegExp(r'[\u00b2\u00b3\u00b9\u2070\u2074-\u2079\u2120\u2122]');

final _dash = RegExp(r'\p{Pd}', unicode: true);

/// What Unicode does not count as another form of the plain letter or sign.
final _plain = {
  'ٱ': 'ا', 'ى': 'ي', 'ی': 'ي', 'ة': 'ه', 'ە': 'ه', 'ہ': 'ه', 'ھ': 'ه', 'ک': 'ك', 'ڪ': 'ك', //
  'ß': 'ss', 'æ': 'ae', 'œ': 'oe', 'ø': 'o', 'đ': 'd', 'ł': 'l', 'ı': 'i', 'ς': 'σ',
  '٫': '.', '٬': ',', '،': ',', '؛': ';', '؟': '?', '٪': '%', '\u2044': '/', '\u2212': '-',
  for (final quote in '‘’‚‛′ʹʻʼʽʾʿ`'.split('')) quote: "'",
  for (final quote in '“”„‟«»'.split('')) quote: '"',
  for (final (index, digit) in '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'.split('').indexed) digit: '${index % 10}',
};

/// The first character of a row, and what it and each one after it stand for: `*6` for six in a row
/// that stand for the same, `␣` for a space, `∅` where nothing is left.
const _rows = r"""
a8: ∅
aa: a
af: ∅
b4: ∅ μ
b8: ∅
ba: o
bc: 1/4 1/2 3/4
c0: a*6
c7: c e*4 i*4
d1: n o*5
d9: u*4 y
e0: a*6
e7: c e*4 i*4
f1: n o*5
f9: u*4 y
ff: y a*6 c*8 d*2
112: e*10 g*8 h*2
128: i*9
132: ij*2 j*2 k*2
139: l*6 l·*2
143: n*6 'n
14c: o*6
154: r*6 s*8 t*4
168: u*12 w*2 y*3 z*6 s
1a0: o*2
1af: u*2
1c4: dz*3 lj*3 nj*3 a*2 i*2 o*2 u*10
1de: a*4 ae*2
1e6: g*2 k*2 o*4 ʒ*2 j dz*3 g*2
1f8: n*2 a*2 ae*2 o*2 a*4 e*4 i*4 o*4 r*4 u*4 s*2 t*2
21e: h*2
226: a*2 e*2 o*8 y*2
2b0: h ɦ j r ɹ ɻ ʁ w y
2d8: ∅*6
2e0: ɣ l s x ʕ
374: '
37a: ∅
37e: ;
384: ∅*2 α · ε η ι
38c: ο
38e: υ ω ι
3aa: ι υ α ε η ι υ
3ca: ι υ ο υ ω
3d0: β θ υ*3 φ π
3f0: κ ρ σ
3f5: ε
3f9: σ
400: е*2
403: г
407: і
40c: к и у
419: и
439: и
450: е*2
453: г
457: і
45c: к и у
476: ѵ*2
4c1: ж*2
4d0: а*4
4d6: е*2
4da: ә*2 ж*2 з*2
4e2: и*4 о*2
4ea: ө*2 э*2 у*6 ч*2
4f8: ы*2
587: եւ
622: ا*2 و ا ي
675: اٴ وٴ ۇٴ يٴ
6c0: ه
6c2: ه
6d3: ے
1d2c: a ae b
1d30: d e ǝ g h i j k l m n
1d3c: o ȣ p r t u w a ɐ ɑ ᴂ b d e ə ɛ ɜ g
1d4f: k m ŋ o ɔ ᴖ ᴗ p t u ᴝ ɯ v ᴥ β γ δ φ χ i r u v β γ ρ φ χ
1d78: н
1d9b: ɒ c ɕ ð ɜ f ɟ ɡ ɥ ɨ ɩ ɪ ᵻ ʝ ɭ ᶅ ʟ ɱ ɰ ɲ ɳ ɴ ɵ ɸ ʂ ʃ ƫ ʉ ʊ ᴜ ʋ ʌ z ʐ ʑ ʒ θ
1e00: a*2 b*6 c*2 d*10 e*10 f*2 g*2 h*10 i*4 k*6 l*8 m*6 n*8 o*8 p*4 r*8 s*10 t*8 u*10 v*4
1e80: w*10 x*4 y*2 z*6 h t w y a' s
1ea0: a*24 e*16 i*4 o*24 u*14 y*8
1f00: α*16 ε*6
1f18: ε*6
1f20: η*16 ι*16 ο*6
1f48: ο*6
1f50: υ*8
1f59: υ
1f5b: υ
1f5d: υ
1f5f: υ ω*16 α*2 ε*2 η*2 ι*2 ο*2 υ*2 ω*2
1f80: α*16 η*16 ω*16 α*5
1fb6: α*7 ∅ ι ∅*3 η*3
1fc6: η*2 ε*2 η*3 ∅*3 ι*4
1fd6: ι*6
1fdd: ∅*3 υ*4 ρ*2 υ*6 ρ ∅*2 '
1ff2: ω*3
1ff6: ω*2 ο*2 ω*3 ∅*2
2017: ∅
2024: . .. ...
2033: '' '''
2036: ‵‵ ‵‵‵
203c: !!
203e: ∅
2047: ?? ?! !?
2057: ''''
2071: i
207a: + - = ( ) n 0 1 2 3 4 5 6 7 8 9 + - = ( )
2090: a e o x ə h k l m n p s t
20a8: rs
2100: a/c a/s c °c
2105: c/o c/u ɛ
2109: °f g h*4 ħ i*2 l*2
2115: n no
2119: p q r*3
2121: tel
2124: z
2128: z
212b: a b c
212f: e*2 f
2133: m o א ב ג ד i
213b: fax π γ*2 π ∑
2145: d*2 e i j
2150: 1/7 1/9 1/10 1/3 2/3 1/5 2/5 3/5 4/5 1/6 5/6 1/8 3/8 5/8 7/8 1/ i ii iii iv v vi vii
2167: viii ix x xi xii l c d m i ii iii iv v vi vii viii ix x xi xii l c d m
2189: 0/3
2460: 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 (1) (2) (3) (4) (5) (6) (7) (8) (9)
247d: (10) (11) (12) (13) (14) (15) (16) (17) (18) (19) (20) 1. 2. 3. 4. 5. 6. 7. 8. 9. 10.
2492: 11. 12. 13. 14. 15. 16. 17. 18. 19. 20. (a) (b) (c) (d) (e) (f) (g) (h) (i) (j) (k)
24a7: (l) (m) (n) (o) (p) (q) (r) (s) (t) (u) (v) (w) (x) (y) (z) a b c d e f g h i j k l m
24c3: n o p q r s t u v w x y z a b c d e f g h i j k l m n o p q r s t u v w x y z 0
fb00: ff fi fl ffi ffl st*2
fb50: ا*2 ٻ*4 پ*4 ڀ*4 ٺ*4 ٿ*4 ٹ*4 ڤ*4 ڦ*4 ڄ*4 ڃ*4 چ*4 ڇ*4 ڍ*2 ڌ*2 ڎ*2 ڈ*2 ژ*2 ڑ*2 ك*4 گ*4
fb96: ڳ*4 ڱ*4 ں*2 ڻ*4 ه*10 ے*4
fbd3: ڭ*4 ۇ*2 ۆ*2 ۈ*2 ۇٴ ۋ*2 ۅ*2 ۉ*2 ې*4 ي*2 يا*2 يه*2 يو*2 يۇ*2 يۆ*2 يۈ*2 يې*3 يي*3 ي*4 يج
fc01: يح يم يي*2 بج بح بخ بم بي*2 تج تح تخ تم تي*2 ثج ثم ثي*2 جح جم حج حم خج خح خم سج سح سخ
fc1f: سم صح صم ضج ضح ضخ ضم طح طم ظم عج عم غج غم فج فح فخ فم في*2 قح قم قي*2 كا كج كح كخ كل
fc3c: كم كي*2 لج لح لخ لم لي*2 مج مح مخ مم مي*2 نج نح نخ نم ني*2 هج هم هي*2 يج يح يخ يم يي*2
fc5b: ذ ر ي ∅*6 ير يز يم ين يي*2 بر بز بم بن بي*2 تر تز تم تن تي*2 ثر ثز ثم ثن ثي*2 في*2
fc7e: قي*2 كا كل كم كي*2 لم لي*2 ما مم نر نز نم نن ني*2 ي ير يز يم ين يي*2 يج يح يخ يم يه بج
fc9d: بح بخ بم به تج تح تخ تم ته ثم جح جم حج حم خج خم سج سح سخ سم صح صخ صم ضج ضح ضخ ضم طح ظم
fcba: عج عم غج غم فج فح فخ فم قح قم كج كح كخ كل كم لج لح لخ لم له مج مح مخ مم نج نح نخ نم نه
fcd7: هج هم ه يج يح يخ يم يه يم يه بم به تم ته ثم ثه سم سه شم شه كل كم لم نم نه يم يه ∅*3
fcf5: طي*2 عي*2 غي*2 سي*2 شي*2 حي*2 جي*2 خي*2 صي*2 ضي*2 شج شح شخ شم شر سر صر ضر طي*2 عي*2
fd15: غي*2 سي*2 شي*2 حي*2 جي*2 خي*2 صي*2 ضي*2 شج شح شخ شم شر سر صر ضر شج شح شخ شم سه شه طم
fd34: سج سح سخ شج شح شخ طم ظم ا*2
fd50: تجم تحج*2 تحم تخم تمج تمح تمخ جمح*2 حمي*2 سحج سجح سجي سمح*2 سمج سمم*2 صحح*2 صمم شحم*2
fd69: شجي شمخ*2 شمم*2 ضحي ضخم*2 طمح*2 طمم طمي عجم عمم*2 عمي غمم غمي*2 فخم*2 قمح قمم لحم
fd81: لحي*2 لجج*2 لخم*2 لمح*2 محج محم محي مجح مجم مخج مخم
fd92: مجخ همج همم نحم نحي نجم*2 نجي نمي*2 يمم*2 بخي تجي*2 تخي*2 تمي*2 جمي جحي جمي سخي صحي
fdaa: شحي ضحي لجي لمي يحي يجي يمي ممي قمي نحي قمح لحم عمي كمي نجح مخي لجم كمم لجم نجح جحي
fdbf: حجي مجي فمي بحي كمم عجم صمم سخي نجي
fdf0: صلے قلے الله اكبر محمد صلعم رسول عليه وسلم صلي صلي␣الله␣عليه␣وسلم جل␣جلاله ريال
fe50: , 、 .
fe54: ; : ? !
fe59: ( ) { } 〔 〕 # & * +
fe64: < > =
fe68: \ $ % @
fe70: ∅*3
fe74: ∅
fe76: ∅*10 ء ا*4 و*2 ا*2 ي*4 ا*2 ب*4 ه*2 ت*4 ث*4 ج*4 ح*4 خ*4 د*2 ذ*2 ر*2 ز*2 س*4 ش*4 ص*4 ض*4
fec1: ط*4 ظ*4 ع*4 غ*4 ف*4 ق*4 ك*4 ل*4 م*4 ن*4 ه*4 و*2 ي*6 لا*8
ff01: ! " # $ % & ' ( ) * + ,
ff0e: . / 0 1 2 3 4 5 6 7 8 9 : ; < = > ? @ a b c d e f g h i j k l m n o p q r s t u v w x
ff39: y z [ \ ] ^ _ ' a b c d e f g h i j k l m n o p q r s t u v w x y z { | } ~
ffe0: ¢ £ ¬ ∅ ¦ ¥ ₩
""";

final Map<int, String> _forms = () {
  final forms = <int, String>{};
  final several = RegExp(r'^(.+?)(?:\*(\d+))?$', unicode: true);

  for (final row in _rows.trim().split('\n')) {
    final colon = row.indexOf(':');
    var code = int.parse(row.substring(0, colon), radix: 16);

    for (final form in row.substring(colon + 2).split(' ')) {
      final said = several.firstMatch(form)!;
      final plain = said[1] == '∅' ? '' : said[1]!.replaceAll('␣', ' ');

      for (var left = int.parse(said[2] ?? '1'); left > 0; left -= 1) {
        forms[code++] = plain;
      }
    }
  }

  return forms;
}();

/// The plain characters behind one, or none. Whatever ends a line is one sign, and so is every space.
String plainOf(String character) {
  if (_space.hasMatch(character)) {
    return character == '\f'
        ? '\f'
        : _lineEnd.hasMatch(character)
        ? '\n'
        : ' ';
  }
  if (_raised.hasMatch(character)) return '';
  if (_forms[character.runes.first] case final form?) return form;

  final plain = character.replaceAll(_dropped, '').replaceAll(_dash, '-').toLowerCase();

  return _plain[plain] ?? plain;
}
