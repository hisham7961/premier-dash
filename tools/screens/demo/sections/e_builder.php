<?php

declare(strict_types=1);

/*
 * Connectors written here, from the contracts the product ships: a proposal for each, a version handed in, and a
 * second person who says yes to three of them, no to one, and has not yet read the fifth. One proposal was never
 * handed in at all. Three accounts are then opened on what holds, which is what the invented providers of this
 * world cannot give: their manifests stand only in the process that makes the world, so a served page cannot find
 * them, and the page of a provider and the wizard of a connection answer 404 for them. A connector written here is
 * written into `connect_manifests`, which the product reads at every request, so those two pages answer for it.
 */

use Illuminate\Support\Facades\DB;

require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);

    /** @var list<array{0: string, 1: int, 2: string, 3: string, 4: array{en: string, ar: string}, 5: string, 6: string, 7: ?array{0: string, 1: array<string, string>}}> */
    $all = [
        // company, rung, the contract it begins from, its name, what it is called, why it was handed in, what became of it, an account on it
        ['trading', 0, 'own_shop', 'souq_alkhair', ['en' => 'Souq Al-Khair, the shop of the clinics', 'ar' => 'سوق الخير، متجر العيادات'],
            'The shop was written here, so what it says about an order is read here and not guessed at.', 'in_force',
            ['Souq Al-Khair example, the shop itself', ['shop' => 'shop.cedarline.example']]],
        ['trading', 1, 'own_warehouse', 'makhzan_alnoor', ['en' => 'Makhzan Al-Noor, the store room of the clinic', 'ar' => 'مخزن النور، مستودع العيادة'],
            'The count of the shelves is typed by hand today, and nobody can say when it was last right.', 'in_force',
            ['Makhzan Al-Noor example, the store room', ['server' => 'warehouse.cedarline.example']]],
        ['trading', 2, 'own_logistics', 'qafila_alsharq', ['en' => 'Qafila Al-Sharq, the parcels of the east', 'ar' => 'قافلة الشرق، طرود الشرق'],
            'The carrier of the east answers nothing a machine can read, and its parcels are followed by telephone.', 'waiting', null],
        ['trading', 4, 'supplier_portal', 'bawaba_hawdaj', ['en' => 'Bawabat Hawdaj, the page the wholesale gives us', 'ar' => 'بوابة هودج، صفحة المورّد'],
            'The wholesale has a page of its own and its prices are read off it by eye every week.', 'refused', null],
        ['service', 1, 'own_platform', 'dawam_alkhidma', ['en' => 'Dawam, the service itself', 'ar' => 'دوام، الخدمة نفسها'],
            'Everything the company sells runs here, and nothing of it is read into the center yet.', 'in_force',
            ['Dawam example, the service itself', ['server' => 'api.dawam.example']]],
        ['service', 3, 'own_marketing', 'nashr_aldawam', ['en' => 'Nashr, what is spent on telling people', 'ar' => 'نشر، ما يُنفق على التعريف'],
            'A beginning only: what is spent on telling people about the service is still counted by hand.', 'open', null],
    ];

    foreach ($all as [$company, $rung, $contract, $name, $names, $because, $far, $account]) {
        $center->on($center->rung($rung), static function () use ($center, $company, $contract, $name, $names, $because, $far, $account): void {
            $of = (int) $center->companies[$company]->id;

            // The key a proposal is given names the company it was written in, so it is read off the proposal itself.
            if (DB::table('connect_proposals')->where('legal_entity_id', $of)->where('key', 'like', '%_'.$name)->exists()) {
                return;
            }

            $its = $center->say('chief', 'POST', $company, 'builder/proposals', ['contract' => $contract, 'name' => $name, 'names' => $names]);

            if ($far === 'open') {
                return;
            }

            // Every step of it comes filled in from the contract, so what is handed in is what the contract asks for.
            $center->say('chief', 'POST', $company, 'builder/proposals/'.$its['id'].'/version', ['because' => $because, 'lock_version' => (int) $its['lock_version']]);
            $waits = (int) DB::table('connect_manifests')->where(['legal_entity_id' => $of, 'key' => (string) $its['key']])->orderByDesc('version')->value('approval_id');

            if ($far === 'refused') {
                $center->refused('owner', $waits, 'The page of the wholesale is theirs to change without telling us; read it as a file instead.');

                return;
            }

            if ($far !== 'in_force') {
                return;
            }

            $center->approved('owner', $waits, 'Read against the contract it begins from, step by step.');

            if ($account === null) {
                return;
            }

            [$called, $settings] = $account;

            if (DB::table('connect_accounts')->where(['legal_entity_id' => $of, 'name' => $called])->exists()) {
                return;
            }

            $center->say('chief', 'POST', $company, 'accounts', ['provider' => (string) $its['key'], 'name' => $called, 'settings' => $settings]);
        });
    }
};
