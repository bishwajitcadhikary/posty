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
        Schema::create('brand_voice_examples', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SocialAccount::class)->constrained()->cascadeOnDelete();
            $table->string('example_type', 32);
            $table->text('context_snippet');
            $table->text('original_draft');
            $table->text('final_text')->nullable();
            $table->text('feedback_note')->nullable();

            if (DB::getDriverName() === 'pgsql') {
                $table->vector('embedding', 1536)->nullable()->index();
            } else {
                $table->json('embedding')->nullable();
            }

            $table->timestamps();

            $table->index(['social_account_id', 'example_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_voice_examples');
    }
};
