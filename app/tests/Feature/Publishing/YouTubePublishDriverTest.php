<?php

use App\Enums\MediaType;
use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Services\Publishing\Drivers\YouTubePublishDriver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    /**
     * Built inline rather than through `Account::factory()->youtube()`: the
     * access token is asserted on below, and the factory randomises the
     * channel it belongs to.
     */
    $this->account = Account::factory()->create([
        'social' => 'youtube',
        'sid' => 'UCabcdefghijklmnopqrstuv',
        'session' => json_encode([
            'access_token' => 'fake-youtube-token',
            'expires_at' => now()->addHour()->toIso8601String(),
            'refresh_token' => 'fake-youtube-refresh',
        ]),
    ]);

    $this->driver = new YouTubePublishDriver;
});

function fakeYouTubeUpload(array $video = ['id' => 'abc123']): void
{
    Http::fake([
        'https://videos.example.com/*' => Http::response('video-bytes'),
        'www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&upload_id=*' => Http::response($video),
        'www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable*' => Http::response('', 200, [
            'Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&upload_id=session-1',
        ]),
    ]);
}

function youTubeVideoMedia(Account $account): Media
{
    $post = Post::factory()->create(['account_id' => $account->id]);

    return Media::factory()->video()->create([
        'post_id' => $post->id,
        'metadata' => ['source_url' => 'https://videos.example.com/clip.mp4'],
    ]);
}

it('refuses a post with no media', function () {
    $this->driver->publish($this->account, [
        'content' => 'Text only',
        'media' => collect(),
        'metadata' => ['title' => 'A title'],
    ]);
})->throws(RuntimeException::class, 'YouTube requires a video. Add a video to this post, or remove the YouTube account from it.');

it('refuses an image-only post', function () {
    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $image = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    $this->driver->publish($this->account, [
        'content' => 'Just a picture',
        'media' => collect([$image]),
        'metadata' => ['title' => 'A title'],
    ]);
})->throws(RuntimeException::class, 'YouTube requires a video. Add a video to this post, or remove the YouTube account from it.');

it('refuses a missing title', function () {
    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'No title here',
        'media' => collect([$media]),
        'metadata' => [],
    ]);
})->throws(RuntimeException::class, 'YouTube requires a video title.');

it('refuses a blank title', function () {
    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'Blank title',
        'media' => collect([$media]),
        'metadata' => ['title' => '   '],
    ]);
})->throws(RuntimeException::class, 'YouTube requires a video title.');

/**
 * "0" is a title a writer can type and every layer above this one accepts —
 * App\Rules\YouTubePostShape compares against '' and Laravel's `required`
 * counts "0" as present — so a `?:` here refused it at publish time, in a
 * failed job, over a title the writer could see they had filled in.
 */
it('publishes a video titled zero', function () {
    fakeYouTubeUpload();
    $media = youTubeVideoMedia($this->account);

    $result = $this->driver->publish($this->account, [
        'content' => 'A description',
        'media' => collect([$media]),
        'metadata' => ['title' => '0'],
    ]);

    expect($result['id'])->toBe('abc123');

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'part=snippet,status')) {
            return false;
        }

        return $request->data()['snippet']['title'] === '0';
    });
});

it('refuses a post with no metadata bag at all', function () {
    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'Thread child shape',
        'media' => collect([$media]),
    ]);
})->throws(RuntimeException::class, 'YouTube requires a video title.');

/**
 * There is one video slot on the upload and nowhere to put anything else, so a
 * second attachment used to be dropped on the way out with nothing said about
 * it — the post reported success and the extra clip simply never existed.
 * Validation refuses this on both write paths; this is the backstop for a post
 * that reached the queue by some other road.
 */
it('refuses a post carrying more than the one video', function () {
    $first = youTubeVideoMedia($this->account);
    $second = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'Two cuts',
        'media' => collect([$first, $second]),
        'metadata' => ['title' => 'A title'],
    ]);

    Http::assertNothingSent();
})->throws(RuntimeException::class, 'YouTube takes one video and nothing else.');

it('refuses a video posted alongside a cover image', function () {
    $video = youTubeVideoMedia($this->account);
    $image = Media::factory()->create([
        'post_id' => $video->post_id,
        'type' => MediaType::Image,
    ]);

    $this->driver->publish($this->account, [
        'content' => 'Clip and cover',
        'media' => collect([$video, $image]),
        'metadata' => ['title' => 'A title'],
    ]);
})->throws(RuntimeException::class, 'YouTube takes one video and nothing else.');

/**
 * YouTube answers an angle bracket with a 400, which PublishPost retries twice
 * on a verdict that cannot change. Refusing before the call costs one message
 * instead of three attempts and three Sentry events.
 */
it('refuses a title carrying an angle bracket before spending a call on it', function () {
    Http::fake();

    $media = youTubeVideoMedia($this->account);

    try {
        $this->driver->publish($this->account, [
            'content' => 'Winter menu',
            'media' => collect([$media]),
            'metadata' => ['title' => 'Menu <2027>'],
        ]);
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('A YouTube title cannot contain < or >.');
    }

    Http::assertNothingSent();
});

it('initiates a resumable upload with the video resource', function () {
    fakeYouTubeUpload();
    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'My description',
        'media' => collect([$media]),
        'metadata' => [
            'title' => 'My video',
            'privacy_status' => 'unlisted',
            'made_for_kids' => true,
            'category_id' => '27',
        ],
    ]);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'uploadType=resumable') || $request->method() !== 'POST') {
            return false;
        }

        $body = $request->data();

        return str_contains($request->url(), 'part=snippet,status')
            && $request->header('X-Upload-Content-Length') === ['11']
            && $request->header('X-Upload-Content-Type') === ['video/mp4']
            && $body['snippet']['title'] === 'My video'
            && $body['snippet']['description'] === 'My description'
            && $body['snippet']['categoryId'] === '27'
            && $body['status']['privacyStatus'] === 'unlisted'
            && $body['status']['selfDeclaredMadeForKids'] === true;
    });
});

it('puts the raw bytes at the session uri and returns the id and permalink', function () {
    fakeYouTubeUpload();
    $media = youTubeVideoMedia($this->account);

    $result = $this->driver->publish($this->account, [
        'content' => 'My description',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);

    expect($result)->toBe([
        'id' => 'abc123',
        'permalink' => 'https://www.youtube.com/watch?v=abc123',
    ]);

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && str_contains($request->url(), 'upload_id=session-1')
        && $request->body() === 'video-bytes'
        && $request->header('Content-Type') === ['video/mp4']
    );
});

it('defaults an absent privacy status to private and made for kids to false', function () {
    fakeYouTubeUpload();
    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'Cleared fields',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);

    Http::assertSent(function ($request) {
        if ($request->method() !== 'POST' || ! str_contains($request->url(), 'uploadType=resumable')) {
            return false;
        }

        $status = $request->data()['status'];

        return $status['privacyStatus'] === 'private'
            && $status['selfDeclaredMadeForKids'] === false
            && $request->data()['snippet']['categoryId'] === '22';
    });
});

it('truncates a description past the youtube limit', function () {
    fakeYouTubeUpload();
    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => str_repeat('a', 5200),
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_contains($request->url(), 'uploadType=resumable')
        && mb_strlen($request->data()['snippet']['description']) === 5000
    );
});

it('throws when youtube returns no upload session', function () {
    Http::fake([
        'https://videos.example.com/*' => Http::response('video-bytes'),
        'www.googleapis.com/upload/youtube/v3/videos*' => Http::response('', 200),
    ]);

    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'No session',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);
})->throws(RuntimeException::class, 'YouTube did not return an upload session.');

it('throws when the finished upload names no video', function () {
    fakeYouTubeUpload([]);
    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'No id',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);
})->throws(RuntimeException::class, 'YouTube did not return a video id.');

it('lets a quota refusal out as a request exception for PublishRefusal to classify', function () {
    Http::fake([
        'https://videos.example.com/*' => Http::response('video-bytes'),
        'www.googleapis.com/upload/youtube/v3/videos*' => Http::response([
            'error' => [
                'code' => 403,
                'message' => 'The request cannot be completed because you have exceeded your quota.',
                'errors' => [[
                    'domain' => 'youtube.quota',
                    'reason' => 'quotaExceeded',
                    'message' => 'The request cannot be completed because you have exceeded your quota.',
                ]],
                'status' => 'PERMISSION_DENIED',
            ],
        ], 403),
    ]);

    $media = youTubeVideoMedia($this->account);

    try {
        $this->driver->publish($this->account, [
            'content' => 'Quota',
            'media' => collect([$media]),
            'metadata' => ['title' => 'My video'],
        ]);

        $this->fail('Expected the quota refusal to surface as a RequestException.');
    } catch (Illuminate\Http\Client\RequestException $e) {
        expect($e->response->status())->toBe(403)
            ->and($e->response->json('error.errors.0.reason'))->toBe('quotaExceeded');
    }
});

it('cannot reply, because no comment scope was granted', function () {
    expect($this->driver->replyKind())->toBeNull();
});

it('throws when asked to reply anyway', function () {
    $this->driver->publishReply(
        $this->account,
        ['content' => 'A comment', 'media' => collect(), 'topic_tag' => null],
        new App\Support\ReplyTarget('abc123', App\Enums\ReplyKind::Comment),
    );
})->throws(App\Exceptions\UnsupportedReplyException::class);

/**
 * Laravel's default `timeout` covers the whole transfer in 30 seconds, so a
 * video anywhere near the 512MB ceiling in config/media.php could never be
 * fetched at all — and a blown transfer raises a ConnectionException, which is
 * not a RequestException, so it escapes PublishPost's PublishRefusal branch and
 * burns all three attempts re-downloading from byte zero.
 */
it('gives the download and the upload transfer budgets of their own', function () {
    $budgets = [];

    Http::fake(function ($request, $options) use (&$budgets) {
        $budgets[] = [
            'method' => $request->method(),
            'url' => $request->url(),
            'timeout' => $options['timeout'] ?? null,
        ];

        if (str_contains($request->url(), 'videos.example.com')) {
            return Http::response('video-bytes');
        }

        if ($request->method() === 'PUT') {
            return Http::response(['id' => 'abc123']);
        }

        return Http::response('', 200, [
            'Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&upload_id=session-1',
        ]);
    });

    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'A long upload',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);

    $download = collect($budgets)->firstWhere('url', 'https://videos.example.com/clip.mp4');
    $upload = collect($budgets)->first(fn ($budget) => $budget['method'] === 'PUT');

    expect($download['timeout'])->toBeGreaterThan(30)
        ->and($upload['timeout'])->toBeGreaterThan(30)
        ->and($download['timeout'] + $upload['timeout'])->toBeLessThanOrEqual((new App\Jobs\PublishPost(Post::factory()->create()))->timeout);
});

it('announces the video with the mime it was uploaded as', function () {
    fakeYouTubeUpload();

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create([
        'post_id' => $post->id,
        'mime' => 'video/quicktime',
        'metadata' => ['source_url' => 'https://videos.example.com/clip.mov'],
    ]);

    $this->driver->publish($this->account, [
        'content' => 'A quicktime clip',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_contains($request->url(), 'uploadType=resumable')
        && $request->header('X-Upload-Content-Type') === ['video/quicktime']
    );

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && $request->header('Content-Type') === ['video/quicktime']
    );
});

it('refuses a thread, which it has no way to publish', function () {
    Http::fake();

    $media = youTubeVideoMedia($this->account);

    try {
        $this->driver->publish($this->account, [
            'content' => 'Part two',
            'media' => collect([$media]),
            'metadata' => ['title' => 'My video'],
        ], 'parent-video-id');

        $this->fail('Expected the thread child to be refused.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('YouTube cannot publish a thread. Remove the extra parts from this post, or remove the YouTube account from it.');
    }

    Http::assertNothingSent();
});

/**
 * YouTube answers an angle bracket in the description with the same 400 it
 * answers one in the title with, and PublishPost retries it twice on a verdict
 * that cannot change.
 */
it('refuses a description carrying an angle bracket before spending a call on it', function () {
    Http::fake();

    $media = youTubeVideoMedia($this->account);

    try {
        $this->driver->publish($this->account, [
            'content' => 'Read more -> here',
            'media' => collect([$media]),
            'metadata' => ['title' => 'My video'],
        ]);

        $this->fail('Expected the description to be refused.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('A YouTube description cannot contain < or >.');
    }

    Http::assertNothingSent();
});

/**
 * `Bearer ` earns a 401, which PublishRefusal reports as a revoked grant — so
 * the writer is told to reconnect an account whose grant was never the problem.
 */
it('refuses an account whose stored session holds no usable token', function () {
    Http::fake();

    $this->account->update(['session' => 'not json at all']);
    $media = youTubeVideoMedia($this->account);

    try {
        $this->driver->publish($this->account->fresh(), [
            'content' => 'A description',
            'media' => collect([$media]),
            'metadata' => ['title' => 'My video'],
        ]);

        $this->fail('Expected the unusable session to be refused.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('This YouTube account has no usable access token. Reconnect it and try again.');
    }

    Http::assertNothingSent();
});

/**
 * The video is streamed to disk rather than held as a string: at the 512MB
 * ceiling in config/media.php a response body kept in memory is the whole file
 * in the worker twice over, and PHP's memory exhaustion is fatal — the post is
 * left in Processing and every retry repeats it.
 */
it('streams the video to a temporary file and clears it up afterwards', function () {
    fakeYouTubeUpload();
    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'A description',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);

    Http::assertSent(fn ($request) => $request->url() === 'https://videos.example.com/clip.mp4'
        && ($request->toPsrRequest()->getBody()->getSize() ?? 0) === 0
    );

    expect(glob(sys_get_temp_dir().'/youtube-upload-*'))->toBe([]);
});

it('clears the temporary file when the upload fails', function () {
    Http::fake([
        'https://videos.example.com/*' => Http::response('video-bytes'),
        'www.googleapis.com/upload/youtube/v3/videos*' => Http::response('', 200),
    ]);

    $media = youTubeVideoMedia($this->account);

    expect(fn () => $this->driver->publish($this->account, [
        'content' => 'No session',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]))->toThrow(RuntimeException::class);

    expect(glob(sys_get_temp_dir().'/youtube-upload-*'))->toBe([]);
});

/**
 * An attempt killed between YouTube taking the bytes and the post being marked
 * Published used to upload the whole video again on retry: a second, unlinked
 * copy on the channel and another 1600 units off a quota that only affords
 * about six uploads a day.
 */
it('claims a video an earlier attempt already finished uploading', function () {
    Http::fake([
        'https://videos.example.com/*' => Http::response('video-bytes'),
        'www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&upload_id=claimed-1' => Http::response(['id' => 'reclaimed']),
    ]);

    $media = youTubeVideoMedia($this->account);
    $key = "youtube-upload:{$this->account->id}:{$media->id}";

    Cache::put($key, 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&upload_id=claimed-1', 3600);

    $result = $this->driver->publish($this->account, [
        'content' => 'A description',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);

    expect($result)->toBe([
        'id' => 'reclaimed',
        'permalink' => 'https://www.youtube.com/watch?v=reclaimed',
    ])->and(Cache::has($key))->toBeFalse();

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && str_contains($request->url(), 'upload_id=claimed-1')
        && $request->header('Content-Range') === ['bytes */11']
    );

    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

it('opens a fresh session when the claimed one never finished', function () {
    Http::fake([
        'https://videos.example.com/*' => Http::response('video-bytes'),
        'www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&upload_id=claimed-1' => Http::response('', 308),
        'www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&upload_id=session-1' => Http::response(['id' => 'abc123']),
        'www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable*' => Http::response('', 200, [
            'Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&upload_id=session-1',
        ]),
    ]);

    $media = youTubeVideoMedia($this->account);
    $key = "youtube-upload:{$this->account->id}:{$media->id}";

    Cache::put($key, 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&upload_id=claimed-1', 3600);

    $result = $this->driver->publish($this->account, [
        'content' => 'A description',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);

    expect($result['id'])->toBe('abc123')
        ->and(Cache::has($key))->toBeFalse();

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_contains($request->url(), 'part=snippet,status')
    );
});

it('leaves nothing claimable behind once an upload lands', function () {
    fakeYouTubeUpload();
    $media = youTubeVideoMedia($this->account);

    $this->driver->publish($this->account, [
        'content' => 'A description',
        'media' => collect([$media]),
        'metadata' => ['title' => 'My video'],
    ]);

    expect(Cache::has("youtube-upload:{$this->account->id}:{$media->id}"))->toBeFalse();
});
