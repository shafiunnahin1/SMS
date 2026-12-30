<?php

namespace App\Services\Uploads;

/** D394 UPL.3: why a link gave no file; `code` is a key of lang/errors.php. It never carries the address. */
class LinkFileException extends \RuntimeException
{
    public function __construct(public readonly string $error, public readonly array $with = []) { parent::__construct($error); }
}
