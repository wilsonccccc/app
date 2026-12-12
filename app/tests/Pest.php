<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->beforeEach(function () {
        config([
            'filesystems.disks.s3.key' => 'test',
            'filesystems.disks.s3.secret' => 'test',
            'filesystems.disks.s3.region' => 'us-east-1',
            'filesystems.disks.s3.bucket' => 'test-bucket',
            'filesystems.disks.s3.url' => 'https://test-bucket.r2.dev',
            'filesystems.disks.s3.endpoint' => 'https://r2.example.com',
            'filesystems.disks.s3.use_path_style_endpoint' => false,
        ]);
        Illuminate\Support\Facades\Storage::forgetDisk('s3');
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * A minimal JSON-RPC call, enough to get past the guard and back.
 */
function mcpCall(array $headers = []): Illuminate\Testing\TestResponse
{
    return test()->postJson('/mcp/social-media', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
    ], $headers);
}

/**
 * Ask the server who it thinks is calling. A 200 only proves the guard let the
 * request through; this proves it resolved the right account behind it.
 */
function mcpSessionEmail(array $headers = []): ?string
{
    $response = test()->postJson('/mcp/social-media', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'get-session-tool', 'arguments' => []],
    ], $headers)->assertOk();

    $payload = json_decode($response->json('result.content.0.text') ?? '{}', true);

    return $payload['data']['email'] ?? null;
}

/**
 * Switch a social platform off the way production does: by leaving its OAuth
 * client id unset (OAuthManager::isEnabled). phpunit.xml gives every platform
 * test keys, so every one is on unless a test calls this.
 */
function disableSocial(string $social): void
{
    config(["services.{$social}.".($social === 'tiktok' ? 'client_key' : 'client_id') => null]);
}

function mp4Box(string $type, string $payload): string
{
    return pack('N', 8 + strlen($payload)).$type.$payload;
}

/**
 * Build a minimal but structurally valid MP4 byte string for probe tests.
 */
function fakeMp4(int $width, int $height, bool $moovFirst = true, ?float $seconds = null): string
{
    $tkhd = mp4Box('tkhd', str_repeat("\0", 76).pack('N', $width << 16).pack('N', $height << 16));
    $mvhd = $seconds === null
        ? ''
        : mp4Box('mvhd', str_repeat("\0", 12).pack('N', 1000).pack('N', (int) round($seconds * 1000)).str_repeat("\0", 80));
    $moov = mp4Box('moov', $mvhd.mp4Box('trak', $tkhd));
    $ftyp = mp4Box('ftyp', 'isom'.str_repeat("\0", 8));
    $mdat = mp4Box('mdat', str_repeat('x', 64));

    return $moovFirst ? $ftyp.$moov.$mdat : $ftyp.$mdat.$moov;
}

/**
 * A PNG carrying nothing but a valid header, which is all the probe reads.
 */
function fakePng(int $width, int $height): string
{
    $ihdr = pack('N', $width).pack('N', $height)."\x08\x06\x00\x00\x00";

    return "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', 0);
}

/**
 * A JPEG reduced to its frame header, optionally behind an EXIF orientation.
 */
function fakeJpeg(int $width, int $height, ?int $orientation = null): string
{
    $app1 = $orientation === null ? '' : exifApp1($orientation);

    $sof = "\xFF\xC0".pack('n', 17)."\x08".pack('n', $height).pack('n', $width)."\x03"
        .str_repeat("\x01\x11\x00", 3);

    return "\xFF\xD8".$app1.$sof."\xFF\xD9";
}

/**
 * An extended-format WebP, whose canvas size sits in the VP8X chunk.
 */
function fakeWebp(int $width, int $height): string
{
    $payload = str_repeat("\0", 4)
        .substr(pack('V', $width - 1), 0, 3)
        .substr(pack('V', $height - 1), 0, 3);
    $chunk = 'VP8X'.pack('V', strlen($payload)).$payload;

    return 'RIFF'.pack('V', 4 + strlen($chunk)).'WEBP'.$chunk;
}

/**
 * An APP1 segment carrying nothing but an EXIF orientation tag.
 */
function exifApp1(int $orientation): string
{
    $exif = "Exif\0\0".'MM'.pack('n', 42).pack('N', 8)
        .pack('n', 1)
        .pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation)."\0\0"
        .pack('N', 0);

    return "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;
}

/**
 * A real encoded JPEG, for the paths that decode what they are given rather
 * than just reading a header.
 */
function jpegOf(int $width, int $height): string
{
    return Intervention\Image\Laravel\Facades\Image::create($width, $height)
        ->fill('#4488cc')
        ->toJpeg(quality: 90)
        ->toString();
}

/**
 * Bind a Stripe client that answers the calls FreeTrial::start() and the
 * trial reconcile make: creating the customer and the trialing subscription,
 * and retrieving a subscription. Records what was asked so tests can read the
 * subscription payload. `$fail` makes the create call throw like Stripe would.
 */
function fakeStripeTrials(bool $fail = false, string $retrieveStatus = 'trialing', bool $existsAfterFailure = false): object
{
    $subscriptions = new class($fail, $retrieveStatus, $existsAfterFailure)
    {
        public array $created = [];

        public array $retrieved = [];

        public function __construct(private bool $fail, private string $retrieveStatus, private bool $existsAfterFailure) {}

        public function all(array $params = []): Stripe\Collection
        {
            return Stripe\Collection::constructFrom([
                'object' => 'list',
                'data' => $this->existsAfterFailure ? [['object' => 'subscription', 'id' => 'sub_ghost']] : [],
            ]);
        }

        public function create(array $params): Stripe\Subscription
        {
            if ($this->fail) {
                throw Stripe\Exception\ApiConnectionException::factory('Stripe is unreachable.');
            }

            $this->created[] = $params;

            return Stripe\Subscription::constructFrom([
                'object' => 'subscription',
                'id' => 'sub_trial_'.count($this->created),
                'status' => 'trialing',
                'trial_end' => $params['trial_end'] ?? null,
                'items' => ['object' => 'list', 'data' => [[
                    'object' => 'subscription_item',
                    'id' => 'si_trial_'.count($this->created),
                    'quantity' => 1,
                    'price' => ['object' => 'price', 'id' => $params['items'][0]['price'], 'product' => 'prod_pro'],
                ]]],
            ]);
        }

        public array $cancelled = [];

        public function cancel(string $id, array $params = []): Stripe\Subscription
        {
            $this->cancelled[] = $id;

            return Stripe\Subscription::constructFrom(['object' => 'subscription', 'id' => $id, 'status' => 'canceled']);
        }

        public function retrieve(string $id, array $params = []): Stripe\Subscription
        {
            $this->retrieved[] = $id;

            return Stripe\Subscription::constructFrom([
                'object' => 'subscription',
                'id' => $id,
                'customer' => 'cus_trial',
                'status' => $this->retrieveStatus,
                'trial_end' => $this->retrieveStatus === 'trialing' ? now()->addDays(3)->getTimestamp() : now()->subDay()->getTimestamp(),
                'ended_at' => $this->retrieveStatus === 'canceled' ? now()->subDay()->getTimestamp() : null,
                'default_payment_method' => null,
                'items' => ['object' => 'list', 'data' => []],
            ]);
        }
    };

    $client = new stdClass;
    $client->subscriptions = $subscriptions;
    $client->customers = new class
    {
        public function create(array $params = []): Stripe\Customer
        {
            return Stripe\Customer::constructFrom(['object' => 'customer', 'id' => 'cus_trial']);
        }

        public function retrieve(string $id, array $params = []): Stripe\Customer
        {
            return Stripe\Customer::constructFrom(['object' => 'customer', 'id' => $id]);
        }
    };

    app()->bind(Stripe\StripeClient::class, fn () => $client);

    return $subscriptions;
}
