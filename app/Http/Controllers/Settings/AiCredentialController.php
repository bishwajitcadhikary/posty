<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AiProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAiCredentialRequest;
use App\Models\TenantAiCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AiCredentialController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', TenantAiCredential::class);

        $credentials = TenantAiCredential::query()
            ->orderByDesc('id')
            ->get()
            ->map(fn (TenantAiCredential $credential): array => [
                'id' => $credential->id,
                'provider' => $credential->provider->value,
                'provider_label' => $credential->provider->label(),
                'label' => $credential->label,
                'default_text_model' => $credential->default_text_model,
                'default_image_model' => $credential->default_image_model,
                'is_active' => $credential->is_active,
                'created_at' => $credential->created_at?->toIso8601String(),
            ]);

        $providers = collect(AiProvider::cases())->map(fn (AiProvider $provider): array => [
            'value' => $provider->value,
            'label' => $provider->label(),
        ]);

        return Inertia::render('settings/ai-providers', [
            'credentials' => $credentials,
            'providers' => $providers,
        ]);
    }

    public function store(StoreAiCredentialRequest $request): RedirectResponse
    {
        Gate::authorize('create', TenantAiCredential::class);

        $user = $request->user();
        abort_if($user === null, 403);

        $credential = TenantAiCredential::create([
            'user_id' => $user->id,
            ...$request->validated(),
            'is_active' => true,
        ]);

        activity()
            ->causedBy($user)
            ->performedOn($credential)
            ->withProperties(['provider' => $credential->provider->value])
            ->log('Added BYO AI provider credential');

        return back()->with('status', 'AI provider key saved.');
    }

    public function destroy(TenantAiCredential $credential): RedirectResponse
    {
        Gate::authorize('delete', $credential);

        $credential->delete();

        return back()->with('status', 'AI provider key removed.');
    }
}
