<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A publish a driver refuses on its own, before the platform is ever asked: a
 * post that cannot go out as written — no video where the platform takes only
 * video, no title where one is required, a thread on a network that has none —
 * or an account whose stored session cannot be used at all.
 *
 * Kept apart from PublishRefusedException, which is a platform's own verdict
 * read off an HTTP response. What the two share is finality, and that is what
 * PublishPost acts on: it fails the job on either rather than retrying, because
 * the next attempt is handed the same post and reaches the same conclusion.
 * Left as a plain RuntimeException these cost three attempts and three Sentry
 * events for one message the writer could have had immediately — and on a
 * thread child, whose parent has already published by then, the retry returns
 * at the status guard and the job ends green with nothing recorded at all.
 */
class PostUnpublishableException extends RuntimeException {}
