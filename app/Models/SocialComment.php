<?php

namespace App\Models;

use App\Enums\CommentIntent;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\SocialCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\HasActivity;

/**
 * @property int $id
 * @property int $user_id
 * @property int $social_account_id
 * @property int $social_post_id
 * @property int $commenter_id
 * @property int|null $parent_comment_id
 * @property int|null $root_comment_id
 * @property string $platform_comment_id
 * @property int $depth
 * @property string $body
 * @property string|null $detected_language
 * @property CommentIntent|null $intent
 * @property float|null $triage_confidence
 * @property bool $is_spam
 * @property bool $needs_priority_alert
 * @property string $ingested_via
 * @property array<string, mixed>|null $raw_payload
 * @property CarbonImmutable $commented_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SocialAccount $socialAccount
 * @property-read SocialPost $socialPost
 * @property-read Commenter $commenter
 * @property-read SocialComment|null $parentComment
 * @property-read SocialComment|null $rootComment
 * @property-read Collection<int, CommentDraft> $drafts
 */
#[Fillable([
    'user_id',
    'social_account_id',
    'social_post_id',
    'commenter_id',
    'parent_comment_id',
    'root_comment_id',
    'platform_comment_id',
    'depth',
    'body',
    'detected_language',
    'intent',
    'triage_confidence',
    'is_spam',
    'needs_priority_alert',
    'ingested_via',
    'raw_payload',
    'commented_at',
])]
class SocialComment extends Model
{
    use BelongsToTenant;
    use HasActivity;

    /** @use HasFactory<SocialCommentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'depth' => 'integer',
            'intent' => CommentIntent::class,
            'triage_confidence' => 'float',
            'is_spam' => 'boolean',
            'needs_priority_alert' => 'boolean',
            'raw_payload' => 'array',
            'commented_at' => 'immutable_datetime',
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
     * @return BelongsTo<SocialPost, $this>
     */
    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    /**
     * @return BelongsTo<Commenter, $this>
     */
    public function commenter(): BelongsTo
    {
        return $this->belongsTo(Commenter::class);
    }

    /**
     * @return BelongsTo<SocialComment, $this>
     */
    public function parentComment(): BelongsTo
    {
        return $this->belongsTo(SocialComment::class, 'parent_comment_id');
    }

    /**
     * @return BelongsTo<SocialComment, $this>
     */
    public function rootComment(): BelongsTo
    {
        return $this->belongsTo(SocialComment::class, 'root_comment_id');
    }

    /**
     * @return HasMany<CommentDraft, $this>
     */
    public function drafts(): HasMany
    {
        return $this->hasMany(CommentDraft::class);
    }
}
