<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->string('platform', 32);
            $table->string('platform_account_id');
            $table->string('handle');
            $table->string('display_name');
            $table->string('avatar_url')->nullable();
            $table->string('account_type', 32)->default('personal');
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->jsonb('token_scopes')->nullable();
            $table->boolean('needs_reauth')->default(false);
            $table->timestamp('reauth_alerted_at')->nullable();
            $table->jsonb('settings');
            $table->jsonb('brand_voice');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_paused')->default(false);
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('last_gap_fill_at')->nullable();
            $table->timestamp('last_webhook_at')->nullable();
            $table->timestamps();

            $table->unique(['platform', 'platform_account_id']);
            $table->index(['user_id', 'platform', 'is_active']);
            $table->index(['token_expires_at', 'needs_reauth']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
