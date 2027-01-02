<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Contracts;

/**
 * Marks the starting, finished or failed event of an action that only reads,
 * such as checking a flag or searching records; listeners such as an audit log
 * may skip it, whatever its name.
 */
interface ReadActionEvent
{
    //
}
