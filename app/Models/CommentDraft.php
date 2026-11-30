<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\States\CommentDraft\CommentDraftState;
use Carbon\CarbonImmutable;
use Database\Factories\CommentDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\HasActivity;
use Spatie\ModelStates\HasStates;

/**
 * @property int $id
 * @property int $user_id
 * @property int $social_account_id
 * @property int $social_comment_id
 * @property int $version
 * @property CommentDraftState $state
 * @property string $draft_text
 * @property string|null $final_text
 * @property string $tone_modifier
 * @property string|null $decision
 * @property int|null $decided_by_telegram_user_id
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $expires_at
 * @property string|null $published_platform_reply_id
 * @property string $idempotency_key
 * @property int|null $telegram_message_id
 * @property int|null $edit_prompt_message_id
 * @property bool $awaiting_edit_reply
 * @property bool $stop_conversation
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialAccount $socialAccount
 * @property-read SocialComment $socialComment
 */
#[Fillable([
    'user_id',
    'social_account_id',
    'social_comment_id',
    'version',
    'state',
    'draft_text',
    'final_text',
    'tone_modifier',
    'decision',
    'decided_by_telegram_user_id',
    'decided_at',
    'expires_at',
    'published_platform_reply_id',
    'idempotency_key',
    'telegram_message_id',
    'edit_prompt_message_id',
    'awaiting_edit_reply',
    'stop_conversation',
])]
class CommentDraft extends Model
{
    use BelongsToTenant;
    use HasActivity;

    /** @use HasFactory<CommentDraftFactory> */
    use HasFactory;

    use HasStates;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'state' => CommentDraftState::class,
            'decided_by_telegram_user_id' => 'integer',
            'decided_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'telegram_message_id' => 'integer',
            'edit_prompt_message_id' => 'integer',
            'awaiting_edit_reply' => 'boolean',
            'stop_conversation' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    /**
     * @return BelongsTo<SocialComment, $this>
     */
    public function socialComment(): BelongsTo
    {
        return $this->belongsTo(SocialComment::class);
    }
}
