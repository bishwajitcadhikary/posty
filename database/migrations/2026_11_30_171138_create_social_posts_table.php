<?php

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
        Schema::create('social_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialAccount::class)->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('campaign_id')->nullable()->index();
            $table->string('origin', 32)->default('ingested');
            $table->string('platform_post_id')->nullable();
            $table->string('permalink')->nullable();
            $table->string('state', 64)->default('published');
            $table->string('pillar_format', 48)->nullable();
            $table->string('language', 12)->default('en');
            $table->text('body');
            $table->string('first_comment_url')->nullable();
            $table->string('first_comment_platform_id')->nullable();
            $table->text('media_prompt')->nullable();
            $table->text('alt_text')->nullable();

            if (DB::getDriverName() === 'pgsql') {
                $table->vector('embedding', 1536)->nullable()->index();
            } else {
                $table->json('embedding')->nullable();
            }

            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('idempotency_key')->unique();
            $table->unsignedBigInteger('telegram_message_id')->nullable();
            $table->unsignedBigInteger('edit_prompt_message_id')->nullable();
            $table->boolean('awaiting_edit_reply')->default(false);
            $table->unsignedBigInteger('source_topic_id')->nullable();
            $table->unsignedBigInteger('recycled_from_post_id')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamps();

            $table->unique(['social_account_id', 'platform_post_id']);
            $table->index(['social_account_id', 'origin', 'published_at']);
            $table->index(['state', 'scheduled_for']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
    }
};
