<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ExternalInstallationRequest;
use App\Models\InstallationSchedule;
use App\Models\QuotationRequest;
use App\Models\QuoteSession;
use App\Models\User;
use Database\Seeders\BulanSorsogonSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BulanSorsogonSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_bulan_customers_with_quotations_at_every_stage(): void
    {
        Storage::fake();

        $this->seed(BulanSorsogonSeeder::class);

        $this->assertSame(1, User::where('role', 'admin')->count());
        $this->assertSame(30, Customer::count());
        // Most live in Bulan; the rest are spread over other Sorsogon towns
        $this->assertSame(17, Customer::where('address', 'like', '%Bulan, Sorsogon')->count());
        $this->assertSame(30, Customer::where('address', 'like', '%, Sorsogon')->count());

        // Every request was computed by the engine, savings included
        $this->assertSame(30, QuotationRequest::whereHas('solarComputation', fn ($q) => $q->whereNotNull('monthly_savings'))->count());
        $this->assertSame(4, QuotationRequest::where('status', 'pending')->count());
        $this->assertSame(22, QuotationRequest::where('status', 'approved')->count());
        $this->assertSame(3, QuotationRequest::where('status', 'rejected')->count());
        $this->assertSame(1, QuotationRequest::where('status', 'cancelled')->count());

        // Schedules: 17 for approved quotations (five are still waiting) + 1 for a confirmed external request
        $this->assertSame(18, InstallationSchedule::count());
        $this->assertFalse(InstallationSchedule::where('status', 'completed')->where('scheduled_date', '>', now())->exists());

        // External quotations are stored in the database, nothing on disk
        $this->assertSame(5, ExternalInstallationRequest::count());
        $this->assertSame(5, ExternalInstallationRequest::has('quotationFile')->count());
        $this->assertEmpty(Storage::allFiles());

        // Analytics: 30 converted visits plus abandoned guest visits, none in the future
        $this->assertSame(30, QuoteSession::whereNotNull('converted_at')->count());
        $this->assertGreaterThan(40, QuoteSession::whereNull('converted_at')->count());
        $this->assertFalse(QuoteSession::where('created_at', '>', now())->exists());
    }

    public function test_running_twice_does_not_duplicate(): void
    {
        Storage::fake();

        $this->seed(BulanSorsogonSeeder::class);
        $this->seed(BulanSorsogonSeeder::class);

        $this->assertSame(30, Customer::count());
    }

    public function test_uses_the_existing_admin_instead_of_creating_one(): void
    {
        Storage::fake();
        User::factory()->create(['role' => 'admin', 'email' => 'owner@example.com']);

        $this->seed(BulanSorsogonSeeder::class);

        $this->assertSame(1, User::where('role', 'admin')->count());
        $this->assertFalse(User::where('email', 'admin@tatamawing.test')->exists());
    }
}
