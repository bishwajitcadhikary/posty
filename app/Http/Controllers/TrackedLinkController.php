<?php

namespace App\Http\Controllers;

use App\Models\TrackedLink;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class TrackedLinkController extends Controller
{
    public function redirect(string $code): RedirectResponse
    {
        $link = TrackedLink::withoutGlobalScopes()
            ->where('code', $code)
            ->firstOrFail();

        $scheme = strtolower((string) parse_url($link->target_url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            abort(400, 'Invalid redirect destination.');
        }

        TrackedLink::withoutGlobalScopes()
            ->whereKey($link->id)
            ->update([
                'clicks' => DB::raw('clicks + 1'),
                'last_clicked_at' => CarbonImmutable::now(),
            ]);

        return redirect()->away($link->target_url, 302);
    }
}
