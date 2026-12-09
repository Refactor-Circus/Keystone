<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Tracking;

use RefactorCircus\Keystone\Concerns\TracksEvent;
use RefactorCircus\Keystone\Contracts\Trackable;

final class CheckoutCompletedActionEvent implements Trackable
{
    use TracksEvent;
}
