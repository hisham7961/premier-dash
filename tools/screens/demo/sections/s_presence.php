<?php

declare(strict_types=1);

/*
 * How the company shows up in public: what is wrong on its own pages, a channel that can be read and one
 * whose figures somebody brought as a table, what people wrote as a sum, our name on other sites, and advice
 * that was taken, done, given to somebody and dropped. The pages themselves stand in `s_sources.php`.
 */

use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $table = static fn (string $name, string $rows): UploadedFile => UploadedFile::fake()->createWithContent($name, $rows);

    $center->on(20, static function () use ($center, $owner, $table): void {
        $pictures = collect($center->say($owner, 'GET', 'presence/channels'))->first(static fn (array $one): bool => str_contains(json_encode($one, JSON_THROW_ON_ERROR), 'instagram'));

        if ($pictures === null) {
            return;
        }

        $rows = "Date,Permalink,Reach,Likes,Amount spent,Currency\n";
        for ($at = 60; $at >= 22; $at -= 2) {
            $rows .= $center->day($at).",https://www.instagram.com/p/invented{$at}/,".(900 + 37 * (60 - $at)).','.(30 + (60 - $at)).','.($at % 4 === 0 ? '3.500' : '').','.($at % 4 === 0 ? 'KWD' : '')."\n";
        }
        $center->say($owner, 'POST', "presence/channels/{$pictures['id']}/exports", ['kind' => 'figures', 'taken_from' => 'Statistics of the account', 'file' => $table('figures.csv', $rows."the sum,,900,,,\n")]);
        $center->say($owner, 'POST', "presence/channels/{$pictures['id']}/exports", ['kind' => 'feedback', 'taken_from' => 'Comments of last month', 'file' => $table('comments.csv', implode("\n", [
            'Comment,Rating', 'The delivery was late again and the box broken,1', 'Delivery took two weeks. Very disappointed,2', 'Love it. Great quality,5', 'Great price and great quality,5', 'Late delivery and nobody answers,1',
            'التوصيل متأخر جدا والخدمة سيئة,1', 'المنتج ممتاز والجودة عالية,5', 'السعر مناسب والجودة ممتازة,5', 'التوصيل سريع شكرا,4', 'الخدمة ممتازة,5',
        ])."\n")]);
    });

    $center->on(20, static function () use ($center, $owner): void {
        foreach (['https://halvenda.example/', 'https://souq-example.example/sellers/cedarline'] as $address) {
            $center->say($owner, 'POST', 'presence/mentions', ['address' => $address]);
        }
    });

    $center->on(14, static function () use ($center, $owner): void {
        $mentions = $center->say($owner, 'GET', 'presence/mentions');
        $findings = $center->say($owner, 'GET', 'presence/findings');
        $advice = $center->say($owner, 'GET', 'presence/advice');
        isset($mentions[0]) && $center->say($owner, 'POST', "presence/mentions/{$mentions[0]['id']}/decision", ['state' => 'looked_at']);
        isset($mentions[1]) && $center->say($owner, 'POST', "presence/mentions/{$mentions[1]['id']}/decision", ['state' => 'set_aside', 'because' => 'Our own page at the marketplace.']);
        isset($findings[3]) && $center->say($owner, 'POST', "presence/findings/{$findings[count($findings) - 1]['id']}/decision", ['decision' => 'set_aside', 'because' => 'It is meant to be so until the season ends.']);

        foreach ([['taken'], ['taken', 'done'], ['dropped']] as $at => $moves) {
            foreach (isset($advice[$at]) ? $moves : [] as $to) {
                $center->say($owner, 'POST', "presence/advice/{$advice[$at]['id']}/state", ['state' => $to, ...($to === 'dropped' ? ['because' => 'The page goes with the season.'] : [])]);
            }
        }

        if (isset($advice[3])) {
            $center->say($owner, 'POST', "presence/advice/{$advice[3]['id']}/task", ['until' => $center->day(-10)]);
            $center->say($owner, 'PUT', "presence/advice/{$advice[3]['id']}/draft", ['language' => 'ar', 'text' => 'نقبل الإرجاع خلال أربعة عشر يومًا في غلافه الأصلي.']);
        }
    });
};
