<?php

namespace Database\Seeders;

use App\Models\User;
use HafizRuslan\Finance\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\Models\MoneyAccount;
use HafizRuslan\Finance\Models\MoneyCategory;
use HafizRuslan\Finance\Models\MoneyTransaction;
use HafizRuslan\Finance\Models\MoneyTransfer;
use HafizRuslan\Finance\Support\AccountBalance;
use HafizRuslan\KpopCollection\Models\KpopEra;
use HafizRuslan\KpopCollection\Models\KpopEraVersion;
use HafizRuslan\KpopCollection\Models\KpopItem;
use HafizRuslan\UploadedFiles\Models\UploadedFile;
use HafizRuslan\WorkProject\Models\MeetingNote;
use HafizRuslan\WorkProject\Models\Project;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile as HttpUploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use RuntimeException;

/**
 * Local personas and demo data for trying the SPA end to end. Safe to run on a database that already has data:
 *
 *   php artisan migrate --seed
 *
 * Every persona signs in with the password "password" (the login page lists them on local).
 * The demo data is only created together with the demo user, so running it again only refreshes the personas.
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'demo@example.com';

    public const PASSWORD = 'password';

    /** email => [name, role label]. The admin, manager and staff roles are their membership of the demo projects. */
    public const PERSONAS = [
        self::EMAIL          => ['Hafiz Demo', 'Owner'],
        'kumar@example.com'  => ['Kumar Selvam', 'Admin'],
        'aisyah@example.com' => ['Aisyah Rahman', 'Manager'],
        'daniel@example.com' => ['Daniel Lim', 'Staff'],
        'new@example.com'    => ['New User', 'Fresh user'],
    ];

    /** Category => [type, description, [subcategory => description]], a copy of the reference list for the demo user. */
    private const CATEGORIES = [
        'Utility'          => ['EXPENSE', 'Bill related', ['Rent Related' => 'For rent room', 'Home Related' => 'For family home', 'Monthly Bills' => 'Monthly bills']],
        'Transportation'   => ['EXPENSE', 'Vroom vroom', ['Digital Wallet' => 'Setel etc.', 'Fuel' => 'Fuel using cash or card', 'Maintenance' => 'Oil change or repair', 'Public Transport' => 'Ticket etc.']],
        'Food'             => ['EXPENSE', 'Anything you eat', ['Groceries' => 'Self - food stuff etc.', 'Family' => 'Treat family', 'Dine Out' => 'Eat outside']],
        'Insurance'        => ['EXPENSE', 'Monthly Insurance', ['Health' => 'Insurance for health', 'Life' => 'Insurance for life']],
        'Debt'             => ['EXPENSE', 'Expense loan', ['Credit Card' => 'Big purchase', 'Loan' => 'SPayLater', 'Mortgage' => 'House']],
        'Health & Fitness' => ['EXPENSE', 'Strong body', ['Sport' => 'Equipment', 'Medical Expenses' => 'Treatment', 'Wellness Programs' => 'Healthy community', 'Personal Care' => 'Hygiene']],
        'Entertainment'    => ['EXPENSE', 'Fun', ['Leisure' => 'Cost during outing', 'Hobbies' => 'Item collector etc.']],
        'Saving'           => ['EXPENSE', 'Financial security', ['Emergency Funds' => 'Unexpected expenses etc.', 'Retirement Savings' => 'Unexpected expenses etc.', 'Long Term saving goals' => 'Unexpected expenses etc.']],
        'Salary'           => ['INCOME', 'Salary by company', ['Company' => '', 'Other people transfer' => '']],
        'Offset'           => ['INCOME', 'offset', ['Offset' => 'offset']],
    ];

    /**
     * The personas as the login page shows them (local only).
     */
    public static function personas(): array
    {
        return collect(self::PERSONAS)
            ->map(fn (array $persona, string $email) => ['name' => $persona[0], 'email' => $email, 'role' => $persona[1], 'password' => self::PASSWORD])
            ->values()
            ->all();
    }

    public function run(): void
    {
        if (!app()->isLocal() && !app()->runningUnitTests()) {
            throw new RuntimeException('DemoSeeder only runs when APP_ENV=local.');
        }

        mt_srand(2026);

        $isNewDemo = !User::where('email', self::EMAIL)->exists();

        // Personas always end up with the shared password, also when they already existed.
        foreach (self::PERSONAS as $email => [$name]) {
            User::firstOrNew(['email' => $email])
                ->forceFill(['name' => $name, 'password' => self::PASSWORD, 'email_verified_at' => now()])
                ->save();
        }

        $this->ensurePasswordClient();

        if (!$isNewDemo) {
            $this->command?->info('Demo data already exists, personas refreshed.');

            return;
        }

        $user = User::where('email', self::EMAIL)->firstOrFail();

        $this->seedCategories($user);
        $this->seedFinance($user);
        $this->seedKpop($user);
        $this->seedWorkProjects($user);
    }

    /**
     * Only create a password-grant client when the configured one is missing (e.g. after migrate:fresh).
     */
    private function ensurePasswordClient(): void
    {
        $id = config('auth.passport_password_client_id');

        if ($id && Passport::clientModel()::whereKey($id)->exists()) {
            return;
        }

        $client = app(ClientRepository::class)->createPasswordGrantClient('Demo Password Grant Client', 'users', confidential: true);

        // After a fresh migrate the new client gets the configured id again, so keep the secret already in .env.
        // Passport hashes the secret on save and keeps the plain value in plainSecret.
        if (($secret = config('auth.passport_password_client_secret')) && (string) $client->id === (string) $id) {
            $client->forceFill(['secret' => $secret])->save();
        }

        $this->command?->info("Password grant client: PASSPORT_PASSWORD_CLIENT_ID={$client->id} PASSPORT_PASSWORD_CLIENT_SECRET={$client->plainSecret}");
    }

    private function seedCategories(User $user): void
    {
        foreach (self::CATEGORIES as $name => [$type, $description, $subcategories]) {
            $category = MoneyCategory::create(['name' => $name, 'type' => $type, 'description' => $description, 'user_id' => $user->id]);

            foreach ($subcategories as $subName => $subDescription) {
                $category->subCategory()->forceCreate(['name' => $subName, 'description' => $subDescription, 'user_id' => $user->id]);
            }
        }
    }

    private function seedFinance(User $user): void
    {
        $accounts = collect(['Maybank Savings', 'CIMB Current', 'Tabung Haji', 'Cash Wallet'])
            ->mapWithKeys(fn ($name) => [$name => MoneyAccount::create(['name' => $name, 'user_id' => $user->id])]);

        $categories = MoneyCategory::with('subCategory')->where('user_id', $user->id)->get()->keyBy('name');
        // Six full months plus the current one; the opening balances fall just before the dashboard trend.
        $start = now()->subMonthsNoOverflow(6)->startOfMonth();

        // Monthly salary and bills.
        for ($month = $start->copy()->startOfMonth(); $month <= now(); $month->addMonth()) {
            $this->pastTransaction($user, $accounts['Maybank Savings'], $categories['Salary'], 6800_00, $month->copy()->day(25)->setTime(9, 0), 'Monthly salary');
            $this->pastTransaction($user, $accounts['CIMB Current'], $categories['Utility'], mt_rand(180_00, 260_00), $month->copy()->day(5)->setTime(20, 15), 'TNB electricity bill');
            $this->pastTransaction($user, $accounts['CIMB Current'], $categories['Utility'], 129_00, $month->copy()->day(7)->setTime(21, 0), 'Unifi fibre');
            $this->pastTransaction($user, $accounts['Maybank Savings'], $categories['Insurance'], 210_00, $month->copy()->day(10)->setTime(8, 30), 'Takaful medical card');
        }

        // Day to day spending.
        $daily = [
            ['Food', 'Cash Wallet', [8_00, 35_00], ['Nasi lemak & teh tarik', 'Lunch at mamak', 'Grab Food dinner', 'Roti canai breakfast', 'Family dinner']],
            ['Transportation', 'CIMB Current', [10_00, 90_00], ['Petrol RON95', 'Touch n Go reload', 'Grab to KLCC', 'Parking Mid Valley']],
            ['Entertainment', 'CIMB Current', [15_00, 120_00], ['Netflix', 'Cinema GSC', 'Spotify Family', 'Bowling with friends']],
            ['Health & Fitness', 'Maybank Savings', [20_00, 150_00], ['Gym membership', 'Pharmacy', 'Badminton court']],
        ];

        for ($day = $start->copy(); $day <= now(); $day->addDay()) {
            foreach ($daily as [$category, $account, [$min, $max], $descriptions]) {
                if (mt_rand(1, 100) > ($category === 'Food' ? 85 : 22)) {
                    continue;
                }

                $this->transaction(
                    $user,
                    $accounts[$account],
                    $categories[$category],
                    mt_rand($min, $max),
                    $day->copy()->setTime(mt_rand(7, 22), mt_rand(0, 59)),
                    $descriptions[array_rand($descriptions)],
                );
            }
        }

        // Opening balances, then the usual monthly transfers after payday.
        $this->transaction($user, $accounts['Maybank Savings'], $categories['Offset'], 4200_00, $start->copy()->setTime(8, 0), 'Opening balance');
        $this->transaction($user, $accounts['CIMB Current'], $categories['Offset'], 900_00, $start->copy()->setTime(8, 0), 'Opening balance');
        $this->transaction($user, $accounts['Tabung Haji'], $categories['Offset'], 12500_00, $start->copy()->setTime(8, 0), 'Opening balance');
        $this->transaction($user, $accounts['Cash Wallet'], $categories['Offset'], 150_00, $start->copy()->setTime(8, 0), 'Opening balance');

        for ($month = $start->copy()->startOfMonth(); $month <= now(); $month->addMonth()) {
            $payday = $month->copy()->day(26)->setTime(12, 0);
            if ($payday->isFuture() || $payday < $start) {
                continue;
            }

            $this->transfer($user, $accounts['Maybank Savings'], $accounts['CIMB Current'], 1500_00, $payday);
            $this->transfer($user, $accounts['Maybank Savings'], $accounts['Cash Wallet'], 600_00, $payday);
            $this->transfer($user, $accounts['Maybank Savings'], $accounts['Tabung Haji'], 500_00, $payday);
        }

        foreach ($accounts as $account) {
            AccountBalance::rebuild($account, $start);
        }
    }

    private function pastTransaction(User $user, MoneyAccount $account, MoneyCategory $category, int $cents, Carbon $date, string $description): ?MoneyTransaction
    {
        return $date->isFuture() ? null : $this->transaction($user, $account, $category, $cents, $date, $description);
    }

    private function transaction(User $user, MoneyAccount $account, MoneyCategory $category, int $cents, Carbon $date, string $description): MoneyTransaction
    {
        $transaction = new MoneyTransaction();
        $transaction->amount = $cents;
        $transaction->transaction_date = $date;
        $transaction->description = $description;
        $transaction->money_account_id = $account->id;
        $transaction->money_category_id = $category->id;
        $transaction->money_subcategory_id = $category->subCategory->isNotEmpty() ? $category->subCategory->random()->id : null;
        $transaction->type = $category->type;
        $transaction->user_id = $user->id;
        $transaction->save();

        return $transaction;
    }

    private function transfer(User $user, MoneyAccount $from, MoneyAccount $to, int $cents, Carbon $date): void
    {
        $transfer = new MoneyTransfer();
        $transfer->source_account_id = $from->id;
        $transfer->target_account_id = $to->id;
        $transfer->amount = $cents;
        $transfer->transaction_date = $date;
        $transfer->description = "Transfer to {$to->name}";
        $transfer->user_id = $user->id;
        $transfer->save();

        foreach ([[FinanceTypeEnum::EXPENSE, $from], [FinanceTypeEnum::INCOME, $to]] as [$type, $account]) {
            $category = MoneyCategory::firstOrCreate(
                ['user_id' => $user->id, 'name' => 'Transfer', 'type' => $type],
                ['description' => 'Utilized for transfer module'],
            );

            $transaction = $this->transaction($user, $account, $category->load('subCategory'), $cents, $date, $transfer->description);
            $transaction->money_transfer_id = $transfer->id;
            $transaction->save();
        }
    }

    private function seedKpop(User $user): void
    {
        $catalog = [
            'aespa - Armageddon' => ['Superior', 'Zine', 'Poster'],
            'aespa - Whiplash'   => ['Digipack', 'Photobook'],
            'aespa - Drama'      => ['Scene', 'Sequence', 'Giant'],
            'IVE - Switch'       => ['Photobook', 'Digipack'],
        ];

        $palettes = [[[255, 120, 170], [120, 80, 220]], [[60, 200, 255], [40, 60, 160]], [[255, 190, 90], [230, 70, 90]], [[120, 230, 190], [30, 120, 140]]];
        $members = ['Karina', 'Giselle', 'Winter', 'Ningning'];
        $places = ['Shopee', 'Ktown4u', 'Pop-up store KL', 'Trade with friend', 'Weverse Shop'];

        $i = 0;
        foreach ($catalog as $eraName => $versions) {
            // Eras and versions are a shared catalog, so reuse them when they already exist.
            $era = KpopEra::where('name', $eraName)->first() ?? new KpopEra();
            $era->name = $eraName;
            $era->project_id ??= KpopEra::DEFAULT_PROJECT_ID;
            $era->save();

            foreach ($versions as $versionName) {
                $version = $era->versions()->where('name', $versionName)->first() ?? new KpopEraVersion();
                $version->name = $versionName;
                $version->kpop_era_id = $era->id;
                $version->project_id ??= KpopEra::DEFAULT_PROJECT_ID;
                $version->save();

                foreach (array_slice($members, 0, mt_rand(2, 4)) as $member) {
                    $artist = str_starts_with($eraName, 'IVE') ? ['Wonyoung', 'Yujin', 'Gaeul', 'Rei'][array_search($member, $members)] : $member;

                    $item = new KpopItem();
                    $item->artist_name = $artist;
                    $item->kpop_era_id = $era->id;
                    $item->kpop_era_version_id = $version->id;
                    $item->bought_price = mt_rand(8, 45) * 100 + [0, 50, 90][mt_rand(0, 2)];
                    $item->bought_place = $places[array_rand($places)];
                    $item->comment = mt_rand(0, 1) ? 'Mint condition, kept in toploader' : null;
                    $item->user_id = $user->id;
                    $item->project_id = KpopItem::DEFAULT_PROJECT_ID;
                    $item->save();

                    UploadedFile::store($item, KpopItem::FileTypePhotocardImage, $this->photocard($artist, $versionName, $palettes[$i++ % count($palettes)]), null, 85);
                }
            }
        }
    }

    private function photocard(string $artist, string $version, array $palette): HttpUploadedFile
    {
        [$from, $to] = $palette;
        $width = 330;
        $height = 510;
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y++) {
            $ratio = $y / $height;
            $color = imagecolorallocate(
                $image,
                (int) ($from[0] + ($to[0] - $from[0]) * $ratio),
                (int) ($from[1] + ($to[1] - $from[1]) * $ratio),
                (int) ($from[2] + ($to[2] - $from[2]) * $ratio),
            );
            imageline($image, 0, $y, $width, $y, $color);
        }

        $white = imagecolorallocatealpha($image, 255, 255, 255, 30);
        imagefilledellipse($image, (int) ($width / 2), 200, 170, 170, $white);
        $this->scaledText($image, strtoupper($artist[0]), 8, (int) ($width / 2), 200, [40, 30, 70], true);
        $this->scaledText($image, $artist, 3, 24, $height - 92, [255, 255, 255]);
        $this->scaledText($image, $version, 2, 26, $height - 46, [255, 255, 255]);

        $path = tempnam(sys_get_temp_dir(), 'pc').'.jpg';
        imagejpeg($image, $path, 90);
        imagedestroy($image);

        return new HttpUploadedFile($path, str($artist.' '.$version)->slug().'.jpg', 'image/jpeg', null, true);
    }

    private function scaledText(\GdImage $image, string $text, int $scale, int $x, int $y, array $rgb, bool $centered = false): void
    {
        $font = 5;
        $w = imagefontwidth($font) * strlen($text);
        $h = imagefontheight($font);
        $canvas = imagecreatetruecolor($w, $h);
        imagesavealpha($canvas, true);
        imagealphablending($canvas, false);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagestring($canvas, $font, 0, 0, $text, imagecolorallocate($canvas, ...$rgb));

        imagealphablending($image, true);
        $dw = $w * $scale;
        $dh = $h * $scale;
        $dx = $centered ? $x - intdiv($dw, 2) : $x;
        $dy = $centered ? $y - intdiv($dh, 2) : $y;
        imagecopyresampled($image, $canvas, $dx, $dy, 0, 0, $dw, $dh, $w, $h);
        imagedestroy($canvas);
    }

    private function seedWorkProjects(User $user): void
    {
        $projects = [
            ['HIES Portal Revamp', 'Unijaya', 'Rebuild the household income survey portal with Vue 3 and Laravel.'],
            ['Helpdesk Migration', 'RMS', 'Move the legacy helpdesk to the new ticketing platform.'],
            ['Tracker App', 'Personal', 'This app: finance, photocards and work notes in one place.'],
        ];

        // The persona users, by their role in the first project.
        $people = [
            ['aisyah@example.com', 'manager'],
            ['daniel@example.com', 'staff'],
            ['kumar@example.com', 'admin'],
        ];

        foreach ($projects as $index => [$name, $company, $description]) {
            $project = Project::create(['name' => $name, 'company' => $company, 'description' => $description, 'user_id' => $user->id]);

            foreach (array_slice($people, 0, 3 - $index) as [$email, $role]) {
                $project->members()->create(['user_id' => User::where('email', $email)->value('id'), 'role' => $role]);
            }

            foreach (array_slice($this->notes(), 0, 3 - $index) as $offset => [$title, $content, $summary]) {
                $note = $project->notes()->create([
                    'created_by'     => $user->id,
                    'title'          => $title,
                    'content'        => $content,
                    'ai_summary'     => $summary,
                    'summary_status' => MeetingNote::SUMMARY_DONE,
                    'file_path'      => tap('meeting_notes/'.Str::uuid().'.md', fn ($path) => Storage::disk(MeetingNote::DISK)->put($path, "# {$title}

{$content}
")),
                ]);
                $note->forceFill(['created_at' => now()->subDays(($offset + 1) * 6)])->save();
            }
        }
    }

    private function notes(): array
    {
        return [
            [
                'Sprint 14 planning',
                "Attendees: Hafiz, Aisyah, Daniel\nDiscussed login revamp and dashboard charts. Decided to drop IE support. Aisyah to prepare wireframes by Friday. Daniel to fix the export timeout.",
                "## Summary\nThe team planned sprint 14, focusing on the login revamp and dashboard charts.\n\n## Decisions\n- Drop Internet Explorer support\n- Ship charts behind a feature flag\n\n## Action items\n- [ ] Aisyah: prepare login wireframes (Friday)\n- [ ] Daniel: fix the Excel export timeout\n- [ ] Hafiz: review API pagination",
            ],
            [
                'Client UAT feedback',
                'Client reported slow report generation and confusing filter labels. Agreed to add loading states and rename filters.',
                "## Summary\nUAT surfaced performance and wording issues in the reports module.\n\n## Decisions\n- Rename the filter labels to match the client's terms\n\n## Action items\n- [ ] Kumar: profile report queries\n- [ ] Aisyah: update filter copy\n- [ ] Hafiz: add loading skeletons",
            ],
            [
                'Kickoff meeting',
                'Project scope, timeline (3 months) and communication channels were agreed.',
                "## Summary\nKickoff confirmed a three month timeline and weekly syncs on Monday.\n\n## Decisions\n- Weekly sync every Monday 10am\n\n## Action items\n- [ ] Hafiz: set up the repository and CI",
            ],
        ];
    }
}
