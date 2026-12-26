<?php

declare(strict_types=1);

return [
    // Why a figure is an estimate. Each is a whole sentence, because it stands beside the figure alone.
    'doubt' => [
        'days' => 'Known from :from to :to only. What was outside of these days is not in it.',
        'companies' => ':without of the :of companies asked about have no source that tells it, so they are not in it.',
        'also' => 'Also told by :names, which is not counted, because nobody has decided which of them is believed.',
    ],

    // What some of the rows behind a figure do not say.
    'untold' => [
        'tax' => ':n of :of orders do not say their tax.',
        'reduction' => ':n of :of orders do not say what was taken off.',
        'shipping' => ':n of :of orders do not say what was charged for delivery.',
        'payment' => ':n of :of orders do not say whether they were paid.',
        'customer' => ':n of :of orders do not say whose they are.',
        'first' => ':n of :of orders do not say whether they are the first of a customer.',
        'line' => ':n of :of lines do not say what they come to.',
        'cost' => ':n of :of lines carry no cost of the goods.',
        'amount' => ':n of :of do not say an amount.',
    ],
];
