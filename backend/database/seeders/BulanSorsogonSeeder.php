<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\ApplianceItem;
use App\Models\AuditLog;
use App\Models\ChatMessage;
use App\Models\Customer;
use App\Models\ElectricityBill;
use App\Models\ExternalInstallationRequest;
use App\Models\ExternalRequestFile;
use App\Models\Faq;
use App\Models\InstallationSchedule;
use App\Models\Quotation;
use App\Models\QuotationRequest;
use App\Models\QuoteSession;
use App\Models\User;
use App\Services\Notifier;
use App\Services\SolarComputationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Demo data for the defense: customers across Sorsogon (most of them in
 * Bulan) with quotation requests at every stage, installation schedules,
 * external installation requests, inbox conversations, notifications, audit
 * logs, FAQs and quote-builder visits for the analytics page.
 *
 * Every quotation is computed by SolarComputationService, so package sizes,
 * prices and savings match what the app itself would produce. Dates are
 * spread over the last six months relative to today.
 *
 * Fictional people; @example.com emails. All customer passwords: password123
 *
 * Run:   php artisan demo:seed           (first time)
 *        php artisan demo:seed --fresh   (wipe the demo records and reseed)
 *
 * Demo records are recognised by the markers below, so `demo:seed --fresh`
 * (App\Console\Commands\SeedDemoData) can remove them without touching real
 * accounts.
 */
class BulanSorsogonSeeder extends Seeder
{
    private const PASSWORD = 'password123';

    /** Every demo account and external request uses this email domain */
    public const EMAIL_DOMAIN = '@example.com';

    /** Audit logs written by the seeder (the Audit page doesn't show it) */
    public const AUDIT_MARKER = 'demo-seeder';

    /** First block of every demo quote-session UUID (still a valid UUID) */
    public const SESSION_PREFIX = 'de70de70';

    private const TECHNICIANS = ['Jerome Gile', 'Mark Esplana', 'Ramil Golla'];

    // Oldest sign-up first. Barangays come from App\Support\SorsogonBarangays.
    private const CUSTOMERS = [
        // name, town, barangay, purok, mobile, load profile, story
        ['Maria Luz Gerona',    'Bulan',         'Zone II Poblacion', 3, '+639171234501', 'household', 'installed'],
        ['Teresita Gillego',    'Bulan',         'Zone IV Poblacion', 1, '+639171234520', 'aircon',    'installed'],
        ['Ramon Golpeo',        'Bulan',         'Bical',             1, '+639171234502', 'aircon',    'scheduled'],
        ['Lorna Ditan',         'Gubat',         'Ariman',            2, '+639171234513', 'aircon',    'installed'],
        ['Benjamin Gabarda',    'Barcelona',     'Poblacion Sur',     2, '+639171234521', 'household', 'installed'],
        ['Jocelyn Dioneda',     'Bulan',         'Butag',             4, '+639171234503', 'store',     'in_progress'],
        ['Eduardo Grajo',       'Bulan',         'Calomagon',         2, '+639171234504', 'pump',      'approved'],
        ['Marites Gallarte',    'Bulan',         'Fabrica',           3, '+639171234522', 'store',     'installed'],
        ['Felipe Hamor',        'Sorsogon City', 'Bibincahan',        5, '+639171234514', 'household', 'adjusted'],
        ['Ana Marie Gallanosa', 'Bulan',         'Cadandanan',        5, '+639171234505', 'cooking',   'delayed'],
        ['Rosario Lagatuz',     'Casiguran',     'Central',           1, '+639171234515', 'cooking',   'installed'],
        ['Alfredo Jasareno',    'Donsol',        'Dancalan',          4, '+639171234523', 'pump',      'rejected'],
        ['Rowena Labalan',      'Bulan',         'Marinab',           3, '+639171234509', 'store',     'rejected'],
        ['Dante Escandor',      'Juban',         'Calateo',           3, '+639171234516', 'small',     'scheduled'],
        ['Nenita Grageda',      'Bulan',         'Taromata',          2, '+639171234524', 'cooking',   'adjusted'],
        ['Jun Gamos',           'Bulan',         'Obrero',            4, '+639171234510', 'pump',      'rejected'],
        ['Noel Gonzaga',        'Bulan',         'Somagongsong',      7, '+639171234512', 'small',     'installed'],
        ['Carmelita Gamba',     'Bulusan',       'San Roque',         1, '+639171234526', 'household', 'installed'],
        ['Imelda Bonaobra',     'Castilla',      'Burabod',           2, '+639171234517', 'store',     'cancelled'],
        ['Ernesto Hagos',       'Pilar',         'Dao',               5, '+639171234525', 'small',     'installed'],
        ['Wilfredo Ferreras',   'Matnog',        'Balocawe',          6, '+639171234518', 'household', 'installed'],
        ['Rogelio Garduque',    'Bulan',         'Otavi',             3, '+639171234527', 'aircon',    'scheduled'],
        ['Rodel Lasala',        'Bulan',         'Gate',              2, '+639171234506', 'small',     'installed'],
        ['Cristina Gacis',      'Bulan',         'Inararan',          6, '+639171234507', 'aircon',    'scheduled'],
        ['Josefina Fruelda',    'Magallanes',    'Poblacion',         2, '+639171234528', 'small',     'adjusted'],
        ['Arnel Furio',         'Bulan',         'Jamorawon',         1, '+639171234508', 'household', 'pending'],
        ['Liza Estrella',       'Bulan',         'San Francisco',     2, '+639171234511', 'cooking',   'approved'],
        ['Victor Gamay',        'Bulan',         'Sagrada',           4, '+639171234529', 'store',     'pending'],
        ['Gerardo Fajardo',     'Irosin',        'Bolos',             4, '+639171234519', 'pump',      'pending'],
        ['Melba Esquilona',     'Santa Magdalena', 'San Roque',       1, '+639171234530', 'cooking',   'pending'],
    ];

    private const REJECTION_REASONS = [
        'Roof structure needs a site inspection before we can quote a system this size.',
        'Customer asked to postpone the project until next year.',
    ];

    private const FAQS = [
        [
            'How long does a solar installation take?',
            'Most home systems are installed in one to two days. We confirm the date and time with you once your quotation is approved, and bad weather can move it by a few days.',
            'installation, schedule, duration, days',
        ],
        [
            'Do you install outside Sorsogon?',
            'Not yet. We currently serve all 15 towns of Sorsogon, from Sorsogon City to Matnog. Requests from outside the province cannot be accepted for now.',
            'location, area, sorsogon, coverage',
        ],
        [
            'What is a hybrid solar system?',
            'A hybrid system uses solar panels during the day and stores extra energy in a battery for the night. It stays connected to SORECO, so you still have power on cloudy days.',
            'hybrid, battery, grid, soreco',
        ],
        [
            'How is my quotation computed?',
            'The quote builder adds up the watts and hours of your appliances, then picks the inverter, number of panels and battery that cover your day and night use. Your last electricity bills are used to estimate your monthly savings.',
            'price, quotation, computation, estimate',
        ],
        [
            'Can I install materials I bought from another company?',
            'Yes. Use the external installation request form, upload the quotation from your supplier, and pick your preferred installation date. We will review it and confirm the schedule.',
            'external, other company, materials, installation only',
        ],
        [
            'Can I cancel my quotation request?',
            'You can cancel from My Quotations while the request is waiting for review, or after approval until the installation starts.',
            'cancel, quotation, refund',
        ],
    ];

    private SolarComputationService $engine;

    private Admin $admin;

    private User $adminUser;

    /** Anything the seeder notifies is created after this moment */
    private Carbon $runStart;

    /** Customer user ids by story, for the inbox conversations */
    private array $customersByStory = [];

    public function run(): void
    {
        if (User::where('email', $this->email(self::CUSTOMERS[0][0]))->exists()) {
            $this->command?->warn('Demo data is already seeded — run `php artisan demo:seed --fresh` to replace it.');
            return;
        }

        $this->runStart = now()->subSecond();
        $this->engine = app(SolarComputationService::class);
        $this->admin = $this->ensureAdmin();
        $this->adminUser = $this->admin->user;

        $count = count(self::CUSTOMERS);
        foreach (self::CUSTOMERS as $i => [$name, $town, $barangay, $purok, $mobile, $profile, $story]) {
            // Oldest customers first, spread across the last six months.
            // Sign-ups speed up over time (a third of them in the last
            // month), so the Analytics page has recent activity to show.
            $joined = now()->subDays((int) round(5 + 170 * (($count - $i) / $count) ** 1.6))->setTime(9 + $i % 8, 15);
            $this->seedCustomer($i, $name, $town, $barangay, $purok, $mobile, $profile, $story, $joined);
        }

        $this->seedExternalRequests();
        $this->seedConversations();
        $this->seedAbandonedGuestVisits();
        $this->seedFaqs();

        $this->command?->info("Seeded {$count} demo customers across Sorsogon (password: " . self::PASSWORD . ').');
    }

    // ------------------------------------------------------------------
    // Admin
    // ------------------------------------------------------------------

    /**
     * Uses the first existing admin; creates one only on an empty database.
     */
    private function ensureAdmin(): Admin
    {
        $user = User::where('role', 'admin')->orderBy('id')->first();

        if (! $user) {
            $user = User::create([
                'name' => 'TataMawing Admin',
                'email' => 'admin@tatamawing.test',
                'password' => Hash::make(self::PASSWORD),
                'role' => 'admin',
            ]);
            $this->command?->info('Created admin: admin@tatamawing.test / ' . self::PASSWORD);
        }

        return $user->admin()->firstOrCreate(['user_id' => $user->id], ['department' => 'Operations']);
    }

    // ------------------------------------------------------------------
    // Customers and their quotations
    // ------------------------------------------------------------------

    private function seedCustomer(int $i, string $name, string $town, string $barangay, int $purok, string $mobile, string $profile, string $story, Carbon $joined): void
    {
        $address = "Purok {$purok}, Brgy. {$barangay}, {$town}, Sorsogon";

        $user = User::create([
            'name' => $name,
            'email' => $this->email($name),
            'password' => Hash::make(self::PASSWORD),
            'role' => 'customer',
        ]);
        $user->forceFill(['created_at' => $joined, 'updated_at' => $joined, 'email_verified_at' => $joined])->save();

        $customer = Customer::create([
            'user_id' => $user->id,
            'contact_number' => $mobile,
            'address' => $address,
            'install_location' => $address,
        ]);
        $customer->forceFill(['created_at' => $joined, 'updated_at' => $joined])->save();

        $this->customersByStory[$story][] = $user;

        // The quotation is requested a few days after signing up
        $submitted = $joined->copy()->addDays(1 + $i % 4)->addHours(2);
        $bills = $this->bills($profile, $submitted, withKwh: $i % 2 === 0);
        $request = $this->createQuotationRequest($customer, $profile, $bills, $submitted, $town, $barangay, $purok);

        $this->audit($user, 'quotation_created', 'Created a quotation request for admin review.',
            QuotationRequest::class, $request->id, 'Quotation Request #' . $request->id, [], $submitted);
        $this->notifyAt($submitted, fn () => Notifier::newQuotationRequest($request));

        // How they reached the quote builder: two out of three started as guests
        $this->seedConvertedSession($user, $request, $submitted, startedAsGuest: $i % 3 !== 2);

        $this->applyStory($i, $user, $request, $story, $submitted);
    }

    private function createQuotationRequest(Customer $customer, string $profile, array $bills, Carbon $submitted, string $town, string $barangay, int $purok): QuotationRequest
    {
        $rows = $this->applianceRows($profile);

        // Pick what the Step 3 defaults would be: the recommended package,
        // its recommended panel count, and the recommended battery
        $load = $this->engine->computeLoad($rows);
        $package = SolarComputationService::PACKAGES[$this->engine->recommendPackageIndex($load['inverter_size_w'])];
        $panels = $this->engine->recommendPanelCount($load['inverter_size_w'], $package);
        $battery = SolarComputationService::BATTERIES[$this->engine->recommendBatteryIndex($load['total_night_wh'])];

        $result = $this->engine->evaluate($rows, $package['kw'], $panels, $battery['ah'], $bills);

        $request = QuotationRequest::create([
            'customer_id' => $customer->id,
            'solar_system_type' => 'hybrid',
            'monthly_bill' => $bills[0]['amount'] ?? null,
            'submission_date' => $submitted->toDateString(),
            'status' => 'pending',
            // Installation site, as entered at the top of the quote builder
            'install_purok' => "Purok {$purok}",
            'install_barangay' => $barangay,
            'install_municipality' => $town,
            'install_province' => 'Sorsogon',
        ]);
        $request->forceFill(['created_at' => $submitted, 'updated_at' => $submitted])->save();

        foreach ($rows as $i => $row) {
            $computed = $result['load']['rows'][$i];
            ApplianceItem::create([
                'quotation_request_id' => $request->id,
                'appliance_name' => $computed['name'],
                'appliance_type' => $row['appliance_type'],
                'hp' => $computed['uses_hp'] ? $row['hp'] : null,
                'wattage' => (int) round($computed['watts']),
                'quantity' => $computed['qty'],
                'usage_hours_per_day' => $computed['day_hours'] + $computed['night_hours'],
                'day_from' => $row['day_from'] ?? null,
                'day_to' => $row['day_to'] ?? null,
                'night_from' => $row['night_from'] ?? null,
                'night_to' => $row['night_to'] ?? null,
                'day_wh' => $computed['day_wh'],
                'night_wh' => $computed['night_wh'],
            ]);
        }

        foreach ($bills as $i => $bill) {
            ElectricityBill::create([
                'quotation_request_id' => $request->id,
                'sequence' => $i + 1,
                'billing_month' => $bill['billing_month'] . '-01',
                'amount' => $bill['amount'],
                'kwh' => $bill['kwh'],
            ]);
        }

        $this->engine->save($request, $result);

        return $request;
    }

    /**
     * Moves the request to where its story ends: approved (with or without
     * a schedule at some status, or with an adjusted price), rejected,
     * cancelled by the customer, or still pending.
     */
    private function applyStory(int $i, User $customerUser, QuotationRequest $request, string $story, Carbon $submitted): void
    {
        if ($story === 'pending') {
            return;
        }

        $reviewed = $submitted->copy()->addDays(2 + $i % 3)->setTime(10, 30);
        $label = 'Quotation Request #' . $request->id;

        if ($story === 'cancelled') {
            // The customer changed their mind while it was waiting for review
            $cancelled = $submitted->copy()->addDay()->setTime(19, 5);
            $reason = 'We decided to wait until after the rainy season.';
            $request->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => $cancelled,
                'cancellation_reason' => $reason,
                'updated_at' => $cancelled,
            ])->save();

            $this->audit($customerUser, 'quotation_cancelled', 'Cancelled their quotation request.',
                QuotationRequest::class, $request->id, $label, ['reason' => $reason], $cancelled);
            $this->notifyAt($cancelled, fn () => Notifier::quotationCancelled($request, false));
            return;
        }

        if ($story === 'rejected') {
            $reason = self::REJECTION_REASONS[$i % 2];
            $request->update(['status' => 'rejected', 'notes' => $reason]);
            $request->forceFill(['updated_at' => $reviewed])->save();

            $this->audit($this->adminUser, 'quotation_rejected', 'Rejected quotation request.',
                QuotationRequest::class, $request->id, $label, ['rejection_reason' => $reason], $reviewed);
            $this->notifyAt($reviewed, fn () => Notifier::quotationRejected($request));
            return;
        }

        // Approved: the computed price plus labour and delivery. For the
        // 'adjusted' story the admin gave about 5% off the system price.
        $cost = (float) $request->solarComputation->estimated_cost;
        $adjusted = $story === 'adjusted' ? round($cost * 0.95 / 100) * 100 : $cost;
        $labor = 15000 + ($i % 3) * 2500;
        $transport = $request->install_municipality === 'Bulan' ? 3500 : 5000;
        $total = $adjusted + $labor + $transport;

        $request->update(['status' => 'approved']);
        $request->forceFill(['updated_at' => $reviewed])->save();

        $quotation = Quotation::create([
            'quotation_request_id' => $request->id,
            'approved_by_admin_id' => $this->admin->id,
            'approval_date' => $reviewed->toDateString(),
            'adjusted_cost' => $adjusted,
            'labor_fee' => $labor,
            'transportation_fee' => $transport,
            'total_amount' => $total,
        ]);
        $quotation->forceFill(['created_at' => $reviewed, 'updated_at' => $reviewed])->save();

        $this->audit($this->adminUser, 'quotation_approved', 'Approved quotation request.',
            QuotationRequest::class, $request->id, $label, [
                'adjusted_cost' => $adjusted,
                'labor_fee' => $labor,
                'transportation_fee' => $transport,
                'total_amount' => $total,
            ], $reviewed);
        $this->notifyAt($reviewed, fn () => Notifier::quotationApproved($quotation));

        if (in_array($story, ['approved', 'adjusted'], true)) {
            return; // Waiting to be scheduled
        }

        [$date, $status] = match ($story) {
            // A completed installation must be in the past
            'installed' => [$reviewed->copy()->addDays(18)->min(now()->subDays(2)->startOfDay()), 'completed'],
            'in_progress' => [now()->startOfDay(), 'in_progress'],
            'delayed' => [now()->subDays(3)->startOfDay(), 'delayed'],
            default => [now()->addDays(4 + $i % 10), 'scheduled'],
        };

        // Booked a day after approval; the status changed on the day itself
        $booked = $reviewed->copy()->addDay()->setTime(9, 0);

        $schedule = InstallationSchedule::create([
            'quotation_id' => $quotation->id,
            'scheduled_date' => $date->toDateString(),
            'scheduled_time' => ['08:00', '09:00', '13:00'][$i % 3],
            'assigned_technician' => self::TECHNICIANS[$i % count(self::TECHNICIANS)],
            'status' => 'scheduled',
            'notes' => null,
        ]);
        $schedule->forceFill(['created_at' => $booked, 'updated_at' => $booked])->save();

        $scheduleLabel = 'Installation Schedule #' . $schedule->id;
        $this->audit($this->adminUser, 'installation_schedule_created', 'Created an installation schedule.',
            InstallationSchedule::class, $schedule->id, $scheduleLabel,
            ['scheduled_date' => $schedule->scheduled_date, 'scheduled_time' => $schedule->scheduled_time], $booked);
        $this->notifyAt($booked, fn () => Notifier::installationScheduled($schedule, true));

        if ($status === 'scheduled') {
            return;
        }

        $changed = $date->copy()->setTime($status === 'completed' ? 16 : 8, 30)->min(now()->subMinutes(10));
        $schedule->forceFill([
            'status' => $status,
            'notes' => $status === 'delayed' ? "Waiting for clear weather — rain all week in {$request->install_municipality}." : null,
            'updated_at' => $changed,
        ])->save();

        $this->audit($this->adminUser, 'installation_schedule_status_updated', 'Updated an installation schedule status.',
            InstallationSchedule::class, $schedule->id, $scheduleLabel, ['status' => $status], $changed);
        $this->notifyAt($changed, fn () => Notifier::installationStatusChanged($schedule));
    }

    // ------------------------------------------------------------------
    // External installation requests (people who bought elsewhere)
    // ------------------------------------------------------------------

    private function seedExternalRequests(): void
    {
        $pdf = $this->placeholderQuotationPdf();

        $requests = [
            // name, town, barangay, purok, phone, company, status, days ago
            ['Teresa Grafil',  'Bulan',         'Fabrica', 2, '09171234521', 'Bicol Sunlight Energy', 'pending_review', 40],
            ['Victor Gilana',  'Gubat',         'Bulacao', 5, '09171234522', 'Sorsogon Solar Supply', 'confirmed',      70],
            ['Glenda Lopez',   'Bulan',         'Otavi',   1, '09171234523', 'Bicol Sunlight Energy', 'rejected',       100],
            ['Benjie Gerilla', 'Bulan',         'Lajong',  3, '09171234524', 'SunVolt Legazpi',       'pending_review', 6],
            ['Mila Grajo',     'Sorsogon City', 'Balete',  4, '09171234525', 'Sorsogon Solar Supply', 'pending_review', 130],
        ];

        foreach ($requests as $i => [$name, $town, $barangay, $purok, $phone, $company, $status, $daysAgo]) {
            $created = now()->subDays($daysAgo)->setTime(14, 10);
            $reviewed = $created->copy()->addDay()->setTime(10, 0);
            $preferred = $created->copy()->addDays(14);

            $request = ExternalInstallationRequest::create([
                'name' => $name,
                'email' => $this->email($name),
                'phone' => $phone,
                'address' => "Purok {$purok}, Brgy. {$barangay}, {$town}, Sorsogon",
                'install_purok' => "Purok {$purok}",
                'install_barangay' => $barangay,
                'install_municipality' => $town,
                'install_province' => 'Sorsogon',
                'preferred_installation_date' => $preferred->toDateString(),
                'other_company_name' => $company,
                'status' => $status,
            ]);
            $request->forceFill(['created_at' => $created, 'updated_at' => $created])->save();

            // Stored in the database like real uploads, so "View quotation"
            // also works on Render, whose disk is wiped on every deploy
            ExternalRequestFile::create([
                'external_installation_request_id' => $request->id,
                'original_name' => Str::slug($company) . '-quotation.pdf',
                'mime_type' => 'application/pdf',
                'size' => strlen($pdf),
                'content' => base64_encode($pdf),
            ]);

            $this->notifyAt($created, fn () => Notifier::newExternalRequest($request));
            $label = 'External Installation Request #' . $request->id;

            if ($status === 'rejected') {
                $reason = 'The uploaded quotation does not list the panel and inverter models.';
                $request->update([
                    'reviewed_by_admin_id' => $this->admin->id,
                    'reviewed_at' => $reviewed,
                    'rejection_reason' => $reason,
                ]);
                $this->audit($this->adminUser, 'external_installation_rejected', 'Rejected external installation request.',
                    ExternalInstallationRequest::class, $request->id, $label, ['rejection_reason' => $reason], $reviewed);
            } elseif ($status === 'confirmed') {
                $schedule = InstallationSchedule::create([
                    'scheduled_date' => $preferred->toDateString(),
                    'scheduled_time' => '09:00',
                    'assigned_technician' => self::TECHNICIANS[$i % count(self::TECHNICIANS)],
                    'status' => $preferred->isPast() ? 'completed' : 'scheduled',
                    'notes' => 'Installation service only — customer supplied the materials.',
                ]);
                $schedule->forceFill(['created_at' => $reviewed, 'updated_at' => $reviewed])->save();
                $request->update([
                    'reviewed_by_admin_id' => $this->admin->id,
                    'reviewed_at' => $reviewed,
                    'installation_schedule_id' => $schedule->id,
                ]);
                $this->audit($this->adminUser, 'external_installation_confirmed', 'Confirmed external installation request.',
                    ExternalInstallationRequest::class, $request->id, $label,
                    ['scheduled_date' => $schedule->scheduled_date, 'scheduled_time' => $schedule->scheduled_time], $reviewed);
            }
        }
    }

    /**
     * A small one-page PDF so "View quotation" works for the demo requests.
     */
    private function placeholderQuotationPdf(): string
    {
        $text = 'Sample external quotation (demo data)';
        $stream = "BT /F1 18 Tf 60 760 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $n => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($n + 1) . " 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return $pdf;
    }

    // ------------------------------------------------------------------
    // Inbox conversations
    // ------------------------------------------------------------------

    /**
     * A few chats with the shop. The newest one ends with a customer
     * message the admin hasn't read yet, so the inbox shows a badge.
     */
    private function seedConversations(): void
    {
        $threads = [
            ['installed', 0, 20, [
                ['c', 'Good morning po! The panels are working well, our bill dropped a lot this month.'],
                ['a', 'Salamat po, Ma\'am! Glad to hear that. Message us anytime if you need a check-up.'],
                ['c', 'Will do. Thank you to the team!'],
            ]],
            ['scheduled', 0, 4, [
                ['c', 'Hello, what time will the technicians arrive on our installation day?'],
                ['a', 'Hi Sir! They will be there in the morning, around the time shown on your schedule page. We will text you when they leave the shop.'],
                ['c', 'Okay, salamat. Someone will be at the house.'],
            ]],
            ['approved', 0, 2, [
                ['c', 'Good afternoon. My quotation was approved — when can you schedule the installation?'],
                ['a', 'Good afternoon! We can do it next week. We will post the date on your Schedule page shortly.'],
            ]],
            ['pending', -1, 0, [
                ['c', 'Hi! I submitted a quotation request. Can I add one more aircon before you review it?'],
                ['c', 'It is a 1 HP inverter type, used at night only.'],
            ]],
        ];

        foreach ($threads as [$story, $pick, $daysAgo, $messages]) {
            $customers = $this->customersByStory[$story] ?? [];
            $customer = $pick < 0 ? end($customers) : ($customers[$pick] ?? null);
            if (! $customer) {
                continue;
            }

            $at = now()->subDays($daysAgo)->setTime(9, 20)->min(now()->subMinutes(40));
            $last = count($messages) - 1;

            foreach ($messages as $n => [$from, $text]) {
                $fromCustomer = $from === 'c';
                // Everything is read except the customer's messages in the newest chat
                $unread = $daysAgo === 0 && $fromCustomer;

                $message = ChatMessage::create([
                    'sender_id' => $fromCustomer ? $customer->id : $this->adminUser->id,
                    'receiver_id' => $fromCustomer ? $this->adminUser->id : $customer->id,
                    'message' => $text,
                    'type' => ChatMessage::TYPE_TEXT,
                    'read_at' => $unread ? null : $at->copy()->addMinutes(3),
                ]);
                $message->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

                if ($n < $last) {
                    $at = $at->copy()->addMinutes(7 + $n * 4);
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // Quote-builder visits (analytics)
    // ------------------------------------------------------------------

    private function seedConvertedSession(User $user, QuotationRequest $request, Carbon $submitted, bool $startedAsGuest): void
    {
        $started = $submitted->copy()->subHours($startedAsGuest ? 26 : 1);

        $session = QuoteSession::create([
            'session_id' => $this->sessionId(),
            'started_as_guest' => $startedAsGuest,
            'furthest_step' => 3,
            'requested_at' => $startedAsGuest ? $started->copy()->addMinutes(12) : $submitted,
            'user_id' => $user->id,
            'signed_in_at' => $startedAsGuest ? $submitted->copy()->subMinutes(5) : null,
            'quotation_request_id' => $request->id,
            'converted_at' => $submitted,
        ]);
        $session->forceFill(['created_at' => $started, 'updated_at' => $submitted])->save();
    }

    /**
     * Guests who used the quote builder but never signed in. Most saw the
     * price (Step 3); some stopped at Steps 1–2.
     *
     * Every day of the last six months has visits: about 1–2 a day at the
     * start, growing to about 5–6 a day now, a little busier on weekends.
     * That is roughly 600 visits, so every period on the Analytics page
     * (7, 30, 90 and 365 days) shows a full chart.
     */
    private function seedAbandonedGuestVisits(): void
    {
        $rows = [];

        // Up to yesterday, so no visit is in the future
        for ($daysAgo = 180; $daysAgo >= 1; $daysAgo--) {
            $day = now()->subDays($daysAgo);
            $visits = 1 + intdiv(180 - $daysAgo, 45) + ($day->isWeekend() ? 1 : 0) + ($daysAgo % 3 === 0 ? 1 : 0);

            for ($v = 0; $v < $visits; $v++) {
                $n = count($rows);
                $at = $day->copy()->setTime(7 + ($n * 5) % 15, ($n * 17) % 60);
                $step = [3, 3, 1, 3, 2, 3, 1, 3, 2, 3][$n % 10];
                $requested = $step === 3 && $n % 3 === 0;

                $rows[] = [
                    'session_id' => $this->sessionId(),
                    'started_as_guest' => true,
                    'furthest_step' => $step,
                    'requested_at' => $requested ? $at->copy()->addMinutes(9) : null,
                    'created_at' => $at,
                    'updated_at' => $at->copy()->addMinutes(10),
                ];
            }
        }

        // Saved in batches: one query per 200 visits instead of two per visit,
        // which matters on a remote database
        foreach (array_chunk($rows, 200) as $batch) {
            QuoteSession::insert($batch);
        }
    }

    // ------------------------------------------------------------------
    // FAQs
    // ------------------------------------------------------------------

    /**
     * Only on a database without FAQs; real ones written by the admin are
     * never replaced (and `demo:seed --fresh` never deletes FAQs).
     */
    private function seedFaqs(): void
    {
        if (Faq::exists()) {
            return;
        }

        foreach (self::FAQS as $n => [$question, $answer, $keywords]) {
            $at = now()->subDays(170 - $n)->setTime(15, 0);
            $faq = Faq::create([
                'question' => $question,
                'answer' => $answer,
                'keywords' => $keywords,
                'created_by' => $this->admin->id,
            ]);
            $faq->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }
    }

    // ------------------------------------------------------------------
    // Audit logs and notifications, dated to when the action "happened"
    // ------------------------------------------------------------------

    /**
     * Same rows AuditLogger writes from the real controllers. AuditLogger
     * itself needs a signed-in user, so the seeder writes them directly.
     */
    private function audit(User $actor, string $action, string $description, string $targetType, int $targetId, string $targetLabel, array $metadata, Carbon $at): void
    {
        $log = AuditLog::create([
            'action' => $action,
            'actor_type' => User::class,
            'actor_id' => $actor->id,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_label' => $targetLabel,
            'description' => $description,
            'metadata' => $metadata,
            'ip_address' => null,
            'user_agent' => self::AUDIT_MARKER,
        ]);
        $log->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
    }

    /**
     * Sends through the real Notifier (same wording as the app), then moves
     * the new rows back to when it happened. Notifications older than five
     * days are marked read, so only recent ones show as unread in the bell.
     */
    private function notifyAt(Carbon $at, callable $send): void
    {
        $send();

        $at = $at->copy()->min(now()->subMinutes(5));

        DB::table('notifications')
            ->where('created_at', '>=', $this->runStart)
            ->update([
                'created_at' => $at,
                'updated_at' => $at,
                'read_at' => $at->lt(now()->subDays(5)) ? $at->copy()->addHours(3) : null,
            ]);
    }

    // ------------------------------------------------------------------
    // Appliance lists and bills
    // ------------------------------------------------------------------

    /**
     * Typical Sorsogon households. Hours use the engine's scale: day 8–16,
     * night 16–32 (01:00 = 25, 08:00 = 32).
     */
    private function applianceRows(string $profile): array
    {
        $fridge = ['appliance_type' => 'freezer', 'watts' => 120, 'qty' => 1, 'day_from' => 8, 'day_to' => 16, 'night_from' => 16, 'night_to' => 32];
        $lights = ['appliance_type' => 'other', 'custom_name' => 'LED lights', 'watts' => 10, 'qty' => 8, 'night_from' => 18, 'night_to' => 23];
        $tv = ['appliance_type' => 'other', 'custom_name' => 'Television', 'watts' => 90, 'qty' => 1, 'night_from' => 18, 'night_to' => 22];
        $fans = ['appliance_type' => 'other', 'custom_name' => 'Electric fan', 'watts' => 50, 'qty' => 2, 'day_from' => 10, 'day_to' => 16];

        return match ($profile) {
            'small' => [$fridge, $lights, $fans],
            'household' => [$fridge, $lights, $tv, $fans,
                ['appliance_type' => 'other', 'custom_name' => 'Washing machine', 'watts' => 450, 'qty' => 1, 'day_from' => 9, 'day_to' => 10]],
            'aircon' => [$fridge, $lights, $tv,
                ['appliance_type' => 'aircon', 'hp' => 1, 'qty' => 1, 'night_from' => 22, 'night_to' => 28]],
            'store' => [
                ['appliance_type' => 'freezer', 'watts' => 150, 'qty' => 2, 'day_from' => 8, 'day_to' => 16, 'night_from' => 16, 'night_to' => 32],
                ['appliance_type' => 'other', 'custom_name' => 'Store lights', 'watts' => 15, 'qty' => 6, 'night_from' => 17, 'night_to' => 22],
                $tv],
            'pump' => [$fridge, $lights, $fans,
                ['appliance_type' => 'water_pump', 'hp' => 1, 'qty' => 1, 'day_from' => 8, 'day_to' => 9]],
            'cooking' => [$fridge, $lights, $tv,
                ['appliance_type' => 'induction_cooker', 'watts' => 1500, 'qty' => 1, 'day_from' => 11, 'day_to' => 12, 'night_from' => 17, 'night_to' => 18]],
        };
    }

    /**
     * Two recent bills sized to the household's load. Half the customers
     * also know the kWh (so their own rate is used).
     */
    private function bills(string $profile, Carbon $submitted, bool $withKwh): array
    {
        $monthlyKwh = ['small' => 95, 'household' => 160, 'aircon' => 290, 'store' => 250, 'pump' => 120, 'cooking' => 175][$profile];
        $rate = 12.4;

        return array_map(function ($n) use ($monthlyKwh, $rate, $submitted, $withKwh) {
            $kwh = $monthlyKwh + ($n === 0 ? 8 : -6);
            return [
                'billing_month' => $submitted->copy()->subMonths($n + 1)->format('Y-m'),
                'amount' => round($kwh * $rate, 2),
                'kwh' => $withKwh ? $kwh : null,
            ];
        }, [0, 1]);
    }

    private function email(string $name): string
    {
        return Str::of($name)->lower()->replace(' ', '.')->append(self::EMAIL_DOMAIN)->toString();
    }

    private function sessionId(): string
    {
        return self::SESSION_PREFIX . substr((string) Str::uuid(), 8);
    }
}
