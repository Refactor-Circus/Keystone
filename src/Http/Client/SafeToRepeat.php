<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Client;

/**
 * Marks a request that changes nothing when it is sent twice, such as a
 * lookup sent as a POST. GET and HEAD requests need no mark.
 */
interface SafeToRepeat {}
