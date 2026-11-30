<?php

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialAccount::class)->constrained()->cascadeOnDelete();
            $table->string('agent_name');
            $table->string('provider', 32);
            $table->string('model');
            $table->string('operation', 48);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('cached_tokens')->default(0);
            $table->unsignedInteger('image_count')->default(0);
            $table->decimal('cost_usd', 10, 6)->default(0);
            $table->char('usage_month', 7);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['social_account_id', 'usage_month']);
            $table->index(['user_id', 'usage_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
    }
};
