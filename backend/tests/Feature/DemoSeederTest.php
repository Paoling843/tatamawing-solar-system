<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ChatMessage;
use App\Models\Customer;
use App\Models\ExternalInstallationRequest;
use App\Models\Faq;
use App\Models\QuotationRequest;
use App\Models\QuoteSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_covers_every_screen_shown_in_the_defense(): void
    {
        $this->artisan('demo:seed')->assertSuccessful();

        $statuses = QuotationRequest::pluck('status')->unique()->sort()->values()->all();
        $this->assertSame(['approved', 'cancelled', 'pending', 'rejected'], $statuses);

        $this->assertGreaterThanOrEqual(5, QuotationRequest::distinct()->count('install_municipality'));

        // One approval with a price the admin lowered
        $this->assertTrue(QuotationRequest::with(['quotation', 'solarComputation'])->get()->contains(
            fn ($r) => $r->quotation && $r->quotation->adjusted_cost < $r->solarComputation->estimated_cost
        ));

        // External quotations live in the database, not on disk
        ExternalInstallationRequest::with('quotationFile')->get()
            ->each(fn ($e) => $this->assertNotNull($e->quotationFile, "External request #{$e->id} has no file"));

        $this->assertTrue(ChatMessage::whereNull('read_at')->exists(), 'The inbox should have an unread message');
        $this->assertTrue(AuditLog::where('action', 'quotation_approved')->exists());
        $this->assertTrue(DB::table('notifications')->exists());
        $this->assertTrue(Faq::exists());

        // Nothing is dated in the future except upcoming installations
        $this->assertFalse(QuotationRequest::where('created_at', '>', now())->exists());
        $this->assertFalse(AuditLog::where('created_at', '>', now())->exists());
    }

    public function test_fresh_replaces_the_demo_data_without_duplicates(): void
    {
        $this->artisan('demo:seed')->assertSuccessful();
        $counts = $this->counts();

        $this->artisan('demo:seed --fresh')->assertSuccessful();
        $this->artisan('demo:seed --fresh')->assertSuccessful();

        $this->assertSame($counts, $this->counts());
    }

    public function test_fresh_keeps_real_accounts_and_faqs(): void
    {
        $this->artisan('demo:seed')->assertSuccessful();

        $real = User::create([
            'name' => 'Real Customer',
            'email' => 'real.customer@gmail.com',
            'password' => 'secret123',
            'role' => 'customer',
        ]);
        $customer = Customer::create(['user_id' => $real->id, 'contact_number' => '09170000000']);
        $request = QuotationRequest::create([
            'customer_id' => $customer->id,
            'solar_system_type' => 'hybrid',
            'submission_date' => now()->toDateString(),
            'status' => 'pending',
        ]);
        $faqs = Faq::count();

        $this->artisan('demo:seed --fresh')->assertSuccessful();

        $this->assertModelExists($real);
        $this->assertModelExists($request);
        $this->assertSame($faqs, Faq::count());
        $this->assertTrue(User::where('role', 'admin')->exists());
    }

    private function counts(): array
    {
        return [
            'users' => User::count(),
            'requests' => QuotationRequest::count(),
            'external' => ExternalInstallationRequest::count(),
            'sessions' => QuoteSession::count(),
            'chat' => ChatMessage::count(),
            'audit' => AuditLog::count(),
            'notifications' => DB::table('notifications')->count(),
            'faqs' => Faq::count(),
        ];
    }
}
