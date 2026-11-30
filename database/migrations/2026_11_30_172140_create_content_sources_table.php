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
        Schema::create('content_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialAccount::class)->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('name');
            $table->string('url_or_query', 1024);
            $table->jsonb('config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_fetched_at')->nullable();
            $table->string('etag')->nullable();
            $table->timestamps();

            $table->index(['social_account_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_sources');
    }
};
