<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\ChatMessage;
use App\Models\Customer;
use App\Models\ExternalInstallationRequest;
use App\Models\ExternalRequestFile;
use App\Models\InstallationSchedule;
use App\Models\Quotation;
use App\Models\QuotationRequest;
use App\Models\QuoteSession;
use App\Models\User;
use Database\Seeders\BulanSorsogonSeeder;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the defense demo data. With --fresh it first deletes only the demo
 * records (the @example.com accounts and everything that belongs to them),
 * so it is safe on a database with real accounts. FAQs are never deleted.
 *
 *   php artisan demo:seed
 *   php artisan demo:seed --fresh
 */
class SeedDemoData extends Command
{
    use ConfirmableTrait;

    protected $signature = 'demo:seed
        {--fresh : Delete the existing demo records first}
        {--force : Run without asking in production}';

    protected $description = 'Seed the demo customers, quotations, schedules and activity (optionally replacing the old demo data)';

    public function handle(): int
    {
        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            $removed = DB::transaction(fn () => $this->deleteDemoData());
            $this->info("Removed the old demo data ({$removed['users']} accounts, {$removed['external']} external requests).");
        }

        $this->call('db:seed', ['--class' => BulanSorsogonSeeder::class, '--force' => true]);

        return self::SUCCESS;
    }

    private function deleteDemoData(): array
    {
        $domain = '%' . BulanSorsogonSeeder::EMAIL_DOMAIN;

        $userIds = User::where('email', 'like', $domain)->where('role', 'customer')->pluck('id');
        $customerIds = Customer::whereIn('user_id', $userIds)->pluck('id');
        $requestIds = QuotationRequest::whereIn('customer_id', $customerIds)->pluck('id');
        $quotationIds = Quotation::whereIn('quotation_request_id', $requestIds)->pluck('id');

        $external = ExternalInstallationRequest::where('email', 'like', $domain)->get(['id', 'installation_schedule_id']);
        $externalIds = $external->pluck('id');

        $scheduleIds = InstallationSchedule::query()
            ->whereIn('quotation_id', $quotationIds)
            ->orWhereIn('customer_id', $customerIds)
            ->orWhereIn('id', $external->pluck('installation_schedule_id')->filter())
            ->pluck('id');

        // Notifications: the demo customers' own, plus the admins' ones about
        // demo records (they would link to pages that no longer exist)
        $subjects = $requestIds->map(fn ($id) => "quotation_request:{$id}")
            ->concat($scheduleIds->map(fn ($id) => "installation_schedule:{$id}"))
            ->concat($externalIds->map(fn ($id) => "external_installation_request:{$id}"))
            ->all();

        DB::table('notifications')
            ->where(fn ($q) => $q->where('notifiable_type', User::class)->whereIn('notifiable_id', $userIds))
            ->orWhereIn('data->subject', $subjects)
            ->delete();

        // "Installation tomorrow" reminders carry the date after the id
        foreach ($scheduleIds as $id) {
            DB::table('notifications')->where('data->subject', 'like', "installation_schedule:{$id}:%")->delete();
        }

        // Audit logs: the seeded ones, and any real ones made on demo records
        // (for example an approval done while rehearsing)
        AuditLog::query()
            ->where('user_agent', BulanSorsogonSeeder::AUDIT_MARKER)
            ->orWhere(fn ($q) => $q->where('actor_type', User::class)->whereIn('actor_id', $userIds))
            ->orWhere(fn ($q) => $q->where('target_type', QuotationRequest::class)->whereIn('target_id', $requestIds))
            ->orWhere(fn ($q) => $q->where('target_type', InstallationSchedule::class)->whereIn('target_id', $scheduleIds))
            ->orWhere(fn ($q) => $q->where('target_type', ExternalInstallationRequest::class)->whereIn('target_id', $externalIds))
            ->delete();

        QuoteSession::query()
            ->where('session_id', 'like', BulanSorsogonSeeder::SESSION_PREFIX . '-%')
            ->orWhereIn('user_id', $userIds)
            ->orWhereIn('quotation_request_id', $requestIds)
            ->delete();

        ChatMessage::whereIn('sender_id', $userIds)->orWhereIn('receiver_id', $userIds)->delete();

        ExternalRequestFile::whereIn('external_installation_request_id', $externalIds)->delete();
        ExternalInstallationRequest::whereIn('id', $externalIds)->delete();
        InstallationSchedule::whereIn('id', $scheduleIds)->delete();

        // Customers, quotation requests, appliances, bills, computations and
        // quotations go with the accounts (cascading foreign keys)
        User::whereIn('id', $userIds)->delete();

        return ['users' => $userIds->count(), 'external' => $externalIds->count()];
    }
}
