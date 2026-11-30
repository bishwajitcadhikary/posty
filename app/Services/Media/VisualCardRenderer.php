<?php

namespace App\Services\Media;

use App\Models\SocialPost;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;
use Laravel\Ai\Image as AiImage;
use Spatie\Browsershot\Browsershot;
use Throwable;

class VisualCardRenderer
{
    public function attachVisual(SocialPost $post, string $strategy, string $payload): ?string
    {
        if ($strategy === 'none' || trim($payload) === '') {
            return null;
        }

        $tmpPath = sys_get_temp_dir().'/posty_card_'.$post->id.'_'.uniqid().'.png';

        try {
            if ($strategy === 'ai_image') {
                $generated = AiImage::of($payload)->landscape()->generate();
                $rawPath = $generated->store('tmp-ai-images');

                if (is_string($rawPath) && $rawPath !== '' && file_exists(Storage::path($rawPath))) {
                    $fullRaw = Storage::path($rawPath);
                    try {
                        InterventionImage::decodePath($fullRaw)->scaleDown(1200, 675)->save($tmpPath);
                    } catch (Throwable) {
                        @copy($fullRaw, $tmpPath);
                    }
                    Storage::delete($rawPath);
                } else {
                    file_put_contents($tmpPath, (string) $generated);
                }
            } else {
                $view = match ($strategy) {
                    'stat_card' => 'cards.stat',
                    'link_card' => 'cards.link',
                    default => 'cards.quote',
                };

                $html = view($view, [
                    'headline' => $payload,
                    'handle' => $post->socialAccount->handle,
                    'platform' => $post->socialAccount->platform->label(),
                ])->render();

                $browsershot = Browsershot::html($html)
                    ->windowSize(1200, 675)
                    ->deviceScaleFactor(1);

                $nodeBinary = config('posty.browsershot.node_binary');
                if (is_string($nodeBinary) && $nodeBinary !== '') {
                    $browsershot->setNodeBinary($nodeBinary);
                }

                $chromePath = config('posty.browsershot.chrome_path');
                if (is_string($chromePath) && $chromePath !== '') {
                    $browsershot->setChromePath($chromePath);
                }

                $browsershot->save($tmpPath);
            }

            if (file_exists($tmpPath)) {
                $media = $post->addMedia($tmpPath)->toMediaCollection('media');

                return $media->getUrl();
            }
        } catch (Throwable) {
            return null;
        } finally {
            if (file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
        }

        return null;
    }
}
