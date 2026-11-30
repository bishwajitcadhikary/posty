<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegraph_bots', function (Blueprint $table): void {
            $table->text('token')->change();
            $table->foreignIdFor(User::class)->nullable()->after('id')->constrained()->nullOnDelete();
            $table->uuid('webhook_key')->nullable()->unique()->after('name');
            $table->text('webhook_secret')->nullable()->after('webhook_key');
            $table->boolean('is_system_default')->default(false)->after('webhook_secret');

            $table->index(['user_id', 'is_system_default']);
        });
    }

    public function down(): void
    {
        Schema::table('telegraph_bots', function (Blueprint $table): void {
            $table->dropForeignIdFor(User::class);
            $table->dropIndex(['user_id', 'is_system_default']);
            $table->dropColumn(['user_id', 'webhook_key', 'webhook_secret', 'is_system_default']);
            $table->string('token')->change();
        });
    }
};
