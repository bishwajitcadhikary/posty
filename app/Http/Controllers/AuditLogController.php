<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\TelegramConnection;
use App\Models\TenantAiCredential;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $accountIds = SocialAccount::query()->pluck('id');
        $connectionIds = TelegramConnection::query()->pluck('id');
        $credentialIds = TenantAiCredential::query()->pluck('id');

        $activities = Activity::query()
            ->where(function ($query) use ($user, $accountIds, $connectionIds, $credentialIds): void {
                $query->where(function ($q) use ($user): void {
                    $q->where('causer_type', User::class)->where('causer_id', $user->id);
                });

                if ($accountIds->isNotEmpty()) {
                    $query->orWhere(function ($q) use ($accountIds): void {
                        $q->where('subject_type', SocialAccount::class)->whereIn('subject_id', $accountIds);
                    });
                }

                if ($connectionIds->isNotEmpty()) {
                    $query->orWhere(function ($q) use ($connectionIds): void {
                        $q->where('subject_type', TelegramConnection::class)->whereIn('subject_id', $connectionIds);
                    });
                }

                if ($credentialIds->isNotEmpty()) {
                    $query->orWhere(function ($q) use ($credentialIds): void {
                        $q->where('subject_type', TenantAiCredential::class)->whereIn('subject_id', $credentialIds);
                    });
                }
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->through(fn (Activity $activity): array => [
                'id' => $activity->id,
                'log_name' => $activity->log_name,
                'description' => $activity->description,
                'subject_type' => $activity->subject_type ? class_basename($activity->subject_type) : null,
                'subject_id' => $activity->subject_id,
                'properties' => $activity->properties->toArray(),
                'created_at' => $activity->created_at?->toIso8601String(),
            ]);

        return Inertia::render('audit-logs/index', [
            'activities' => Inertia::scroll(fn () => $activities),
        ]);
    }
}
