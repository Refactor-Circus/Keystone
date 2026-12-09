<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Tracking;

use RefactorCircus\Keystone\Concerns\TracksEvent;
use RefactorCircus\Keystone\Contracts\Trackable;

/**
 * An event about a calendar event: only the one trailing suffix comes off.
 */
final class CalendarEventEvent implements Trackable
{
    use TracksEvent;
}
