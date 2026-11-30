<?php

namespace App\Services\Content;

use App\Data\AccountSettingsData;
use App\Data\PlatformCapabilitiesData;
use Illuminate\Support\Str;

class ReplyConstraintEnforcer
{
    public function enforce(
        string $draft,
        string $originalComment,
        AccountSettingsData $settings,
        PlatformCapabilitiesData $capabilities,
    ): string {
        $result = trim($draft);

        if (! $settings->allow_hashtags_if_unprompted && ! $this->hasHashtags($originalComment)) {
            $result = (string) preg_replace('/(^|\s)#[\p{L}\p{N}_]+/u', '$1', $result);
        }

        if (! $settings->allow_links_if_unprompted && ! $this->hasLinks($originalComment)) {
            $result = (string) preg_replace('/https?:\/\/\S+|www\.\S+/iu', '', $result);
        }

        if (! $settings->allow_emojis_if_unprompted && ! $this->hasEmojis($originalComment)) {
            $result = (string) preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', $result);
        }

        $result = (string) preg_replace('/\s{2,}/u', ' ', $result);
        $result = trim($result);

        if (mb_strlen($result) > $capabilities->maxReplyCharacters) {
            $result = Str::limit($result, $capabilities->maxReplyCharacters, '');
        }

        return $result;
    }

    private function hasHashtags(string $text): bool
    {
        return (bool) preg_match('/(^|\s)#[\p{L}\p{N}_]+/u', $text);
    }

    private function hasLinks(string $text): bool
    {
        return (bool) preg_match('/https?:\/\/\S+|www\.\S+/iu', $text);
    }

    private function hasEmojis(string $text): bool
    {
        return (bool) preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $text);
    }
}
