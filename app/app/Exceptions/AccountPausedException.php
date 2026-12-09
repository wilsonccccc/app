<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A publish stopped because the account it targets is switched off — either
 * parked by AccountParker when the plan stopped covering it, or paused by the
 * owner in the roster.
 *
 * Its own type because PublishPost::failed() has to tell it apart from every
 * other failure. One lapse parks every account beyond the cap at once, so a
 * customer with a loaded queue fails hundreds of posts within seconds of the
 * webhook, and the per-post "we could not publish" mail would arrive hundreds
 * of times over — at the moment they are already unhappy about billing. The
 * posts still fail, still carry the real reason, and still raise their webhook;
 * only the mail is held back, because the one thing the reader needs to know
 * is the lapse itself, and that is its own message.
 */
class AccountPausedException extends RuntimeException {}
