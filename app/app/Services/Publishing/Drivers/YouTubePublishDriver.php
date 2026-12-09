<?php

namespace App\Services\Publishing\Drivers;

use App\Contracts\PublishDriver;
use App\Enums\MediaType;
use App\Exceptions\PostUnpublishableException;
use App\Models\Account;
use App\Services\Publishing\Drivers\Concerns\WithoutReplies;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Publishes a post's video to YouTube through the `videos.insert` resumable
 * upload, in two calls: one that registers the video resource and hands back a
 * session URI, and one that pushes the bytes at it.
 *
 * There is no comment surface here. The OAuth verification granted exactly
 * `youtube.readonly` and `youtube.upload`; posting a comment needs
 * `youtube.force-ssl`, which we deliberately never request. `WithoutReplies`
 * therefore reports a null reply kind, which is what keeps the first-comment
 * feature and the Inbox from ever offering YouTube.
 */
class YouTubePublishDriver implements PublishDriver
{
    use WithoutReplies;

    /**
     * `snippet.description` is capped at 5000 by YouTube. App\Rules\
     * PlatformContentLength already refuses anything longer at request time;
     * this is the belt to that pair of braces, for a post that reached the
     * queue by some other road.
     */
    private const DESCRIPTION_LIMIT = 5000;

    /**
     * People & Blogs. Not surfaced in the composer: whether
     * `videoCategories.list` is reachable under `youtube.readonly` alone is
     * unconfirmed, so a picker cannot be built honestly yet.
     */
    private const DEFAULT_CATEGORY_ID = '22';

    /**
     * Seconds allowed for pulling our own copy of the video, for pushing those
     * bytes at YouTube, and for each of the two small JSON calls around them.
     * All are set explicitly because Laravel's default covers the *whole*
     * transfer in 30 seconds — fine for a JSON call, impossible for a video
     * anywhere near the 512MB ceiling in config/media.php, or for any video
     * over a slow link.
     *
     * A blown transfer surfaces as a ConnectionException, not a
     * RequestException, so it slips past PublishPost's PublishRefusal branch.
     * The budgets are therefore sized to fit inside that job's own 600s
     * timeout *together with the work that runs before publish() is even
     * called* — measuring the media and refreshing the token, each of which can
     * spend a request of its own. 180 + 240 + 30 + 30 is 480, leaving two
     * minutes for that.
     *
     * That headroom is the point: whichever budget runs out, it runs out as an
     * exception this job can record. If the *job* timeout were the one to fire
     * the worker is SIGKILLed instead, and the post is left sitting in
     * Processing with no error on it and nothing said to anyone.
     */
    private const DOWNLOAD_TIMEOUT = 180;

    private const UPLOAD_TIMEOUT = 240;

    private const CALL_TIMEOUT = 30;

    /**
     * How long a half-finished upload session stays claimable, and under what
     * key. Long enough to outlive PublishPost's three attempts and the 30/120/
     * 300 second backoff between them.
     *
     * The key is forgotten the moment an upload completes, so the only session
     * that survives to be found is one whose attempt died between YouTube
     * taking the bytes and the post being marked Published.
     */
    private const RESUME_TTL = 3600;

    private const RESUME_PREFIX = 'youtube-upload:';

    /**
     * The refusals below run before any HTTP call and are backstops:
     * App\Rules\YouTubePostShape refuses the same shapes at request time, so
     * they should only ever fire on a post edited into an impossible state.
     *
     * Each one covers a failure YouTube would otherwise charge three attempts
     * for — an angle bracket in the title or the description is answered with a
     * 400, which PublishPost retries twice on a verdict that cannot change — or,
     * in the case of a second attachment, would not report at all: there is one
     * video slot here and nowhere to put the rest, so uploading the first and
     * dropping the others silently would tell the writer their post published
     * whole when it did not.
     *
     * A thread is refused for a worse reason than either. This driver ignores
     * `$replyToId` and a child carries neither a video nor a title, so
     * PublishPost would publish the parent and throw on the first child; the
     * retry, finding the parent already Published, returns at its status guard
     * and the job ends green with the child stranded in Processing.
     *
     * All of them are PostUnpublishableException rather than plain runtime
     * failures, which is what makes any of that true: PublishPost fails the job
     * on that type instead of retrying it, so the verdict is recorded on the
     * post — the child included — at the first attempt. A plain throw here left
     * the thread case doing the exact thing this refusal exists to prevent.
     */
    public function publish(Account $account, array $payload, ?string $replyToId = null): array
    {
        if ($replyToId !== null) {
            throw new PostUnpublishableException('YouTube cannot publish a thread. Remove the extra parts from this post, or remove the YouTube account from it.');
        }

        $metadata = $payload['metadata'] ?? [];
        $media = $payload['media'];

        $video = $media->firstWhere('type', MediaType::Video)
            ?? throw new PostUnpublishableException('YouTube requires a video. Add a video to this post, or remove the YouTube account from it.');

        if ($media->count() > 1) {
            throw new PostUnpublishableException('YouTube takes one video and nothing else. Remove the other attachments, or remove the YouTube account from this post.');
        }

        $title = trim((string) ($metadata['title'] ?? ''));

        /**
         * Compared against '' rather than leaned on for truthiness: `?:` reads
         * the string "0" as empty, and a video titled 0 clears every validation
         * layer above this one — App\Rules\YouTubePostShape compares the same
         * way, and Laravel's `required` counts "0" as present — only to be
         * refused here, in a failed job, with a sentence about a title the
         * writer can see they typed.
         */
        if ($title === '') {
            throw new PostUnpublishableException('YouTube requires a video title.');
        }

        if (preg_match('/[<>]/', $title)) {
            throw new PostUnpublishableException('A YouTube title cannot contain < or >.');
        }

        $description = mb_substr((string) ($payload['content'] ?? ''), 0, self::DESCRIPTION_LIMIT);

        if (preg_match('/[<>]/', $description)) {
            throw new PostUnpublishableException('A YouTube description cannot contain < or >.');
        }

        $token = $this->tokenFor($account);

        /**
         * These three defaults belong to the driver rather than to validation.
         * PostCreator strips '' and null before storage, so a field the user
         * cleared arrives *absent* — the same trap TikTok's privacy level fell
         * into. Reading the default here means the cleared case and the never-set
         * case land on the same, safe value.
         *
         * Private is that safe value, not public. While the YouTube API Services
         * compliance audit is pending, YouTube locks every upload from this
         * project to private anyway — silently, with no error and no appeal — so
         * promising public would be a lie. And a wrongly-public video cannot be
         * recalled from anyone's feed, while a wrongly-private one is one click
         * to fix.
         */
        $privacy = $metadata['privacy_status'] ?? 'private';
        $madeForKids = (bool) ($metadata['made_for_kids'] ?? false);
        $categoryId = (string) ($metadata['category_id'] ?? self::DEFAULT_CATEGORY_ID);

        /** The library keeps the file as uploaded, and .mov is one of the containers we accept. */
        $mime = $video->mime ?: 'video/mp4';

        $file = $this->downloadToTemporaryFile($video->url);

        try {
            $length = (int) filesize($file);
            $resumeKey = self::RESUME_PREFIX.$account->id.':'.$video->id;

            $claimed = Cache::get($resumeKey);

            if (is_string($claimed) && ($finished = $this->finishedUpload($token, $claimed, $length)) !== null) {
                Cache::forget($resumeKey);

                return $finished;
            }

            $sessionUri = $this->openSession($token, $length, $mime, [
                'snippet' => [
                    'title' => $title,
                    'description' => $description,
                    'categoryId' => $categoryId,
                ],
                'status' => [
                    'privacyStatus' => $privacy,
                    'selfDeclaredMadeForKids' => $madeForKids,
                ],
            ]);

            Cache::put($resumeKey, $sessionUri, self::RESUME_TTL);

            $published = $this->uploadBytes($token, $sessionUri, $file, $mime);

            Cache::forget($resumeKey);

            return $published;
        } finally {
            @unlink($file);
        }
    }

    /**
     * The account's access token, or a refusal naming what is actually wrong.
     *
     * Read through `is_string` like YouTubeDriver::inspectScopes does, because a
     * session that is null, empty or not JSON otherwise yields a null token, and
     * `Bearer ` earns a 401 that PublishRefusal reports as a revoked grant —
     * telling the writer to reconnect an account whose grant was never the
     * problem.
     */
    private function tokenFor(Account $account): string
    {
        $session = json_decode((string) $account->session, true);
        $token = is_array($session) ? ($session['access_token'] ?? null) : null;

        if (! is_string($token) || $token === '') {
            throw new PostUnpublishableException('This YouTube account has no usable access token. Reconnect it and try again.');
        }

        return $token;
    }

    /**
     * Stream our copy of the video to disk and return the path.
     *
     * To disk rather than to a string: the ceiling in config/media.php is 512MB,
     * and a response body held as a PHP string is that whole file in the
     * worker's memory — twice over, once the client copies it into the request.
     * A worker at the usual 256M or 512M `memory_limit` dies there, and PHP's
     * memory exhaustion is fatal, so the post is left in Processing and every
     * retry repeats it. Handing the upload a file handle keeps the resident
     * cost flat whatever the video weighs.
     */
    private function downloadToTemporaryFile(string $url): string
    {
        $file = tempnam(sys_get_temp_dir(), 'youtube-upload-');

        if ($file === false) {
            throw new RuntimeException('Could not open a temporary file for the video.');
        }

        try {
            Http::timeout(self::DOWNLOAD_TIMEOUT)->sink($file)->get($url)->throw();
        } catch (Throwable $e) {
            @unlink($file);

            throw $e;
        }

        return $file;
    }

    /**
     * Register the video resource and take the session URI YouTube answers with.
     *
     * @param  array<string, mixed>  $resource
     */
    private function openSession(string $token, int $length, string $mime, array $resource): string
    {
        $init = Http::withToken($token)
            ->timeout(self::CALL_TIMEOUT)
            ->withHeaders([
                'X-Upload-Content-Length' => (string) $length,
                'X-Upload-Content-Type' => $mime,
            ])
            ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', $resource)
            ->throw();

        return $init->header('Location')
            ?: throw new RuntimeException('YouTube did not return an upload session.');
    }

    /**
     * Whether a session claimed by an earlier attempt already holds the whole
     * video, and if so what it became.
     *
     * This is the status half of YouTube's resume protocol: a PUT of the session
     * URI carrying no body and `Content-Range: bytes *\/TOTAL` answers 200 or
     * 201 with the video resource when the upload finished, and 308 when it did
     * not. Only the finished case is honoured — an incomplete session is left
     * for the fresh one below, since resuming a partial upload would buy nothing
     * an unstarted one does not.
     *
     * Without this, an attempt killed between YouTube taking the bytes and the
     * post being marked Published uploads the same video again on retry: a
     * second, unlinked copy on the channel, and another 1600 units off a project
     * quota that only affords about six uploads a day.
     *
     * Anything unexpected — an expired session, a refusal, a body with no id —
     * reads as "nothing to claim" rather than as a failure. The upload below is
     * the answer to all of them.
     *
     * @return array{id: string, permalink: string}|null
     */
    private function finishedUpload(string $token, string $sessionUri, int $length): ?array
    {
        try {
            $response = Http::withToken($token)
                ->timeout(self::CALL_TIMEOUT)
                ->withHeaders(['Content-Range' => "bytes */{$length}"])
                ->withBody('', 'application/octet-stream')
                ->put($sessionUri);
        } catch (Throwable) {
            return null;
        }

        if (! in_array($response->status(), [200, 201], true)) {
            return null;
        }

        $id = $response->json('id');

        return is_string($id) && $id !== '' ? $this->published($id) : null;
    }

    /**
     * Push the file at the session URI.
     *
     * The handle is passed to the client rather than read: it owns the stream
     * from here and closes it when the request is released, and the file itself
     * is unlinked by the caller — on this platform that only drops the name, so
     * an in-flight upload keeps reading the bytes it already holds open.
     *
     * Not closed here. The client keeps reading the stream after the call
     * returns — `Http::assertSent` and anything else that inspects the sent
     * request reads the body off this very handle — and it is released, and the
     * descriptor with it, when the request object is. There is nothing to leak
     * on the throw path either: the exception holds the request only until it is
     * handled.
     *
     * @return array{id: string, permalink: string}
     */
    private function uploadBytes(string $token, string $sessionUri, string $file, string $mime): array
    {
        $handle = fopen($file, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Could not read the video that was downloaded for upload.');
        }

        $response = Http::withToken($token)
            ->withBody($handle, $mime)
            ->timeout(self::UPLOAD_TIMEOUT)
            ->put($sessionUri)
            ->throw()
            ->json();

        $id = $response['id'] ?? throw new RuntimeException('YouTube did not return a video id.');

        return $this->published($id);
    }

    /** @return array{id: string, permalink: string} */
    private function published(string $id): array
    {
        return [
            'id' => $id,
            'permalink' => "https://www.youtube.com/watch?v={$id}",
        ];
    }
}
