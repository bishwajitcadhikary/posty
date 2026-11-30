<?php

namespace App\States\CommentDraft;

use App\Models\CommentDraft;
use Spatie\ModelStates\State;
use Spatie\ModelStates\StateConfig;

/**
 * @extends State<CommentDraft>
 */
abstract class CommentDraftState extends State
{
    abstract public function label(): string;

    public static function config(): StateConfig
    {
        return parent::config()
            ->default(PendingApproval::class)
            ->allowTransition(PendingApproval::class, Approved::class)
            ->allowTransition(PendingApproval::class, Rejected::class)
            ->allowTransition(PendingApproval::class, Expired::class)
            ->allowTransition(PendingApproval::class, Superseded::class)
            ->allowTransition(Approved::class, Publishing::class)
            ->allowTransition(Publishing::class, Published::class)
            ->allowTransition(Publishing::class, Failed::class)
            ->allowTransition(Failed::class, Publishing::class);
    }
}
