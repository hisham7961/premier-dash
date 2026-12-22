/*
 * Countries and languages by their ISO codes, named by the browser in the reader's language.
 */
const COUNTRIES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'.split(' ');
const LANGUAGES = 'af am ar az be bg bn bs ca cs da de el en es et fa fi fr gu he hi hr hu hy id it ja ka kk km kn ko ku ky lo lt lv mk ml mn mr ms my nb ne nl pa pl ps pt ro ru sd si sk sl so sq sr sv sw ta te tg th tk tr uk ur uz vi zh'.split(' ');

const namers = new Map();

function namer(type, locale) {
    const key = `${type}:${locale}`;
    if (!namers.has(key)) namers.set(key, new Intl.DisplayNames([locale], { type, fallback: 'code' }));

    return namers.get(key);
}

const options = (codes, type, locale) => codes
    .map((code) => ({ value: code, label: namer(type, locale).of(code) }))
    .sort((a, b) => a.label.localeCompare(b.label, locale));

/** The country's name, or its code when the code is not one. */
export const countryName = (code, locale) => (/^[A-Z]{2}$/.test(code ?? '') ? namer('region', locale).of(code) : code ?? null);

export const languageName = (code, locale) => (/^[a-z]{2}$/.test(code ?? '') ? namer('language', locale).of(code) : code ?? null);

export const countryOptions = (locale) => options(COUNTRIES, 'region', locale);

export const languageOptions = (locale) => options(LANGUAGES, 'language', locale);
