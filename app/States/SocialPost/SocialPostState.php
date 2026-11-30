<?php

namespace App\States\SocialPost;

use App\Models\SocialPost;
use Spatie\ModelStates\State;
use Spatie\ModelStates\StateConfig;

/**
 * @extends State<SocialPost>
 */
abstract class SocialPostState extends State
{
    abstract public function label(): string;

    public static function config(): StateConfig
    {
        return parent::config()
            ->default(Drafted::class)
            ->allowTransition(Drafted::class, PendingApproval::class)
            ->allowTransition(PendingApproval::class, Approved::class)
            ->allowTransition(PendingApproval::class, Scheduled::class)
            ->allowTransition(PendingApproval::class, Rejected::class)
            ->allowTransition(PendingApproval::class, Expired::class)
            ->allowTransition(Scheduled::class, Publishing::class)
            ->allowTransition(Scheduled::class, Rejected::class)
            ->allowTransition(Approved::class, Publishing::class)
            ->allowTransition(Publishing::class, Published::class)
            ->allowTransition(Publishing::class, Failed::class)
            ->allowTransition(Failed::class, Publishing::class);
    }
}
