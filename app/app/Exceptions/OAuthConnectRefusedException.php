<?php

namespace App\Exceptions;

/**
 * A connect the driver itself refused, for a reason the person who started it
 * can act on — a Google account with no YouTube channel, a consent screen that
 * came back without a refresh token.
 *
 * Distinct from every other failure in the callback purely so the message
 * survives: OAuthController catches \Throwable and replaces it with "Failed to
 * connect account.", which tells someone whose Google account simply has no
 * channel nothing at all. The message is written for them, so it is what the
 * flash renders verbatim.
 */
class OAuthConnectRefusedException extends \Exception {}
