<?php
declare(strict_types=1);

namespace MediFlow\Records;

/** An offline (or slow) edit was based on an older version: someone changed the record in the meantime. */
final class RecordConflict extends \RuntimeException
{
    public function __construct(public readonly int $currentVersion)
    {
        parent::__construct('Someone else changed this record while you were working on it. Your version was kept as a draft on this device — open the record to compare and apply your changes again.');
    }
}
