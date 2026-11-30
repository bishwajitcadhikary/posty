<?php

namespace App\Models;

use App\Jobs\AnalyzeBrandVoiceJob;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\BrandVoiceExampleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsVector;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\HasActivity;

/**
 * @property int $id
 * @property int $user_id
 * @property int $social_account_id
 * @property string $example_type
 * @property string $context_snippet
 * @property string $original_draft
 * @property string|null $final_text
 * @property string|null $feedback_note
 * @property array<int, float>|null $embedding
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialAccount $socialAccount
 */
#[Fillable([
    'user_id',
    'social_account_id',
    'example_type',
    'context_snippet',
    'original_draft',
    'final_text',
    'feedback_note',
    'embedding',
])]
class BrandVoiceExample extends Model
{
    use BelongsToTenant;
    use HasActivity;

    /** @use HasFactory<BrandVoiceExampleFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::created(function (BrandVoiceExample $example): void {
            if (
                ! str_ends_with($example->example_type, '_edited')
                && ! str_ends_with($example->example_type, '_rejected')
            ) {
                return;
            }

            $count = static::withoutTenantScope()
                ->where('social_account_id', $example->social_account_id)
                ->where(function ($query): void {
                    $query->where('example_type', 'like', '%_edited')
                        ->orWhere('example_type', 'like', '%_rejected');
                })
                ->count();

            if ($count > 0 && $count % 5 === 0) {
                AnalyzeBrandVoiceJob::dispatch($example->social_account_id, $example->user_id);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'embedding' => DB::getDriverName() === 'pgsql' ? AsVector::class : 'array',
        ];
    }

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }
}
