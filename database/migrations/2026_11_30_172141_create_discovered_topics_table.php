<?php

use App\Models\ContentSource;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovered_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialAccount::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ContentSource::class)->constrained()->cascadeOnDelete();
            $table->char('canonical_url_hash', 64);
            $table->string('url', 2048);
            $table->string('title', 512);
            $table->text('summary');
            $table->text('raw_excerpt')->nullable();
            $table->float('relevance_score')->nullable();
            $table->string('proposed_angle')->nullable();
            $table->string('status', 32)->default('queued');

            if (DB::getDriverName() === 'pgsql') {
                $table->vector('embedding', 1536)->nullable()->index();
            } else {
                $table->json('embedding')->nullable();
            }

            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['social_account_id', 'canonical_url_hash']);
            $table->index(['social_account_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovered_topics');
    }
};
