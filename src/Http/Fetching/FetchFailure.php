<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Fetching;

enum FetchFailure: string
{
    case Refused = 'refused';
    case Failed = 'failed';
    case TooLarge = 'too_large';
    case TooManyRedirects = 'too_many_redirects';
}
