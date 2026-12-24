<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Api;

use RuntimeException;

/**
 * Ein Fehlschlag beim Aufruf der ChurchTools-API. Die Meldung ist ein
 * uebersetzter Satz fuer die Oberflaeche, der Exception-Code der HTTP-Status
 * (0 ohne Netzweg), und detail() der gekuerzte Originaltext der Gegenseite -
 * fuer das Protokoll (siehe Log::describe()).
 */
class ApiException extends RuntimeException
{
    public function __construct(string $message, int $code = 0, private readonly string $detail = '')
    {
        parent::__construct($message, $code);
    }

    public function detail(): string
    {
        return $this->detail;
    }
}
