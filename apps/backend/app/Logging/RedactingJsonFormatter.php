<?php

namespace App\Logging;

use App\Support\LogRedactor;
use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;

/**
 * JSON log lines with stable correlation fields and redaction. Used by the
 * `json` channel (stderr) in container deployments (STORY-025).
 */
class RedactingJsonFormatter extends JsonFormatter
{
    public function __construct()
    {
        parent::__construct(JsonFormatter::BATCH_MODE_JSON, true);
        $this->includeStacktraces(false);
    }

    public function format(LogRecord $record): string
    {
        $record = $record->with(
            message: LogRedactor::message($record->message),
            context: LogRedactor::context($record->context),
            extra: LogRedactor::context($record->extra),
        );

        return parent::format($record);
    }
}
