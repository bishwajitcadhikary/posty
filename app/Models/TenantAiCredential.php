<?php

namespace App\Models;

use App\Enums\AiProvider;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\TenantAiCredentialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property AiProvider $provider
 * @property string $label
 * @property string $api_key
 * @property string|null $default_text_model
 * @property string|null $default_image_model
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'provider', 'label', 'api_key', 'default_text_model', 'default_image_model', 'is_active'])]
#[Hidden(['api_key'])]
class TenantAiCredential extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<TenantAiCredentialFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => AiProvider::class,
            'api_key' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }
}
