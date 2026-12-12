<?php

namespace QalamImport;

use App\Models\Media;
use App\Models\Post;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use QalamImport\Models\MediaTask;
use Throwable;

final class MediaQueue
{
    public const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public static function tick(int $limit = 10): int
    {
        $done = 0;

        foreach (MediaTask::query()->where('status', 'pending')->orderBy('id')->limit(max(1, $limit))->get() as $task) {
            self::process($task);
            $done++;
        }

        return $done;
    }

    public static function process(MediaTask $task): void
    {
        $post = Post::query()->find($task->post_id);

        if (! $post) {
            $task->update(['status' => 'skipped']);

            return;
        }

        try {
            $media = self::media($task);
            $url = $media->url();

            if ($task->featured) {
                $post->featured_media_id = $media->id;
            } else {
                $content = $post->content;
                $json = is_array($content) ? json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $content;
                $variants = array_unique([$task->url, str_replace('/', '\/', $task->url), htmlspecialchars($task->url, ENT_QUOTES)]);
                $json = str_replace($variants, $url, $json);
                $post->content = is_array($content) ? (json_decode($json, true) ?: $content) : $json;
            }

            $post->save();
            $task->update(['status' => 'done', 'media_id' => $media->id, 'error' => null]);
        } catch (Throwable $e) {
            $task->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 255)]);
        }
    }

    public const MAX_BYTES = 15 * 1024 * 1024;

    /**
     * Downloads a URL from imported content through SafeHttp: public http(s) addresses only,
     * every redirect re-checked and pinned, and the 15 MB cap enforced while receiving.
     */
    private static function fetch(string $url): Response
    {
        return SafeHttp::get($url, [], ['timeout' => 25, 'max_bytes' => self::MAX_BYTES, 'too_large' => __('qalam-import::messages.image_too_large')]);
    }

    private static function media(MediaTask $task): Media
    {
        $previous = MediaTask::query()->where('url', $task->url)->where('status', 'done')->whereNotNull('media_id')->value('media_id');

        if ($previous && ($existing = Media::query()->find($previous))) {
            return $existing;
        }

        $response = self::fetch($task->url);

        if (! $response->ok()) {
            throw new \RuntimeException(__('qalam-import::messages.http_error', ['status' => $response->status()]));
        }

        $body = $response->body();
        $mime = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $detected = (new \finfo(FILEINFO_MIME_TYPE))->buffer($body) ?: $mime;

        if (! isset(self::MIMES[$detected])) {
            throw new \RuntimeException(__('qalam-import::messages.not_image', ['type' => $detected]));
        }

        if (strlen($body) > self::MAX_BYTES) {
            throw new \RuntimeException(__('qalam-import::messages.image_too_large'));
        }

        $original = rawurldecode(basename((string) parse_url($task->url, PHP_URL_PATH))) ?: 'image';
        $name = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'image';
        $path = 'imported/'.now()->format('Y/m').'/'.Str::limit($name, 80, '').'-'.Str::lower(Str::random(6)).'.'.self::MIMES[$detected];
        Storage::disk('uploads')->put($path, $body);

        return Media::query()->create([
            'disk' => 'uploads',
            'path' => $path,
            'filename' => basename($path),
            'original_name' => mb_substr($original, 0, 190),
            'mime' => $detected,
            'size' => strlen($body),
            'uploaded_by' => auth()->id(),
        ]);
    }
}
