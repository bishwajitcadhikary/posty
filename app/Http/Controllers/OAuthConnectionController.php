<?php

namespace App\Http\Controllers;

use App\Data\AccountSettingsData;
use App\Data\BrandVoiceProfileData;
use App\Enums\AccountType;
use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use App\Services\Social\Drivers\FacebookDriver;
use App\Services\Social\PlatformDriverManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as OAuth2User;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class OAuthConnectionController extends Controller
{
    public function __construct(
        private readonly PlatformDriverManager $drivers,
    ) {}

    public function redirect(string $platform): SymfonyRedirectResponse
    {
        $resolved = $this->drivers->ensureSupported($platform);

        return Socialite::driver($resolved->socialiteDriver())->redirect();
    }

    public function callback(Request $request, string $platform): RedirectResponse
    {
        $resolved = $this->drivers->ensureSupported($platform);
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $socialUser = Socialite::driver($resolved->socialiteDriver())->user();

        $rawToken = $socialUser instanceof OAuth2User
            ? (string) $socialUser->token
            : (string) data_get($socialUser, 'token', '');
        $rawRefresh = $socialUser instanceof OAuth2User
            ? $socialUser->refreshToken
            : data_get($socialUser, 'refreshToken');

        $driver = $this->drivers->driver($resolved);
        $tokenData = $driver->exchangeAndExtendToken($rawToken, is_string($rawRefresh) ? $rawRefresh : null);

        if ($resolved === SocialPlatform::Facebook && $driver instanceof FacebookDriver) {
            $pages = $driver->listOwnedPages($tokenData->accessToken);
            if ($pages->count() > 1 && ! $request->filled('page_id')) {
                $request->session()->put('oauth_pending_pages', [
                    'platform' => $resolved->value,
                    'pages' => $pages->all(),
                ]);

                return redirect()->route('accounts.index')->with('status', 'select-page');
            }
        }

        $platformAccountId = (string) $socialUser->getId();
        $existing = SocialAccount::withoutTenantScope()
            ->where('platform', $resolved)
            ->where('platform_account_id', $platformAccountId)
            ->first();

        if ($existing !== null && $existing->user_id !== $user->id) {
            return redirect()
                ->route('accounts.index')
                ->with('error', 'This social account is already connected to another tenant.');
        }

        $handle = (string) ($socialUser->getNickname() ?: $socialUser->getName() ?: $platformAccountId);
        $displayName = (string) ($socialUser->getName() ?: $handle);
        $capabilities = $driver->capabilities();

        $account = SocialAccount::updateOrCreate(
            [
                'platform' => $resolved,
                'platform_account_id' => $platformAccountId,
            ],
            [
                'user_id' => $user->id,
                'handle' => $handle,
                'display_name' => $displayName,
                'avatar_url' => $socialUser->getAvatar(),
                'account_type' => AccountType::Personal,
                'access_token' => $tokenData->accessToken,
                'refresh_token' => $tokenData->refreshToken,
                'token_expires_at' => $tokenData->expiresAt,
                'token_scopes' => $tokenData->scopes,
                'needs_reauth' => false,
                'reauth_alerted_at' => null,
                'settings' => $existing !== null
                    ? $existing->settings
                    : AccountSettingsData::defaultsForPlatform($capabilities->maxPostCharacters),
                'brand_voice' => $existing !== null
                    ? $existing->brand_voice
                    : new BrandVoiceProfileData,
                'is_active' => true,
            ],
        );

        activity()
            ->causedBy($user)
            ->performedOn($account)
            ->withProperties(['platform' => $resolved->value, 'handle' => $handle])
            ->log('Connected social account via OAuth');

        return redirect()
            ->route('accounts.show', $account)
            ->with('status', 'Account connected successfully.');
    }

    public function disconnect(Request $request, SocialAccount $account): RedirectResponse
    {
        Gate::authorize('delete', $account);

        $user = $request->user();

        activity()
            ->causedBy($user)
            ->performedOn($account)
            ->withProperties(['platform' => $account->platform->value, 'handle' => $account->handle])
            ->log('Disconnected social account');

        $account->delete();

        return redirect()
            ->route('accounts.index')
            ->with('status', 'Account disconnected.');
    }
}
