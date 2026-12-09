<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Tracking;

use RefactorCircus\Keystone\Concerns\TracksEvent;
use RefactorCircus\Keystone\Contracts\Trackable;

/**
 * Public `mixed` `actor` and `user` properties, so a test can put an
 * Authenticatable, null or anything else in either.
 */
final class ActorOrUserEvent implements Trackable
{
    use TracksEvent;

    public function __construct(
        public mixed $actor = null,
        public mixed $user = null,
    ) {}
}
