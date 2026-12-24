const ARABIC_DIGITS = /[\u0660-\u0669\u06f0-\u06f9]/g;

/** What somebody typed or pasted, its digits and the marks between them as the server reads them, and nothing else changed. */
export const inLatinDigits = (typed) => String(typed ?? '')
    .replace(ARABIC_DIGITS, (digit) => String(digit.charCodeAt(0) & 0xf))
    .replace(/\u066b/g, '.')
    .replace(/\u066c/g, ',');
