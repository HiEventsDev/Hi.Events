<?php

namespace HiEvents\Exceptions;

use Throwable;

class CrossSiteCookieRequestException extends CodedAccessException
{
    public const ERROR_CODE = 'CROSS_SITE_REQUEST_REFUSED';

    public function __construct(?string $message = null, ?Throwable $previous = null)
    {
        parent::__construct($message ?? __('This request came from a site that may not act on your behalf.'), $previous);
    }
}
