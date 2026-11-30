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
        Schema::create('telegram_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialAccount::class)->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('telegraph_bot_id')->constrained('telegraph_bots')->cascadeOnDelete();
            $table->foreignId('telegraph_chat_id')->nullable()->constrained('telegraph_chats')->nullOnDelete();
            $table->jsonb('authorized_telegram_user_ids')->nullable();
            $table->string('pairing_code', 32)->nullable()->unique();
            $table->timestamp('pairing_expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'social_account_id', 'is_active']);
            $table->index(['telegraph_chat_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_connections');
    }
};
