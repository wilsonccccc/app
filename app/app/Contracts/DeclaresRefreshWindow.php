<?php

namespace App\Contracts;

/**
 * An OAuth driver whose tokens are too short-lived for the default refresh
 * margin.
 *
 * OAuthManager renews a token that expires within the next hour, which suits
 * the platforms whose access tokens last days or months. Google issues a
 * YouTube access token good for 3599 seconds — one second inside that margin —
 * so every publish, analytics run and import would spend a token exchange
 * before doing any work, and a blip at Google's token endpoint would fail a
 * post that had a perfectly usable token in hand.
 *
 * Optional on purpose: a driver that says nothing keeps the one-hour default.
 */
interface DeclaresRefreshWindow
{
    /**
     * How close to expiry a token may get before it is renewed, in seconds.
     *
     * Must stay comfortably above the longest job that runs on one token —
     * PublishPost allows itself 600 seconds — so a token that passes the check
     * cannot expire mid-upload.
     */
    public function refreshWindowSeconds(): int;
}
