import test from 'node:test';
import assert from 'node:assert/strict';

import { LRI, PDI, WJ, figure, isolate, isolateFigures, sentenceIn } from './figureText.js';

const wrap = (text) => LRI + text + PDI;

test('a figure is fenced off at both ends', () => {
    assert.equal(isolate('−300,000'), wrap('−300,000'));
    assert.equal(isolate('40.8%'), wrap('40.8%'));
});

test('a figure the server already isolated is not isolated twice', () => {
    assert.equal(isolate(wrap('463,332.392 KWD')), wrap('463,332.392 KWD'));
});

test('nothing is invented for a missing figure', () => {
    assert.equal(isolate(null), null);
    assert.equal(isolate(undefined), undefined);
    assert.equal(isolate(''), '');
});

test('the currency code follows the amount, the way the server writes it', () => {
    assert.equal(figure('463,332.392', 'KWD'), wrap('463,332.392 KWD'));
    assert.equal(figure('463,332.392', null), wrap('463,332.392'));
});

test('a bare figure inside Arabic prose is isolated', () => {
    assert.equal(
        isolateFigures('من 40.8% في الفترة السابقة إلى 37.2% في هذه الفترة.'),
        `من ${wrap('40.8%')} في الفترة السابقة إلى ${wrap('37.2%')} في هذه الفترة.`,
    );
});

test('the full stop that ends the sentence is not swallowed into the number', () => {
    assert.equal(isolateFigures('نسبة التحصيل هذه الفترة: 26.2%.'), `نسبة التحصيل هذه الفترة: ${wrap('26.2%')}.`);
    assert.equal(isolateFigures('بلغ 3.6 نقطة.'), `بلغ ${wrap('3.6')} نقطة.`);
});

test('an amount keeps its currency code inside the same isolate', () => {
    assert.equal(
        isolateFigures('هذه الفترة: 690,382.826 KWD.'),
        `هذه الفترة: ${wrap('690,382.826 KWD')}.`,
    );
});

test('a date is one run, so its parts neither change places nor part at the end of a line', () => {
    assert.equal(
        isolateFigures('إيراد مرتفع بشكل غير معتاد في 2026-12-11'),
        `إيراد مرتفع بشكل غير معتاد في ${wrap(`2026-${WJ}12-${WJ}11`)}`,
    );
    assert.equal(isolateFigures('أقل بمقدار -11.5%'), `أقل بمقدار ${wrap('-11.5%')}`, 'a sign is not a date');
});

test('a reference stays whole, and its hyphen is not read as a minus', () => {
    assert.equal(isolateFigures('رقم السجل CR-1001، والضريبة VAT-9/2026.'), `رقم السجل ${wrap('CR-1001')}، والضريبة ${wrap('VAT-9/2026')}.`);
    assert.equal(isolateFigures('EXAMPLE-1001'), wrap('EXAMPLE-1001'));
    assert.equal(isolateFigures('AED, SAR'), 'AED, SAR', 'a word with no digit in it needs nothing');
    assert.equal(isolateFigures('أقل بمقدار KWD -1,250.500'), `أقل بمقدار KWD ${wrap('-1,250.500')}`, 'a sign after a space is still a sign');
});

test('a figure the server isolated is left exactly as it arrived', () => {
    const body = `المستحق الآن: ${wrap('463,332.392 KWD')}. نسبة التحصيل: 26.2%.`;

    assert.equal(isolateFigures(body), `المستحق الآن: ${wrap('463,332.392 KWD')}. نسبة التحصيل: ${wrap('26.2%')}.`);
});

test('running it twice changes nothing the first run did not', () => {
    const once = isolateFigures('الإيراد منخفض 12.5%');

    assert.equal(isolateFigures(once), once);
});

test('a sentence with no figure in it is handed back unchanged', () => {
    assert.equal(isolateFigures('لا توجد بيانات لهذه الفترة.'), 'لا توجد بيانات لهذه الفترة.');
    assert.equal(isolateFigures(null), null);
});

test('English prose is isolated by the same rule', () => {
    assert.equal(
        isolateFigures('From 40.8% in the previous period to 37.2% in this one.'),
        `From ${wrap('40.8%')} in the previous period to ${wrap('37.2%')} in this one.`,
    );
});

test('a Latin name of several words is one thing in an Arabic sentence, its last full stop with it', () => {
    const name = 'Cedarline Medical Supplies Trading Company W.L.L.';
    assert.equal(isolateFigures(`${name}: الإنفاق عند 522.2%`), `${LRI}${name}${PDI}: الإنفاق عند ${LRI}522.2%${PDI}`);
    assert.equal(isolateFigures('ذمة Cedarline Medical Supplies Co. متأخرة'), `ذمة ${LRI}Cedarline Medical Supplies Co.${PDI} متأخرة`);
    assert.equal(isolateFigures('لدى Medora Thermometer 500ml مخزون'), `لدى ${LRI}Medora Thermometer 500ml${PDI} مخزون`);
    assert.equal(isolateFigures('دفع Pearl Bay 500 KWD'), `دفع ${LRI}Pearl Bay${PDI} ${LRI}500 KWD${PDI}`);
    assert.equal(isolateFigures('Pearl Bay paid.'), 'Pearl Bay paid.', 'an English sentence is not cut into names');
    assert.equal(isolateFigures('قيود Cedarline Medical Supplies Co. لم تُرحَّل'), `قيود ${LRI}Cedarline Medical Supplies Co.${PDI} لم تُرحَّل`);
    assert.equal(isolateFigures('باع Pearl Bay Trading. ثم اشترى'), `باع ${LRI}Pearl Bay Trading${PDI}. ثم اشترى`, 'the stop after any other word ends the sentence');
});

test('two figures with an Arabic word between them are two things, however they were fenced', () => {
    assert.equal(isolateFigures(`مضى ${LRI}30 من 31${PDI} يوماً`), `مضى ${LRI}30${PDI} من ${LRI}31${PDI} يوماً`);
    assert.equal(isolateFigures(`${LRI}30 of 31${PDI} days`), `${LRI}30 of 31${PDI} days`);
});

test('the size of a thing stays in its Latin name, and an amount after a name does not', () => {
    assert.equal(isolateFigures('يقدّم عرضاً على Tirazel Bright Serum 30 ml: أقل'), `يقدّم عرضاً على ${LRI}Tirazel Bright Serum 30 ml${PDI}: أقل`);
    assert.equal(isolateFigures('سعر Lumenara Sun Fluid SPF 50 50 ml الآن'), `سعر ${LRI}Lumenara Sun Fluid SPF 50 50 ml${PDI} الآن`);
    assert.equal(isolateFigures('طُلب Crescent Saline Spray 30 Sachets'), `طُلب ${LRI}Crescent Saline Spray 30 Sachets${PDI}`);
    assert.equal(isolateFigures('دفع Halvenda Stores 8.400 KWD'), `دفع ${LRI}Halvenda Stores${PDI} ${LRI}8.400 KWD${PDI}`);
});

test('an address keeps its strokes at its beginning and its end, and the full stop after it belongs to the sentence', () => {
    assert.equal(isolateFigures('يبدأ بـ https://'), `يبدأ بـ ${LRI}https://${PDI}`);
    assert.equal(isolateFigures('قُرئت على https://old.cedarline.example/. لم يستجب'), `قُرئت على ${LRI}https://old.cedarline.example/${PDI}. لم يستجب`);
    assert.equal(isolateFigures('منسوخاً، مثل https://example.com/shop.'), `منسوخاً، مثل ${LRI}https://example.com/shop${PDI}.`);
});

test('a number that belongs to a Latin name stays in it', () => {
    const units = 'Box of 24, Dozens, Hours, Kilograms, Units';

    assert.equal(isolateFigures(`هذه الكميات لا تُجمع معاً. ${units}`), `هذه الكميات لا تُجمع معاً. ${wrap(units)}`);
    assert.equal(isolateFigures('دفعت Zenith Hospital 24 مرة'), `دفعت ${wrap('Zenith Hospital')} ${wrap('24')} مرة`);
});

test('a question asked in Latin letters is one thing in an Arabic sentence, with its colon and its mark', () => {
    const asked = 'Do we begin in Oman with one distributor, and with which six articles?: With one distributor';

    assert.equal(isolateFigures(`ينتظر جوابك: ${asked}`), `ينتظر جوابك: ${wrap(asked)}`);
    assert.equal(isolateFigures('حملة New people: تغيّرت'), `حملة ${wrap('New people')}: تغيّرت`, 'a colon before Arabic is not a part of the name');
});

test('a sentence of ours that begins with a name of the other script runs with its reader, and the names in it stand apart', () => {
    const RLI = '\u2067';

    assert.equal(sentenceIn('قنديلة للعناية has a new channel: تبيع عبر تطبيقها وحده', 'en'), `\u200E${RLI}قنديلة للعناية${PDI} has a new channel: ${RLI}تبيع عبر تطبيقها وحده${PDI}`);
    assert.equal(sentenceIn('سيروم قنديلة 30 مل costs 7.900 KWD', 'en'), `\u200E${RLI}سيروم قنديلة 30 مل${PDI} costs 7.900 KWD`);
    assert.equal(sentenceIn('Tirazel Care خفض السعر', 'ar'), `\u200F${LRI}Tirazel Care${PDI} خفض السعر`);
    assert.equal(sentenceIn(null, 'en'), null);
});
