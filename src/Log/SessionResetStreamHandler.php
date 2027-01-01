<?php

declare(strict_types=1);

namespace App\Log;

use Monolog\Handler\StreamHandler;
use Monolog\LogRecord;

/**
 * StreamHandler qui tronque le fichier avant la première écriture de chaque
 * process : le log dev repart donc à 0 à chaque session.
 */
final class SessionResetStreamHandler extends StreamHandler
{
    private static bool $resetDone = false;

    protected function write(LogRecord $record): void
    {
        if (!self::$resetDone && is_resource($this->stream)) {
            self::$resetDone = true;
            ftruncate($this->stream, 0);
            rewind($this->stream);
        }

        parent::write($record);
    }
}
