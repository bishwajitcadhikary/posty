<?php

namespace App\Console\Commands;

use App\Models\CommentDraft;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Ai\AiBudgetGuard;
use App\States\CommentDraft\PendingApproval as DraftPendingApproval;
use App\States\SocialPost\PendingApproval as PostPendingApproval;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PostySoakCheckCommand extends Command
{
    protected $signature = 'posty:soak-check';

    protected $description = 'Verify Posty operational health: DB, pgvector, queues, expired drafts, reauth alerts, and AI spend';

    public function handle(AiBudgetGuard $budgetGuard): int
    {
        $healthy = true;
        $now = CarbonImmutable::now();

        // 1. Database & pgvector
        try {
            DB::connection()->getPdo();
            $driver = DB::connection()->getDriverName();
            $this->info("Database: OK ({$driver})");

            if ($driver === 'pgsql') {
                $hasVector = DB::selectOne("SELECT 1 FROM pg_extension WHERE extname = 'vector'");
                if ($hasVector === null) {
                    $this->error('pgvector extension: MISSING');
                    $healthy = false;
                } else {
                    $this->info('pgvector extension: OK');
                }
            }
        } catch (Throwable $e) {
            $this->error('Database: FAILED - '.$e->getMessage());

            return self::FAILURE;
        }

        // 2. Failed jobs
        $failedJobs = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->count()
            : 0;
        if ($failedJobs > 0) {
            $this->warn("Failed jobs: {$failedJobs}");
            $healthy = false;
        } else {
            $this->info('Failed jobs: 0');
        }

        // 3. Pending approvals past expiration
        $staleDrafts = CommentDraft::withoutGlobalScopes()
            ->where('state', DraftPendingApproval::$name)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now->subMinutes(10))
            ->count();

        $stalePosts = SocialPost::withoutGlobalScopes()
            ->where('state', PostPendingApproval::$name)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now->subMinutes(10))
            ->count();

        if ($staleDrafts > 0 || $stalePosts > 0) {
            $this->warn("Stale expired approvals: {$staleDrafts} comment drafts, {$stalePosts} posts");
            $healthy = false;
        } else {
            $this->info('Stale expired approvals: 0');
        }

        // 4. Account status & AI budget
        $accounts = SocialAccount::withoutGlobalScopes()->where('is_active', true)->get();
        $reauthCount = $accounts->where('needs_reauth', true)->count();
        $pausedCount = $accounts->where('is_paused', true)->count();

        $this->info("Active accounts: {$accounts->count()} (Paused: {$pausedCount}, Needs Reauth: {$reauthCount})");

        foreach ($accounts as $account) {
            $spent = $budgetGuard->monthlySpend($account);
            $cap = $account->settings->ai_monthly_spend_cap_usd;
            if ($cap > 0 && $spent >= $cap) {
                $this->warn("Account @{$account->handle} exhausted AI budget (\${$spent}/\${$cap})");
            }
        }

        return $healthy ? self::SUCCESS : self::FAILURE;
    }
}
